<?php
/**
 * Namespace-scoped class loader.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Loads the Lite classes using WordPress file naming conventions. */
final class Autoloader {

	/** Register the loader. */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Load a class owned by Lite.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$name = substr( $class_name, strlen( $prefix ) );

		if ( 'ModuleInterface' === $name ) {
			require_once __DIR__ . '/interface-module.php';
			return;
		}

		if ( 'PresetInterface' === $name ) {
			require_once __DIR__ . '/interface-preset.php';
			return;
		}

		if ( ! preg_match( '/^[A-Z][A-Za-z0-9]*$/D', $name ) ) {
			return;
		}

		$file = __DIR__ . '/class-' . strtolower( $name ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
