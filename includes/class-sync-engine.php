<?php
/**
 * The pull loop: read the repo tree, create/update posts for changed files.
 *
 * @package WP_GitHub_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RepoBridgeForge_Sync_Engine {

	const LOCK_TRANSIENT = 'repobridgeforge_sync_lock';
	const META_PATH      = '_repobridgeforge_repo_path';
	const META_SHA       = '_repobridgeforge_blob_sha';
	const META_SYNCED    = '_repobridgeforge_synced_at';
	const META_IMAGE_SRC = '_repobridgeforge_image_source';
	const META_IMAGE_SHA = '_repobridgeforge_image_sha';

	/** Contents API only returns base64 content for files up to 1 MB. */
	const MAX_IMAGE_BYTES = 1048576;

	/** @var RepoBridgeForge_Settings */
	private $settings;

	/** @var RepoBridgeForge_Logger */
	private $logger;

	public function __construct( RepoBridgeForge_Settings $settings, RepoBridgeForge_Logger $logger ) {
		$this->settings = $settings;
		$this->logger   = $logger;
	}

	/**
	 * Run one full sync pass.
	 *
	 * @return array|WP_Error Result counts on success.
	 */
	public function sync() {
		if ( ! $this->settings->is_configured() ) {
			return new WP_Error( 'repobridgeforge_not_configured', __( 'Connect a repository and token first.', 'repobridgeforge' ) );
		}

		if ( get_transient( self::LOCK_TRANSIENT ) ) {
			return new WP_Error( 'repobridgeforge_locked', __( 'A sync is already running.', 'repobridgeforge' ) );
		}
		set_transient( self::LOCK_TRANSIENT, time(), 5 * MINUTE_IN_SECONDS );

		$result = $this->run();

		delete_transient( self::LOCK_TRANSIENT );
		return $result;
	}

	private function run() {
		$config = $this->settings->get_all();
		$client = new RepoBridgeForge_GitHub_Client( $this->settings->get_token(), $config['owner'], $config['repo'] );
		$parser = new RepoBridgeForge_Content_Parser( $this->settings );

		$tree = $client->get_tree( $config['branch'] );
		if ( is_wp_error( $tree ) ) {
			$this->logger->log( 'error', $tree->get_error_message() );
			return $tree;
		}
		if ( $tree['truncated'] ) {
			$this->logger->log( 'warning', __( 'The repository tree was truncated by GitHub; some files may be skipped. Consider a sub-folder path.', 'repobridgeforge' ) );
		}

		$prefix = $this->normalize_prefix( $config['path'] );
		$counts = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'errors'  => 0,
			'removed' => 0,
		);
		$seen  = array();
		$blobs = array(); // Every file in the repo by path, for featured_image lookups.
		foreach ( $tree['tree'] as $node ) {
			if ( ! empty( $node['type'] ) && 'blob' === $node['type'] && ! empty( $node['path'] ) ) {
				$blobs[ $node['path'] ] = $node;
			}
		}

		foreach ( $tree['tree'] as $node ) {
			if ( empty( $node['type'] ) || 'blob' !== $node['type'] || empty( $node['path'] ) ) {
				continue;
			}
			$path = $node['path'];

			if ( '' !== $prefix && 0 !== strpos( $path, $prefix ) ) {
				continue;
			}
			if ( ! preg_match( '/\.(md|markdown)$/i', $path ) ) {
				continue;
			}

			$seen[ $path ] = true;
			$existing      = $this->find_post_by_path( $path );

			if ( $existing && get_post_meta( $existing->ID, self::META_SHA, true ) === $node['sha'] ) {
				++$counts['skipped'];
				continue;
			}

			$content = $client->get_file_content( $path, $config['branch'] );
			if ( is_wp_error( $content ) ) {
				++$counts['errors'];
				$this->logger->log( 'error', $path . ': ' . $content->get_error_message() );
				continue;
			}

			$parsed  = $parser->parse( $content, $path );
			$postarr = $parsed['post'];

			if ( $existing ) {
				$postarr['ID'] = $existing->ID;
				$post_id       = wp_update_post( wp_slash( $postarr ), true );
			} else {
				$post_id = wp_insert_post( wp_slash( $postarr ), true );
			}

			if ( is_wp_error( $post_id ) ) {
				++$counts['errors'];
				$this->logger->log( 'error', $path . ': ' . $post_id->get_error_message() );
				continue;
			}

			update_post_meta( $post_id, self::META_PATH, $path );
			update_post_meta( $post_id, self::META_SHA, $node['sha'] );
			update_post_meta( $post_id, self::META_SYNCED, current_time( 'mysql' ) );

			foreach ( $parsed['terms'] as $taxonomy => $names ) {
				if ( ! empty( $names ) && taxonomy_exists( $taxonomy ) ) {
					wp_set_object_terms( $post_id, $names, $taxonomy, false );
				}
			}

			if ( '' !== $parsed['featured_image'] ) {
				$image = $this->sync_featured_image( $post_id, $parsed['featured_image'], $path, $blobs, $client, $config['branch'] );
				if ( is_wp_error( $image ) ) {
					$this->logger->log( 'warning', $path . ': ' . $image->get_error_message() );
				}
			}

			if ( $existing ) {
				++$counts['updated'];
			} else {
				++$counts['created'];
			}
		}

		// A truncated tree can't tell a deleted file from one GitHub left out.
		if ( ! $tree['truncated'] ) {
			$counts['removed'] = $this->handle_removed( $seen, $config['delete_behavior'] );
		}

		$this->logger->log(
			'success',
			sprintf(
				/* translators: sync summary counts. */
				__( 'Sync finished. Created %1$d, updated %2$d, skipped %3$d, removed %4$d, errors %5$d.', 'repobridgeforge' ),
				$counts['created'],
				$counts['updated'],
				$counts['skipped'],
				$counts['removed'],
				$counts['errors']
			)
		);

		update_option( 'repobridgeforge_last_sync', current_time( 'mysql' ), false );

		return $counts;
	}

	/**
	 * Set the post's featured image from a front matter `featured_image` value.
	 *
	 * An absolute http(s) URL is sideloaded. Anything else is a repo path,
	 * relative to the Markdown file's folder, or to the repo root when it
	 * starts with "/". The source and its blob SHA (or the URL) are stored so
	 * an unchanged image is not downloaded again.
	 *
	 * @param int                           $post_id
	 * @param string                        $value   Raw front matter value.
	 * @param string                        $md_path Repo path of the Markdown file.
	 * @param array                         $blobs   Tree blobs keyed by path.
	 * @param RepoBridgeForge_GitHub_Client $client
	 * @param string                        $branch
	 * @return int|WP_Error Attachment ID, or WP_Error when the image was skipped.
	 */
	private function sync_featured_image( $post_id, $value, $md_path, $blobs, $client, $branch ) {
		$is_url = (bool) preg_match( '#^https?://#i', $value );

		if ( $is_url ) {
			$source  = esc_url_raw( $value );
			$version = $source;
		} else {
			if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $value ) ) {
				return new WP_Error( 'repobridgeforge_image_scheme', sprintf( /* translators: featured_image value. */ __( 'featured_image "%s" is not an http(s) URL or a repository path.', 'repobridgeforge' ), $value ) );
			}
			$source = $this->resolve_repo_path( $value, $md_path );
			if ( '' === $source ) {
				return new WP_Error( 'repobridgeforge_image_path', sprintf( /* translators: featured_image value. */ __( 'featured_image "%s" is not a valid repository path.', 'repobridgeforge' ), $value ) );
			}
			if ( ! isset( $blobs[ $source ] ) ) {
				return new WP_Error( 'repobridgeforge_image_missing', sprintf( /* translators: repo file path. */ __( 'featured_image %s was not found in the repository.', 'repobridgeforge' ), $source ) );
			}
			$version = $blobs[ $source ]['sha'];
		}

		// Same image as last time and the post still has a featured image: nothing to do.
		$current = (int) get_post_thumbnail_id( $post_id );
		if ( $current
			&& get_post_meta( $post_id, self::META_IMAGE_SRC, true ) === $source
			&& get_post_meta( $post_id, self::META_IMAGE_SHA, true ) === $version ) {
			return $current;
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( $is_url ) {
			$attachment_id = media_sideload_image( $source, $post_id, null, 'id' );
			if ( is_wp_error( $attachment_id ) ) {
				return $attachment_id;
			}
			if ( 0 !== strpos( (string) get_post_mime_type( $attachment_id ), 'image/' ) ) {
				wp_delete_attachment( $attachment_id, true );
				return new WP_Error( 'repobridgeforge_image_type', sprintf( /* translators: featured_image value. */ __( 'featured_image %s is not an image.', 'repobridgeforge' ), $source ) );
			}
		} else {
			$attachment_id = $this->import_repo_image( $post_id, $source, $blobs[ $source ], $client, $branch );
			if ( is_wp_error( $attachment_id ) ) {
				return $attachment_id;
			}
		}

		set_post_thumbnail( $post_id, $attachment_id );
		update_post_meta( $post_id, self::META_IMAGE_SRC, $source );
		update_post_meta( $post_id, self::META_IMAGE_SHA, $version );

		return $attachment_id;
	}

	/**
	 * Download an image from the repo and add it to the media library.
	 *
	 * @param int                           $post_id
	 * @param string                        $source  Repo path of the image.
	 * @param array                         $node    Tree entry for the image.
	 * @param RepoBridgeForge_GitHub_Client $client
	 * @param string                        $branch
	 * @return int|WP_Error Attachment ID.
	 */
	private function import_repo_image( $post_id, $source, $node, $client, $branch ) {
		$filename = wp_basename( $source );
		$filetype = wp_check_filetype( $filename );
		if ( empty( $filetype['type'] ) || 0 !== strpos( $filetype['type'], 'image/' ) ) {
			return new WP_Error( 'repobridgeforge_image_type', sprintf( /* translators: repo file path. */ __( 'featured_image %s is not an allowed image type.', 'repobridgeforge' ), $source ) );
		}
		if ( isset( $node['size'] ) && (int) $node['size'] > self::MAX_IMAGE_BYTES ) {
			return new WP_Error( 'repobridgeforge_image_size', sprintf( /* translators: repo file path. */ __( 'featured_image %s is larger than 1 MB, which GitHub will not return through the Contents API.', 'repobridgeforge' ), $source ) );
		}

		$bytes = $client->get_file_content( $source, $branch );
		if ( is_wp_error( $bytes ) ) {
			return $bytes;
		}

		$upload = wp_upload_bits( $filename, null, $bytes );
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'repobridgeforge_image_upload', $source . ': ' . $upload['error'] );
		}

		// The extension said image; make sure the bytes agree.
		$mime = wp_get_image_mime( $upload['file'] );
		if ( ! $mime ) {
			wp_delete_file( $upload['file'] );
			return new WP_Error( 'repobridgeforge_image_type', sprintf( /* translators: repo file path. */ __( 'featured_image %s is not a valid image file.', 'repobridgeforge' ), $source ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $mime,
				'post_title'     => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id,
			true
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $upload['file'] );
			return $attachment_id;
		}

		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );

		return $attachment_id;
	}

	/**
	 * Resolve a featured_image path against the Markdown file's folder.
	 * A leading "/" means the repo root. "." and ".." segments are applied.
	 *
	 * @param string $value   Path from front matter.
	 * @param string $md_path Repo path of the Markdown file.
	 * @return string Repo path, or '' if it is empty or climbs above the root.
	 */
	private function resolve_repo_path( $value, $md_path ) {
		if ( 0 === strpos( $value, '/' ) ) {
			$base = '';
		} else {
			$base = dirname( $md_path );
			$base = '.' === $base ? '' : $base;
		}

		$parts = array();
		foreach ( explode( '/', $base . '/' . $value ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				if ( empty( $parts ) ) {
					return '';
				}
				array_pop( $parts );
				continue;
			}
			$parts[] = $segment;
		}
		return implode( '/', $parts );
	}

	/**
	 * Apply the delete policy to posts whose source file is gone.
	 *
	 * @param array  $seen     Paths present in this pass.
	 * @param string $behavior ignore|trash.
	 * @return int Number acted on.
	 */
	private function handle_removed( $seen, $behavior ) {
		$tracked = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::META_PATH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'no_found_rows'  => true,
			)
		);

		$acted = 0;
		foreach ( $tracked as $post_id ) {
			$path = get_post_meta( $post_id, self::META_PATH, true );
			if ( '' === $path || isset( $seen[ $path ] ) ) {
				continue;
			}
			if ( 'trash' === $behavior ) {
				wp_trash_post( $post_id );
				$this->logger->log( 'warning', sprintf( /* translators: repo file path. */ __( 'Trashed post for removed file: %s', 'repobridgeforge' ), $path ) );
				++$acted;
			} else {
				$this->logger->log( 'info', sprintf( /* translators: repo file path. */ __( 'Source file gone, post left untouched: %s', 'repobridgeforge' ), $path ) );
			}
		}
		return $acted;
	}

	/**
	 * @param string $path
	 * @return WP_Post|null
	 */
	private function find_post_by_path( $path ) {
		$found = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => self::META_PATH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $path, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return empty( $found ) ? null : $found[0];
	}

	private function normalize_prefix( $path ) {
		$path = trim( (string) $path, "/ \t\n\r\0\x0B" );
		return '' === $path ? '' : $path . '/';
	}
}
