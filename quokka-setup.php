<?php
/**
 * Plugin Name: Quokka — Quick Setup & Cleanup
 * Description: Set up WordPress with editable presets and opt-in tools for URLs, performance, cleanup, and everyday editing.
 * Version: 1.0.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 * Text Domain: quokka-setup
 * Domain Path: /languages
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

if ( PHP_VERSION_ID < 80100 || version_compare( get_bloginfo( 'version' ), '6.5', '<' ) ) {
	return;
}

require_once __DIR__ . '/includes/class-autoloader.php';

Autoloader::register();

const VERSION = '1.0.0';

register_activation_hook( __FILE__, array( Lifecycle::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Lifecycle::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		Bootstrap::boot( __FILE__ );
	},
	20
);
