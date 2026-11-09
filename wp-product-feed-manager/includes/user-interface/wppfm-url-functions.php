<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks if the user is on one of the plugin pages or not.
 * Also returns true when the current page cannot be defined
 *
 * @since 2.3.4
 * @since 2.30.0 Modified the function to use the actual parameters and not the url as a string.
 *
 * @return boolean
 */
function wppfm_on_any_own_plugin_page() {
	$page_param = wppfm_get_url_parameter( 'page' );

	if ( false === stripos( $page_param, WPPFM_PLUGIN_NAME ) && false === stripos( $page_param, 'wppfm-' ) ) {
		return false;
	} else {
		return true;
	}
}

/**
 * Returns the sanitized request URI for read-only admin routing checks.
 *
 * @since 3.25.0
 *
 * @return string Empty string when REQUEST_URI is missing.
 */
function wppfm_get_sanitized_request_uri() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return '';
	}

	return esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
}

/**
 * Returns true when the current request targets wp-admin/admin-ajax.php (not merely mentions it in a query arg).
 *
 * @since 3.25.0
 *
 * @return boolean
 */
function wppfm_is_plugin_admin_ajax_request() {
	if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
		return true;
	}

	$request_uri = wppfm_get_sanitized_request_uri();
	if ( '' === $request_uri ) {
		return false;
	}

	$path = wp_parse_url( $request_uri, PHP_URL_PATH );
	if ( ! is_string( $path ) || '' === $path ) {
		return false;
	}

	return (bool) preg_match( '#/wp-admin/admin-ajax\.php$#i', $path );
}

/**
 * Checks if the user is on one of the plugin pages but not on the option page
 * Also returns true when the current page cannot be defined
 *
 * @since 2.3.4
 * @since 2.30.0 - Modified the function to use the actual parameters and not the url as a string.
 * @since 3.3.0 - Modified the function to include the new pages added from the Project Blue update.
 * @since 3.12.0 - Added the use of wp_unslash() to prevent possible security issues.
 *
 * @return boolean
 */
function wppfm_on_own_main_plugin_page() {
	$ref_url = wppfm_get_sanitized_request_uri();

	// return true if the current page url has not been identified
	if ( empty( $ref_url ) ) {
		return true;
	}

	$own_plugin_pages = wppfm_valid_page_names();

	$page_param = wppfm_get_url_parameter( 'page' ) ?: '';

	// return true if the url contains the plugin name under the page attribute or if it's an ajax call
	if ( false === stripos( $page_param, WPPFM_PLUGIN_NAME ) && ! wppfm_is_plugin_admin_ajax_request() && ! in_array( $page_param, $own_plugin_pages, true ) ) {
		return false;
	} else {
		return true;
	}
}

function wppfm_get_url_parameter( $parameter_name ) {
	// URL parameters are only used to resolve admin-view context.
	// Guard against early bootstrap calls where pluggable auth functions are not loaded yet.
	if ( ! is_admin() ) {
		return null;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- This helper resolves read-only UI context from query args and does not trigger state-changing actions.
	$result = isset( $_GET[ $parameter_name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $parameter_name ] ) ) : null;
	// phpcs:enable WordPress.Security.NonceVerification.Recommended

	switch ( $parameter_name ) {
		case 'id':
			return is_numeric( $result ) ? $result : null;

		case 'feed-type':
			return in_array( $result, wppfm_valid_feed_types() ) ? $result : null;

		case 'page':
			return in_array( $result, wppfm_valid_page_names() ) ? $result : null;

		default:
			return htmlspecialchars( $result, ENT_QUOTES|ENT_SUBSTITUTE|ENT_HTML401 );
	}
}

function wppfm_valid_feed_types() {
	return array(
		'product-feed',
		'google-product-review-feed',
		'google-merchant-promotions-feed',
		'google-local-product-inventory-feed',
		'google-dynamic-remarketing-feed',
		'google-vehicle-ads-feed',
		'google-dynamic-search-ads-feed',
		'google-local-product-feed',
	);
}

function wppfm_valid_page_names() {
	return array(
		'wp-product-feed-manager',
		'wppfm-feed-editor-page',
		'wppfm-channel-manager-page',
		'wppfm-settings-page',
		'wppfm-support-page',
	);
}
