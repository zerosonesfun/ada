<?php
/**
 * Ada Theme - UI Appearance
 *
 * Central helper for Retro vs Basic theme selection and related gates.
 *
 * @package AdaTheme\Core
 * @author Billy Wilcosky
 * @since 1.1.0
 */

namespace AdaTheme\Core;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Appearance helpers
 */
class Appearance {

	const THEME_RETRO = 'retro';
	const THEME_BASIC = 'basic';
	const DEFAULT_PRIMARY = '#000000';

	/**
	 * Initialize appearance hooks
	 */
	public static function init() {
		$instance = new self();
		$instance->setup_hooks();
	}

	/**
	 * Setup hooks
	 */
	private function setup_hooks() {
		add_filter( 'body_class', array( $this, 'filter_body_class' ) );
	}

	/**
	 * Allowed UI theme slugs
	 *
	 * @return string[]
	 */
	public static function get_allowed_themes() {
		return array( self::THEME_RETRO, self::THEME_BASIC );
	}

	/**
	 * Get active UI theme slug
	 *
	 * @return string
	 */
	public static function get_ui_theme() {
		$theme = get_option( 'ada_ui_theme', self::THEME_BASIC );
		$theme = is_string( $theme ) ? sanitize_key( $theme ) : self::THEME_BASIC;

		if ( ! in_array( $theme, self::get_allowed_themes(), true ) ) {
			return self::THEME_BASIC;
		}

		return $theme;
	}

	/**
	 * Whether Basic theme is active
	 *
	 * @return bool
	 */
	public static function is_basic() {
		return self::THEME_BASIC === self::get_ui_theme();
	}

	/**
	 * Whether Retro theme is active
	 *
	 * @return bool
	 */
	public static function is_retro() {
		return self::THEME_RETRO === self::get_ui_theme();
	}

	/**
	 * Get Basic theme primary/brand color as #rrggbb
	 *
	 * @return string
	 */
	public static function get_primary_color() {
		$color = get_option( 'ada_basic_primary', self::DEFAULT_PRIMARY );
		$sanitized = self::sanitize_hex_color( $color );

		return $sanitized ? $sanitized : self::DEFAULT_PRIMARY;
	}

	/**
	 * Relative luminance for sRGB hex (#rrggbb)
	 *
	 * @param string $hex Hex color
	 * @return float 0-1
	 */
	public static function relative_luminance( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 6 !== strlen( $hex ) ) {
			return 0.0;
		}

		$channels = array(
			hexdec( substr( $hex, 0, 2 ) ) / 255,
			hexdec( substr( $hex, 2, 2 ) ) / 255,
			hexdec( substr( $hex, 4, 2 ) ) / 255,
		);

