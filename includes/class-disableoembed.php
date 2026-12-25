<?php
/**
 * Disable oEmbed module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Remove WordPress oEmbed discovery tags. Existing embed rendering and the REST API remain available. */
final class DisableOEmbed implements ModuleInterface {

	private const HOST_SCRIPT = 'oembed_disable_host_script';

	/** Return the module ID. */
	public function id(): string {
		return 'disable_oembed';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'performance',
			'label'       => __( 'Disable oEmbed', 'quokka-setup' ),
			'description' => __( 'Remove WordPress oEmbed discovery tags. Existing embed rendering and the REST API remain available.', 'quokka-setup' ),
			'warning'     => __( 'Other sites may stop discovering new embeds. Removing the host script can affect automatic sizing and link handling in existing WordPress embeds.', 'quokka-setup' ),
			'fields'      => array(
				self::HOST_SCRIPT => array(
					'label' => __( 'Also remove the embed host script', 'quokka-setup' ),
				),
			),
		);
	}

	/** Return the schema for the opt-in host script control. */
	public static function schema(): array {
		return array(
			self::HOST_SCRIPT => array(
				'type'    => 'boolean',
				'default' => false,
			),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		CoreHooks::remove( 'wp_head', 'wp_oembed_add_discovery_links' );

		if ( $settings->all()[ self::HOST_SCRIPT ] ) {
			CoreHooks::remove( 'wp_head', 'wp_oembed_add_host_js' );
			CoreHooks::remove( 'embed_oembed_html', 'wp_maybe_enqueue_oembed_host_js' );
			add_action( 'wp_print_scripts', array( $this, 'dequeue' ), PHP_INT_MAX );
			add_action( 'wp_print_footer_scripts', array( $this, 'dequeue' ), 9 );
		}
	}

	/** Dequeue the WordPress embed host script before footer scripts print. */
	public function dequeue(): void {
		wp_dequeue_script( 'wp-embed' );
	}
}
