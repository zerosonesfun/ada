<?php
/**
 * Ada Theme - Private Resume Storage
 *
 * Stores resumes under uploads/ada-resumes/ (not publicly linked).
 * Downloads must go through the authenticated REST endpoint.
 *
 * Nginx hosts should also deny direct access, for example:
 *   location ^~ /wp-content/uploads/ada-resumes/ { deny all; }
 *
 * @package AdaTheme\ATS
 * @author Billy Wilcosky
 * @since 1.2.0
 */

namespace AdaTheme\ATS;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private resume file storage helpers
 */
class ResumeStorage {

	const META_PATH = 'ada_resume_path';
	const META_URL  = 'ada_resume_url'; // Legacy public URL; migrated when found.
	const DIR_SLUG  = 'ada-resumes';

	/**
	 * Absolute path to the private resumes root
	 *
	 * @return string
	 */
	public static function get_root_dir() {
		$uploads = wp_upload_dir();
		$base    = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : WP_CONTENT_DIR . '/uploads';
		return trailingslashit( $base ) . self::DIR_SLUG;
	}

	/**
	 * Ensure private root exists with deny rules
	 *
	 * @return bool
	 */
	public static function ensure_protected_dir() {
		$root = self::get_root_dir();

		if ( ! wp_mkdir_p( $root ) ) {
			return false;
		}

		$htaccess = $root . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents(
				$htaccess,
				"# Ada private resumes - deny direct HTTP access (Apache).\n"
				. "<IfModule mod_authz_core.c>\n"
				. "\tRequire all denied\n"
				. "</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n"
				. "\tDeny from all\n"
				. "</IfModule>\n"
			);
		}

