<?php
/**
 * Disable Frontend Dashicons module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Remove the standalone Dashicons stylesheet for signed-out visitors when queued styles do not depend on it. */
final class DisableDashicons implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_dashicons';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'performance',
			'label'       => __( 'Disable Frontend Dashicons', 'quokka-setup' ),
			'description' => __( 'Remove the standalone Dashicons stylesheet for signed-out visitors when queued styles do not depend on it.', 'quokka-setup' ),
			'warning'     => __( 'A theme or plugin that uses Dashicons without declaring a stylesheet dependency may display missing icons.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		add_action( 'wp_print_styles', array( $this, 'dequeue' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( $this, 'dequeue' ), 9 );
	}

	/** Keep Dashicons when another queued stylesheet depends on it. */
	public function dequeue(): void {
		if ( is_admin() || is_user_logged_in() || is_customize_preview() || ! wp_style_is( 'dashicons', 'enqueued' ) || wp_style_is( 'dashicons', 'done' ) ) {
			return;
		}

		/**
		 * Keep Dashicons when a theme uses its icons without declaring a dependency.
		 *
		 * @param bool $keep Whether to retain Dashicons.
		 */
		if ( apply_filters( 'quokka_setup_keep_frontend_dashicons', false ) ) {
			return;
		}

		$styles = wp_styles();
		$queue  = array_diff( $styles->queue, array( 'dashicons' ) );
		$seen   = array();

		while ( $queue ) {
			$handle = array_pop( $queue );

			if ( 'dashicons' === $handle ) {
				return;
			}

			if ( ! isset( $seen[ $handle ] ) && isset( $styles->registered[ $handle ] ) ) {
				$seen[ $handle ] = true;
				$queue           = array_merge( $queue, $styles->registered[ $handle ]->deps );
			}
		}

		wp_dequeue_style( 'dashicons' );
	}
}
