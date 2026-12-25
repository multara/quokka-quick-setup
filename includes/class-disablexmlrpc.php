<?php
/**
 * Disable XML-RPC module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Disable authentication and remove WordPress and plugin methods from the standard XML-RPC dispatcher. */
final class DisableXmlRpc implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_xml_rpc';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Disable XML-RPC', 'quokka-setup' ),
			'description' => __( 'Disable authentication and remove WordPress and plugin methods from the standard XML-RPC dispatcher.', 'quokka-setup' ),
			'warning'     => __( 'Jetpack and external publishing clients may stop working. The xmlrpc.php endpoint can still respond with protocol or error messages.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		add_filter( 'xmlrpc_enabled', '__return_false', PHP_INT_MAX );
		add_filter( 'xmlrpc_methods', '__return_empty_array', PHP_INT_MAX );
	}
}