		$index = $root . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		return true;
	}

	/**
	 * Filter upload_dir for resume uploads only
	 *
	 * @param array $dirs Upload dirs
	 * @return array
	 */
	public static function filter_upload_dir( $dirs ) {
		$subdir = '/' . self::DIR_SLUG . $dirs['subdir'];
		$dirs['subdir'] = $subdir;
		$dirs['path']   = $dirs['basedir'] . $subdir;
		$dirs['url']    = $dirs['baseurl'] . $subdir;
		return $dirs;
	}

	/**
	 * Handle a resume file upload into the private directory
	 *
	 * @param array $file $_FILES['resume'] style array
	 * @return array|\WP_Error { file, url, type, relative_path }
	 */
	public static function handle_upload( $file ) {
		if ( empty( $file ) || ! is_array( $file ) ) {
			return new \WP_Error( 'upload_error', __( 'No resume file provided.', 'ada-theme' ) );
		}

		self::ensure_protected_dir();

		require_once ABSPATH . 'wp-admin/includes/file.php';

		$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		$allowed_ext = array( 'pdf', 'doc', 'docx' );
		if ( ! in_array( $ext, $allowed_ext, true ) ) {
			return new \WP_Error( 'invalid_file_extension', __( 'Invalid file extension. Only PDF and Word documents are allowed.', 'ada-theme' ) );
		}

		// Opaque filename (no applicant-provided name).
		$opaque = strtolower( wp_generate_password( 20, false, false ) );
		$file['name'] = $opaque . '.' . $ext;

		add_filter( 'upload_dir', array( __CLASS__, 'filter_upload_dir' ) );
		$upload = wp_handle_upload( $file, array( 'test_form' => false ) );
		remove_filter( 'upload_dir', array( __CLASS__, 'filter_upload_dir' ) );

		if ( isset( $upload['error'] ) ) {
			return new \WP_Error( 'upload_failed', $upload['error'] );
		}

		$relative = self::absolute_to_relative( $upload['file'] );
		if ( ! $relative ) {
			return new \WP_Error( 'upload_failed', __( 'Could not resolve private resume path.', 'ada-theme' ) );
		}

		$upload['relative_path'] = $relative;
		return $upload;
	}

	/**
	 * Convert absolute file path to relative path under private root
	 *
	 * @param string $absolute Absolute path
	 * @return string|false
	 */
	public static function absolute_to_relative( $absolute ) {
		$root = wp_normalize_path( trailingslashit( self::get_root_dir() ) );
		$file = wp_normalize_path( $absolute );

		if ( 0 !== strpos( $file, $root ) ) {
			return false;
		}

		return ltrim( substr( $file, strlen( $root ) ), '/' );
	}

	/**
	 * Resolve absolute path from relative path with traversal checks
	 *
	 * @param string $relative Relative path under private root
	 * @return string|false Absolute path or false
	 */
	public static function relative_to_absolute( $relative ) {
		$relative = str_replace( '\\', '/', (string) $relative );
		$relative = ltrim( $relative, '/' );

		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return false;
		}

		$basename = basename( $relative );
		if ( '' === $basename || '.' === $basename[0] || 'index.php' === strtolower( $basename ) ) {
			return false;
		}

		$ext = strtolower( pathinfo( $basename, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'pdf', 'doc', 'docx' ), true ) ) {
			return false;
		}

		$root = wp_normalize_path( trailingslashit( self::get_root_dir() ) );
		$full = wp_normalize_path( $root . $relative );

		if ( 0 !== strpos( $full, $root ) ) {
			return false;
		}

		$real_root = realpath( $root );
		if ( false === $real_root ) {
			return false;
		}
		$real_root = wp_normalize_path( trailingslashit( $real_root ) );

		if ( ! file_exists( $full ) ) {
			return false;
		}

		$real_file = realpath( $full );
		if ( false === $real_file ) {
			return false;
		}
		$real_file = wp_normalize_path( $real_file );

		if ( 0 !== strpos( $real_file, $real_root ) ) {
			return false;
		}

		return $real_file;
	}

	/**
	 * Store resume meta after a successful private upload
	 *
	 * @param int    $candidate_id Candidate ID
	 * @param string $relative_path Relative path under private root
	 */
	public static function set_path_meta( $candidate_id, $relative_path ) {
		$candidate_id = absint( $candidate_id );
		$relative_path = sanitize_text_field( $relative_path );
		update_post_meta( $candidate_id, self::META_PATH, $relative_path );
		// Clear legacy public URL so it is never preferred.
		delete_post_meta( $candidate_id, self::META_URL );
	}

	/**
	 * Whether the candidate has a resume on file (private or legacy)
	 *
	 * @param int $candidate_id Candidate ID
	 * @return bool
	 */
	public static function has_resume( $candidate_id ) {
		return (bool) self::get_absolute_path( $candidate_id );
	}

	/**
	 * Authenticated download URL for staff UI
	 *
	 * @param int $candidate_id Candidate ID
	 * @return string Empty if no resume
	 */
	public static function get_download_url( $candidate_id ) {
		$candidate_id = absint( $candidate_id );
		if ( ! $candidate_id || ! self::has_resume( $candidate_id ) ) {
			return '';
		}

		return rest_url( 'ada/v1/candidates/' . $candidate_id . '/resume' );
	}

	/**
	 * Absolute filesystem path for a candidate resume
	 *
	 * @param int $candidate_id Candidate ID
	 * @return string|false
	 */
	public static function get_absolute_path( $candidate_id ) {
		$candidate_id = absint( $candidate_id );
		if ( ! $candidate_id ) {
			return false;
		}

		self::maybe_migrate_candidate( $candidate_id );

		$relative = get_post_meta( $candidate_id, self::META_PATH, true );
		if ( $relative ) {
			$path = self::relative_to_absolute( $relative );
			if ( $path ) {
				return $path;
			}
		}

		// Legacy public URL still present and not yet migrated.
		$legacy_url = get_post_meta( $candidate_id, self::META_URL, true );
		if ( $legacy_url ) {
			$path = self::url_to_path( $legacy_url );
			if ( $path && file_exists( $path ) ) {
				return $path;
			}
		}

		return false;
	}

	/**
	 * Map a public uploads URL to a local path
	 *
	 * @param string $url File URL
	 * @return string|false
	 */
	public static function url_to_path( $url ) {
		$uploads = wp_upload_dir();
		if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) {
			return false;
		}

		$url = strtok( (string) $url, '?' );
		$baseurl = set_url_scheme( $uploads['baseurl'] );
		$url_norm = set_url_scheme( $url );

		if ( 0 !== strpos( $url_norm, $baseurl ) ) {
			// Try without scheme normalization.
			if ( 0 !== strpos( $url, $uploads['baseurl'] ) ) {
				return false;
			}
			$relative = substr( $url, strlen( $uploads['baseurl'] ) );
		} else {
			$relative = substr( $url_norm, strlen( $baseurl ) );
		}

		$relative = ltrim( str_replace( '\\', '/', $relative ), '/' );
		if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
			return false;
		}

		$path = wp_normalize_path( trailingslashit( $uploads['basedir'] ) . $relative );
		return $path;
	}

	/**
	 * Delete resume file(s) and meta for a candidate
	 *
	 * @param int $candidate_id Candidate ID
	 * @return bool True if something was removed
	 */
	public static function delete_for_candidate( $candidate_id ) {
		$candidate_id = absint( $candidate_id );
		$removed = false;

		$relative = get_post_meta( $candidate_id, self::META_PATH, true );
		if ( $relative ) {
			$path = self::relative_to_absolute( $relative );
			if ( $path && file_exists( $path ) ) {
				wp_delete_file( $path );
				$removed = true;
			}
			delete_post_meta( $candidate_id, self::META_PATH );
		}

		$legacy_url = get_post_meta( $candidate_id, self::META_URL, true );
		if ( $legacy_url ) {
			$path = self::url_to_path( $legacy_url );
			if ( $path && file_exists( $path ) ) {
				// Only delete if not already under private root (handled above).
				$private = self::absolute_to_relative( $path );
				if ( ! $private ) {
					wp_delete_file( $path );
					$removed = true;
				}
			}
			$attachment_id = attachment_url_to_postid( $legacy_url );
			if ( $attachment_id ) {
				wp_delete_attachment( $attachment_id, true );
				$removed = true;
			}
			delete_post_meta( $candidate_id, self::META_URL );
		}

		return $removed;
	}

	/**
	 * Migrate a single candidate from legacy public URL to private path
	 *
	 * @param int $candidate_id Candidate ID
	 * @return bool True if migrated
	 */
	public static function maybe_migrate_candidate( $candidate_id ) {
		$candidate_id = absint( $candidate_id );
		$existing = get_post_meta( $candidate_id, self::META_PATH, true );
		if ( $existing ) {
			$path = self::relative_to_absolute( $existing );
			if ( $path ) {
				return false; // Already private.
			}
		}

		$legacy_url = get_post_meta( $candidate_id, self::META_URL, true );
		if ( empty( $legacy_url ) ) {
			return false;
		}

		$source = self::url_to_path( $legacy_url );
		if ( ! $source || ! file_exists( $source ) ) {
			// Stale legacy URL — clear so migration batch can advance.
			delete_post_meta( $candidate_id, self::META_URL );
			return false;
		}

		$ext = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'pdf', 'doc', 'docx' ), true ) ) {
			// Do not move/delete non-resume files that may have been stored incorrectly.
			delete_post_meta( $candidate_id, self::META_URL );
			return false;
		}

		// Already inside private dir somehow.
		$already = self::absolute_to_relative( $source );
		if ( $already ) {
			self::set_path_meta( $candidate_id, $already );
			return true;
		}

		self::ensure_protected_dir();

		$uploads = wp_upload_dir();
		$subdir  = trailingslashit( $uploads['subdir'] ); // e.g. /2026/03
		$subdir  = trim( $subdir, '/' );
		$dest_dir = trailingslashit( self::get_root_dir() );
		if ( $subdir ) {
			$dest_dir .= trailingslashit( $subdir );
		}

		if ( ! wp_mkdir_p( $dest_dir ) ) {
			return false;
		}

		$opaque = strtolower( wp_generate_password( 20, false, false ) ) . '.' . $ext;
		$dest   = $dest_dir . $opaque;

		// Copy into private storage first, then remove the public original (and attachment if any).
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
		if ( ! @copy( $source, $dest ) ) {
			return false;
		}

		$relative = self::absolute_to_relative( $dest );
		if ( ! $relative ) {
			wp_delete_file( $dest );
			return false;
		}

		$attachment_id = attachment_url_to_postid( $legacy_url );
		if ( $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		} else {
			wp_delete_file( $source );
		}

		self::set_path_meta( $candidate_id, $relative );
		return true;
	}

	/**
	 * Batch-migrate legacy public resumes (for Settings visit)
	 *
	 * @param int $limit Max candidates to process
	 * @return int Number migrated
	 */
	public static function migrate_batch( $limit = 25 ) {
		$limit = max( 1, absint( $limit ) );

		$query = new \WP_Query( array(
			'post_type'      => 'ada_candidate',
			'post_status'    => 'any',
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'meta_query'     => array(
				array(
					'key'     => self::META_URL,
					'compare' => 'EXISTS',
				),
			),
			'no_found_rows'  => true,
		) );

		$migrated = 0;
		foreach ( $query->posts as $candidate_id ) {
			// Skip if already has a working private path.
			$path_meta = get_post_meta( $candidate_id, self::META_PATH, true );
			if ( $path_meta && self::relative_to_absolute( $path_meta ) ) {
				delete_post_meta( $candidate_id, self::META_URL );
				continue;
			}
			if ( self::maybe_migrate_candidate( $candidate_id ) ) {
				$migrated++;
			}
		}

		return $migrated;
	}

	/**
	 * Delete orphaned files under the private resumes directory
	 *
	 * @return int Number of files deleted
	 */
	public static function cleanup_orphaned_files() {
		$root = self::get_root_dir();
		if ( ! is_dir( $root ) ) {
			return 0;
		}

		global $wpdb;
		$referenced = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''",
				self::META_PATH
			)
		);
		$referenced = array_fill_keys( array_map( 'strval', $referenced ), true );

		$deleted = 0;
		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS )
		);

		$cutoff = time() - HOUR_IN_SECONDS;

		foreach ( $iterator as $file ) {
			if ( ! $file->isFile() ) {
				continue;
			}
			$name = $file->getFilename();
			if ( '.htaccess' === $name || 'index.php' === $name ) {
				continue;
			}

			// Skip very recent files (in-flight uploads before meta is written).
			if ( (int) $file->getMTime() > $cutoff ) {
				continue;
			}

			$absolute = wp_normalize_path( $file->getPathname() );
			$relative = self::absolute_to_relative( $absolute );
			if ( ! $relative ) {
				continue;
			}

			if ( isset( $referenced[ $relative ] ) ) {
				continue;
			}

			wp_delete_file( $absolute );
			$deleted++;
		}

		return $deleted;
	}
}
