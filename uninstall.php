<?php
/**
 * WordPress uninstall entry point.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

( defined( 'ABSPATH' ) && defined( 'WP_UNINSTALL_PLUGIN' ) ) || exit;

if ( PHP_VERSION_ID < 80100 ) {
	return;
}

require_once __DIR__ . '/includes/class-autoloader.php';

Autoloader::register();
Lifecycle::uninstall();
