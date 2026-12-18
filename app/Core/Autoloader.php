<?php
/**
 * Ada Theme - Autoloader
 *
 * @package AdaTheme\Core
 * @author Billy Wilcosky
 * @since 1.0.0
 */

namespace AdaTheme\Core;

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PSR-4 Autoloader
 */
class Autoloader {

	/**
	 * Register autoloader
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load class file
	 *
	 * @param string $class Fully qualified class name
	 */
	public static function load( $class ) {
		// Only handle AdaTheme namespace
		if ( strpos( $class, 'AdaTheme\\' ) !== 0 ) {
			return;
		}

		// Remove namespace prefix
		$class = str_replace( 'AdaTheme\\', '', $class );
		
		// Convert namespace separators to directory separators
		$file = str_replace( '\\', DIRECTORY_SEPARATOR, $class );
		
		// Build file path
		$file_path = ADA_THEME_INC . DIRECTORY_SEPARATOR . $file . '.php';
		
		// Load file if it exists
		if ( file_exists( $file_path ) ) {
			require_once $file_path;
		}
	}
}