		foreach ( $channels as $i => $channel ) {
			$channels[ $i ] = ( $channel <= 0.03928 )
				? $channel / 12.92
				: pow( ( $channel + 0.055 ) / 1.055, 2.4 );
		}

		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}

	/**
	 * Contrast ratio between two hex colors
	 *
	 * @param string $hex_a First color
	 * @param string $hex_b Second color
	 * @return float
	 */
	public static function contrast_ratio( $hex_a, $hex_b ) {
		$l1 = self::relative_luminance( $hex_a );
		$l2 = self::relative_luminance( $hex_b );
		$lighter = max( $l1, $l2 );
		$darker  = min( $l1, $l2 );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Pick black or white for text sitting on a brand color fill
	 *
	 * @param string $background_hex Background color
	 * @return string #000000 or #ffffff
	 */
	public static function contrasting_ink( $background_hex ) {
		$white = self::contrast_ratio( $background_hex, '#ffffff' );
		$black = self::contrast_ratio( $background_hex, '#000000' );

		return ( $black >= $white ) ? '#000000' : '#ffffff';
	}

	/**
	 * Sanitize a hex color to #rrggbb or empty string
	 *
	 * @param mixed $color Raw color value
	 * @return string
	 */
	public static function sanitize_hex_color( $color ) {
		if ( ! is_string( $color ) ) {
			return '';
		}

		$color = trim( $color );

		if ( function_exists( 'sanitize_hex_color' ) ) {
			$sanitized = sanitize_hex_color( $color );
			if ( $sanitized ) {
				// Normalize 3-digit to 6-digit for consistent CSS
				if ( 4 === strlen( $sanitized ) ) {
					return '#' . $sanitized[1] . $sanitized[1] . $sanitized[2] . $sanitized[2] . $sanitized[3] . $sanitized[3];
				}
				return strtolower( $sanitized );
			}
		}

		if ( preg_match( '/^#([a-fA-F0-9]{6}|[a-fA-F0-9]{3})$/', $color, $matches ) ) {
			$hex = $matches[1];
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			return '#' . strtolower( $hex );
		}

		return '';
	}

	/**
	 * Sanitize UI theme option
	 *
	 * @param mixed $value Raw value
	 * @return string
	 */
	public static function sanitize_ui_theme( $value ) {
		$value = is_string( $value ) ? sanitize_key( $value ) : self::THEME_BASIC;

		if ( ! in_array( $value, self::get_allowed_themes(), true ) ) {
			return self::THEME_BASIC;
		}

		return $value;
	}

	/**
	 * Game Mode is only available on Retro when the setting is enabled
	 *
	 * @return bool
	 */
	public static function is_game_mode_available() {
		if ( ! self::is_retro() ) {
			return false;
		}

		return '1' === get_option( 'ada_game_mode_enabled', '1' );
	}

	/**
	 * Add UI theme body classes
	 *
	 * @param string[] $classes Existing body classes
	 * @return string[]
	 */
	public function filter_body_class( $classes ) {
		$theme = self::get_ui_theme();
		$classes[] = 'ada-ui-' . $theme;

		if ( self::THEME_RETRO === $theme ) {
			$font = get_option( 'ada_retro_font', 'pixel' );
			$font = ( 'mono' === $font ) ? 'mono' : 'pixel';
			$classes[] = 'ada-font-' . $font;

			// Default true: match historical always-on scanlines when option is unset.
			if ( self::scanlines_enabled() ) {
				$classes[] = 'ada-scanlines';
			}
		}

		return $classes;
	}

	/**
	 * Whether Retro scanlines are enabled
	 *
	 * @return bool
	 */
	public static function scanlines_enabled() {
		$scanlines = get_option( 'ada_retro_scanlines', true );
		return (bool) $scanlines;
	}

	/**
	 * CSS custom properties for the Basic theme primary color
	 *
	 * @return string
	 */
	public static function get_basic_inline_css() {
		$primary   = self::get_primary_color();
		$on_fill   = self::contrasting_ink( $primary );
		// Body text sits on white; fall back to near-black if brand fails AA (~4.5:1).
		$text      = ( self::contrast_ratio( $primary, '#ffffff' ) >= 4.5 ) ? $primary : '#111111';
		$border    = $primary;
		$secondary = '#f5f5f5';

		return sprintf(
			':root{--ada-primary:%1$s;--ada-primary-contrast:%2$s;--ada-surface:#ffffff;--ada-surface-secondary:%4$s;--ada-text:%3$s;--ada-border:%1$s;--ada-accent:%1$s;--ada-shadow:rgba(0,0,0,0.08);--ada-retro-bg:var(--ada-surface);--ada-retro-bg-secondary:var(--ada-surface-secondary);--ada-retro-text:var(--ada-text);--ada-retro-border:var(--ada-border);--ada-retro-accent:var(--ada-accent);--ada-retro-shadow:var(--ada-shadow);}',
			esc_attr( $primary ),
			esc_attr( $on_fill ),
			esc_attr( $text ),
			esc_attr( $secondary )
		);
	}
}
