<?php

/**
 * WP Folder Class.
 *
 * @package WP Product Feed Manager/Setup/Classes
 * @version 2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WPPFM_Folders' ) ) :


	/**
	 * Folder Class
	 */
	class WPPFM_Folders {

		public static function make_feed_support_folder() {
			if ( ! file_exists( WPPFM_FEEDS_DIR ) ) {
				self::make_wppfm_dir( WPPFM_FEEDS_DIR );
			}
		}

		public static function make_channels_support_folder() {
			if ( ! file_exists( WPPFM_CHANNEL_DATA_DIR ) ) {
				self::make_wppfm_dir( WPPFM_CHANNEL_DATA_DIR );
			}
		}

		public static function make_backup_folder() {
			if ( ! file_exists( WPPFM_BACKUP_DIR ) ) {
				self::make_wppfm_dir( WPPFM_BACKUP_DIR );
			}

			self::protect_backup_folder();
		}

		/**
		 * Blocks direct web access to the backup files by adding an .htaccess deny rule and an empty index.php file.
		 *
		 * Backups are exported through an authenticated admin request, so the files never need to be publicly reachable.
		 * Existing protection files are left untouched.
		 *
		 * @since 3.25.0
		 */
		public static function protect_backup_folder() {
			if ( ! is_dir( WPPFM_BACKUP_DIR ) ) {
				return;
			}

			$htaccess_file = WPPFM_BACKUP_DIR . '/.htaccess';
			$index_file    = WPPFM_BACKUP_DIR . '/index.php';

			if ( file_exists( $htaccess_file ) && file_exists( $index_file ) ) {
				return;
			}

			$wp_filesystem = wppfm_get_wp_filesystem();

			// Supports both the Apache 2.4+ and the legacy Apache 2.2 access control syntax.
			$htaccess_rules = "# Prevent direct web access to the Feed Manager backup files.\n"
				. "<IfModule mod_authz_core.c>\n"
				. "\tRequire all denied\n"
				. "</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n"
				. "\tOrder deny,allow\n"
				. "\tDeny from all\n"
				. "</IfModule>\n";

			if ( ! $wp_filesystem->exists( $htaccess_file ) ) {
				$wp_filesystem->put_contents( $htaccess_file, $htaccess_rules, FS_CHMOD_FILE );
			}

			if ( ! $wp_filesystem->exists( $index_file ) ) {
				$wp_filesystem->put_contents( $index_file, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
			}
		}

		public static function make_wppfm_dir( $dir ) {
			wp_mkdir_p( $dir );
		}

		/**
		 * Deletes a directory and all its content.
		 *
		 * @since 3.12.0 - Switched from using file_put_contents to WP_Filesystem.
		 * @param string $folder_name name and path of the folder.
		 *
		 * @return boolean true when the directory has been deleted.
		 */
		public static function delete_folder( $folder_name ) {
			$wp_filesystem = wppfm_get_wp_filesystem();


			// Check if the folder exists
			if ( ! $wp_filesystem->is_dir( $folder_name ) ) {
				return false;
			}

			// Recursively delete the folder and its contents
			return $wp_filesystem->delete( $folder_name, true );
		}

		public static function copy_folder( $source_folder, $target_folder ) {
			$result = true;
			$dir    = opendir( $source_folder );

			self::make_wppfm_dir( $target_folder );

			while ( false !== ( $file = readdir( $dir ) ) ) {

				if ( ! $result ) {
					break;
				}

				if ( ( '.' != $file ) && ( '..' != $file ) ) {
					if ( is_dir( $source_folder . '/' . $file ) ) {
						self::copy_folder( $source_folder . '/' . $file, $target_folder . '/' . $file );

					} else {
						$result = copy( $source_folder . '/' . $file, $target_folder . '/' . $file );
					}
				}

				closedir( $dir );
			}

			return $result;
		}

		public static function folder_is_empty( $folder ) {
			if ( ! is_readable( $folder ) ) {
				return null;
			}

			$handle = opendir( $folder );

			while ( false !== ( $entry = readdir( $handle ) ) ) {
				if ( $entry != "." && $entry != ".." ) {
					return false;
				}
			}

			return true;
		}

	}


	// end of WPPFM_Folders_Class

endif;
