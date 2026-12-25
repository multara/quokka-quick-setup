<?php
/**
 * Compatibility helper for removing registered core callbacks.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Removes a known callback regardless of its priority in supported WordPress versions. */
final class CoreHooks {

	/**
	 * Remove registrations of a callback on a specific hook.
	 *
	 * @param string $hook     WordPress hook.
	 * @param string $callback Core callback name.
	 */
	public static function remove( string $hook, string $callback ): void {
		$priority = has_filter( $hook, $callback );

		while ( false !== $priority ) {
			remove_filter( $hook, $callback, $priority );
			$priority = has_filter( $hook, $callback );
		}
	}
}
