<?php
/**
 * Disable RSS module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Return HTTP 410 Gone for WordPress RSS, RDF and Atom feeds, including comment feeds. */
final class DisableRss implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_rss';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Disable RSS', 'quokka-setup' ),
			'description' => __( 'Return HTTP 410 Gone for WordPress RSS, RDF and Atom feeds, including comment feeds.', 'quokka-setup' ),
			'warning'     => __( 'Feed readers and services that subscribe to these feeds will stop receiving updates.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		CoreHooks::remove( 'wp_head', 'feed_links' );
		CoreHooks::remove( 'wp_head', 'feed_links_extra' );
		add_action( 'template_redirect', array( $this, 'reject_feed_request' ), 0 );
	}

	/** Return a Gone response for feeds before canonical redirects. */
	public function reject_feed_request(): void {
		if ( is_feed() ) {
			nocache_headers();
			wp_die( esc_html__( 'This feed is no longer available.', 'quokka-setup' ), '', array( 'response' => 410 ) );
		}
	}
}
