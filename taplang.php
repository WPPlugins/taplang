<?php
/**
 * Plugin Name:       TapLang - Fast Website Translation
 * Plugin URI:        https://webthinks.pl
 * Description:       Multilingual content translation for WordPress
 * Version:           1.8.5
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            webthinks
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       taplang
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

defined( 'TAPLANG_VERSION' )  || define( 'TAPLANG_VERSION',  '1.8.5' );
defined( 'TAPLANG_DB_VERSION' ) || define( 'TAPLANG_DB_VERSION', '4' );
defined( 'TAPLANG_FILE' )     || define( 'TAPLANG_FILE',     __FILE__ );
defined( 'TAPLANG_DIR' )      || define( 'TAPLANG_DIR',      plugin_dir_path( __FILE__ ) );
defined( 'TAPLANG_URL' )      || define( 'TAPLANG_URL',      plugin_dir_url( __FILE__ ) );
defined( 'TAPLANG_BASENAME' ) || define( 'TAPLANG_BASENAME', plugin_basename( __FILE__ ) );

require_once TAPLANG_DIR . 'includes/autoload.php';

register_activation_hook( __FILE__, [ 'TapLang\\Core\\Activator', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'TapLang\\Core\\Deactivator', 'deactivate' ] );

add_action( 'plugins_loaded', function () {
	require_once TAPLANG_DIR . 'includes/Helpers/functions.php';
	TapLang\Core\Activator::maybe_upgrade();
	TapLang\Core\Plugin::get_instance()->run();
} );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once TAPLANG_DIR . 'includes/CLI/TapLangCommand.php';
}
