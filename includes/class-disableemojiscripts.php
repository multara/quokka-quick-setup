<?php
/**
 * Disable Emoji Scripts module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Skip the WordPress emoji compatibility scripts and styles. Unicode emoji still render with the device fonts. */
final class DisableEmojiScripts implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_emoji_scripts';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'performance',
			'label'       => __( 'Disable Emoji Scripts', 'quokka-setup' ),
			'description' => __( 'Skip the WordPress emoji compatibility scripts and styles. Unicode emoji still render with the device fonts.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		foreach ( array( 'wp_head', 'embed_head', 'login_head' ) as $hook ) {
			CoreHooks::remove( $hook, 'print_emoji_detection_script' );
		}

		foreach ( array( 'wp_enqueue_scripts', 'login_enqueue_scripts', 'enqueue_embed_scripts' ) as $hook ) {
			CoreHooks::remove( $hook, 'wp_enqueue_emoji_styles' );
		}

		foreach ( array( 'wp_print_styles', 'login_head', 'embed_head' ) as $hook ) {
			CoreHooks::remove( $hook, 'print_emoji_styles' );
		}

		CoreHooks::remove( 'wp_resource_hints', 'wp_emoji_resource_hint' );
		CoreHooks::remove( 'the_content_feed', 'wp_staticize_emoji' );
		CoreHooks::remove( 'comment_text_rss', 'wp_staticize_emoji' );
		CoreHooks::remove( 'wp_mail', 'wp_staticize_emoji_for_email' );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'remove_admin_callbacks' ) );
		}
	}

	/** Remove emoji callbacks registered by the WordPress admin bootstrap. */
	public function remove_admin_callbacks(): void {
		CoreHooks::remove( 'admin_print_scripts', 'print_emoji_detection_script' );
		CoreHooks::remove( 'admin_print_styles', 'print_emoji_styles' );
		CoreHooks::remove( 'admin_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	}
}
