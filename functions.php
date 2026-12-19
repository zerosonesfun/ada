<?php
/**
 * Ada Theme - Main Functions File
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define theme constants
define( 'ADA_THEME_VERSION', '2.3.0' );
define( 'ADA_THEME_PATH', get_template_directory() );
define( 'ADA_THEME_URL', get_template_directory_uri() );
define( 'ADA_THEME_INC', ADA_THEME_PATH . '/app' );

// Autoloader
require_once ADA_THEME_INC . '/Core/Autoloader.php';
AdaTheme\Core\Autoloader::register();

// Initialize theme
require_once ADA_THEME_INC . '/Core/Theme.php';
require_once ADA_THEME_INC . '/Core/Activator.php';
require_once ADA_THEME_INC . '/Blocks/AdaNavBlock.php';
AdaTheme\Core\Theme::init();

