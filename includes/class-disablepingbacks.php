<?php
/**
 * Disable Pingbacks module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Stop sending and accepting WordPress pingbacks and trackbacks. Existing entries stay in the database. */
final class DisablePingbacks implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_pingbacks';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Disable Pingbacks', 'quokka-setup' ),
			'description' => __( 'Stop sending and accepting WordPress pingbacks and trackbacks. Existing entries stay in the database.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		CoreHooks::remove( 'do_all_pings', 'do_all_pingbacks' );
		CoreHooks::remove( 'do_all_pings', 'do_all_trackbacks' );
		add_filter( 'pings_open', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_comment_approved', array( $this, 'reject_ping_comment' ), PHP_INT_MAX, 2 );
		add_action( 'pre_ping', array( $this, 'clear_ping_links' ) );
		add_action( 'pre_trackback_post', array( $this, 'reject_trackback' ), 0 );
		add_filter( 'wp_headers', array( $this, 'remove_header' ) );
		add_filter( 'xmlrpc_methods', array( $this, 'remove_methods' ), PHP_INT_MAX );
	}

	/**
	 * Empty the outgoing link list before native pingback delivery.
	 *
	 * @param array $links Outgoing links passed by reference.
	 */
	public function clear_ping_links( array &$links ): void {
		$links = array();
	}

	/**
	 * Reject new pingback and trackback entries through WordPress comment moderation.
	 *
	 * @param mixed $approved Approval status.
	 * @param array $comment  New comment data.
	 * @return mixed
	 */
	public function reject_ping_comment( mixed $approved, array $comment ): mixed {
		if ( in_array( $comment['comment_type'] ?? '', array( 'pingback', 'trackback' ), true ) ) {
			return new \WP_Error( 'quokka_setup_pings_closed', __( 'Pingbacks and trackbacks are closed on this site.', 'quokka-setup' ), array( 'status' => 403 ) );
		}

		return $approved;
	}

	/** Reject direct submissions to the native trackback endpoint. */
	public function reject_trackback(): void {
		if ( function_exists( 'trackback_response' ) ) {
			trackback_response( 1, __( 'Trackbacks are closed on this site.', 'quokka-setup' ) );
		}
	}

	/**
	 * Remove the native pingback discovery header.
	 *
	 * @param array $headers WordPress response headers.
	 * @return array
	 */
	public function remove_header( array $headers ): array {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Remove both core pingback XML-RPC methods.
	 *
	 * @param array $methods XML-RPC methods.
	 * @return array
	 */
	public function remove_methods( array $methods ): array {
		unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
		return $methods;
	}
}
