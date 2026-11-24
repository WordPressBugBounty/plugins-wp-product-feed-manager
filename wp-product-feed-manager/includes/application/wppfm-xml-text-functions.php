<?php
/**
 * XML 1.0 text sanitization helpers for feed output.
 *
 * @package WP Product Feed Manager/Application/Functions
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a Unicode code point is allowed in XML 1.0 Char production.
 *
 * Allows: tab, LF, CR, U+0020–U+D7FF, U+E000–U+FFFD, and supplementary planes U+10000–U+10FFFF.
 *
 * @param int $codepoint Unicode scalar value.
 *
 * @return bool
 */
function wppfm_is_xml_10_allowed_codepoint( $codepoint ) {
	$codepoint = (int) $codepoint;

	if ( 0x09 === $codepoint || 0x0A === $codepoint || 0x0D === $codepoint ) {
		return true;
	}

	if ( $codepoint >= 0x20 && $codepoint <= 0xD7FF ) {
		return true;
	}

	if ( $codepoint >= 0xE000 && $codepoint <= 0xFFFD ) {
		return true;
	}

	if ( $codepoint >= 0x10000 && $codepoint <= 0x10FFFF ) {
		return true;
	}

	return false;
}

/**
 * Converts the first character of a UTF-8 string to its Unicode code point.
 *
 * @param string $character Single UTF-8 character.
 *
 * @return int|null Code point or null when conversion fails.
 */
function wppfm_utf8_char_to_codepoint( $character ) {
	if ( '' === $character ) {
		return null;
	}

	if ( function_exists( 'mb_ord' ) ) {
		$codepoint = mb_ord( $character, 'UTF-8' );
		return false === $codepoint ? null : (int) $codepoint;
	}

	$bytes = $character;
	$len   = strlen( $bytes );
	if ( 1 === $len ) {
		return ord( $bytes );
	}

	if ( 2 === $len ) {
		return ( ( ord( $bytes[0] ) & 0x1F ) << 6 ) + ( ord( $bytes[1] ) & 0x3F );
	}

	if ( 3 === $len ) {
		return ( ( ord( $bytes[0] ) & 0x0F ) << 12 ) + ( ( ord( $bytes[1] ) & 0x3F ) << 6 ) + ( ord( $bytes[2] ) & 0x3F );
	}

	if ( 4 === $len ) {
		return ( ( ord( $bytes[0] ) & 0x07 ) << 18 ) + ( ( ord( $bytes[1] ) & 0x3F ) << 12 ) + ( ( ord( $bytes[2] ) & 0x3F ) << 6 ) + ( ord( $bytes[3] ) & 0x3F );
	}

	return null;
}

/**
 * Sanitize a string so it only contains characters allowed in XML 1.0.
 *
 * @param string $text Raw text destined for XML element or CDATA content.
 *
 * @return string Sanitized UTF-8 string.
 */
function wppfm_sanitize_xml_10_text( $text ) {
	list( $sanitized ) = wppfm_sanitize_xml_10_text_with_report( $text );

	return $sanitized;
}

/**
 * Sanitize XML 1.0 text and return a removal report.
 *
 * @param string $text Raw text destined for XML output.
 *
 * @return array{0: string, 1: array{removed_count: int, removed_codepoints: string[], changed: bool}} Tuple of sanitized text and report.
 */
function wppfm_sanitize_xml_10_text_with_report( $text ) {
	$report = array(
		'removed_count'       => 0,
		'removed_codepoints'  => array(),
		'changed'             => false,
	);

	if ( ! is_string( $text ) ) {
		return array( '', $report );
	}

	if ( '' === $text ) {
		return array( '', $report );
	}

	$text = function_exists( 'apply_filters' ) ? apply_filters( 'wppfm_sanitize_xml_10_text_before', $text ) : $text;

	if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $text, 'UTF-8' ) ) {
		$from_encoding = function_exists( 'mb_detect_encoding' )
			? mb_detect_encoding( $text, mb_detect_order(), true )
			: false;
		$text          = mb_convert_encoding( $text, 'UTF-8', $from_encoding ? $from_encoding : 'UTF-8' );
	}

	$removed_hex = array();

	$sanitized = preg_replace_callback(
		'/./us',
		static function ( $matches ) use ( &$report, &$removed_hex ) {
			$character = $matches[0];
			$codepoint = wppfm_utf8_char_to_codepoint( $character );

			if ( null === $codepoint ) {
				++$report['removed_count'];
				return '';
			}

			if ( wppfm_is_xml_10_allowed_codepoint( $codepoint ) ) {
				return $character;
			}

			++$report['removed_count'];
			$removed_hex[ sprintf( '0x%X', $codepoint ) ] = true;

			return '';
		},
		$text
	);

	if ( null === $sanitized ) {
		// Invalid UTF-8 for PCRE; strip bytes and try a conservative byte-level pass.
		$sanitized = '';
		$length    = strlen( $text );
		for ( $offset = 0; $offset < $length; ) {
			$byte = ord( $text[ $offset ] );
			if ( $byte < 0x20 && 0x09 !== $byte && 0x0A !== $byte && 0x0D !== $byte ) {
				++$report['removed_count'];
				$removed_hex[ sprintf( '0x%X', $byte ) ] = true;
				++$offset;
				continue;
			}
			if ( 0x7F === $byte ) {
				++$report['removed_count'];
				$removed_hex['0x7F'] = true;
				++$offset;
				continue;
			}
			$sanitized .= $text[ $offset ];
			++$offset;
		}
	}

	$report['removed_codepoints'] = array_keys( $removed_hex );
	$report['changed']            = $text !== $sanitized;

	$sanitized = function_exists( 'apply_filters' ) ? apply_filters( 'wppfm_sanitize_xml_10_text', $sanitized, $report, $text ) : $sanitized;

	return array( $sanitized, $report );
}