<?php

/**
 * Handles the export (download) of feed settings backup files.
 *
 * Backup files are streamed through an authenticated admin-post.php request instead of being linked directly,
 * because many hosts, web application firewalls and security plugins block public requests to .sql files.
 *
 * @package WP Product Feed Manager/User Interface/Functions
 * @since 3.25.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the admin-post.php URL that exports a backup file, including the security nonce.
 * The backup file name needs to be added as the "file" query argument.
 *
 * @since 3.25.0
 *
 * @return string the nonce protected export URL.
 */
function wppfm_get_backup_export_url() {
	// Not using wp_nonce_url() as that returns an HTML escaped URL; escaping is left to the output context.
	return add_query_arg(
		array(
			'action'   => 'wppfm_export_backup',
			'_wpnonce' => wp_create_nonce( 'wppfm-export-backup-nonce' ),
		),
		admin_url( 'admin-post.php' )
	);
}

/**
 * Resolves a requested backup file name to the full path of an existing backup file.
 *
 * Only names of .sql files that actually exist in the backup folder are accepted, which prevents path traversal
 * and the export of any other file on the server.
 *
 * @since 3.25.0
 *
 * @param string $backup_file_name the requested backup file name.
 *
 * @return string|false the full path to the backup file, or false if the file name is not a valid backup file.
 */
function wppfm_get_backup_file_path( $backup_file_name ) {
	$backup_file_name = basename( (string) $backup_file_name );

	if ( '' === $backup_file_name || '.sql' !== strtolower( substr( $backup_file_name, -4 ) ) ) {
		return false;
	}

	$backup_files = glob( WPPFM_BACKUP_DIR . '/*.sql' );

	if ( ! is_array( $backup_files ) ) {
		return false;
	}

	foreach ( $backup_files as $backup_file ) {
		if ( basename( $backup_file ) === $backup_file_name ) {
			return $backup_file;
		}
	}

	return false;
}

/**
 * Streams a backup file to the browser as a download. Gets triggered by the admin_post_wppfm_export_backup action.
 *
 * @since 3.25.0
 */
function wppfm_export_backup_file() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to export backup files.', 'wp-product-feed-manager' ), '', array( 'response' => 403 ) );
	}

	check_admin_referer( 'wppfm-export-backup-nonce' );

	// The name is validated against the existing backup files, so it is only unslashed here.
	$backup_file_name = isset( $_GET['file'] ) ? wp_unslash( $_GET['file'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by wppfm_get_backup_file_path().
	$backup_file      = wppfm_get_backup_file_path( $backup_file_name );

	if ( false === $backup_file ) {
		wp_die( esc_html__( 'A backup file with the selected name does not exists.', 'wp-product-feed-manager' ), '', array( 'response' => 404 ) );
	}

	$wp_filesystem   = wppfm_get_wp_filesystem();
	$backup_contents = $wp_filesystem->get_contents( $backup_file );

	if ( false === $backup_contents ) {
		wp_die( esc_html__( 'The backup file could not be read.', 'wp-product-feed-manager' ), '', array( 'response' => 500 ) );
	}

	// Discard any output other plugins may have buffered, as it would corrupt the downloaded file.
	while ( ob_get_level() > 0 ) {
		ob_end_clean();
	}

	// Remove characters that could break the Content-Disposition header.
	$download_name = str_replace( array( '"', '\\', "\r", "\n" ), '', basename( $backup_file ) );

	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'Content-Disposition: attachment; filename="' . $download_name . '"; filename*=UTF-8\'\'' . rawurlencode( $download_name ) );
	header( 'Content-Length: ' . strlen( $backup_contents ) );
	header( 'X-Content-Type-Options: nosniff' );

	echo $backup_contents; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw file download, not HTML output.
	exit;
}

add_action( 'admin_post_wppfm_export_backup', 'wppfm_export_backup_file' );
