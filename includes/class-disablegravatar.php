<?php
/**
 * Disable Gravatar module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Use a transparent, local placeholder for WordPress avatars that would use Gravatar. Other avatar providers can still supply an image. */
final class DisableGravatar implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_gravatar';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'performance',
			'label'       => __( 'Disable Gravatar', 'quokka-setup' ),
			'description' => __( 'Use a transparent, local placeholder for WordPress avatars that would use Gravatar. Other avatar providers can still supply an image.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		add_filter( 'pre_get_avatar_data', array( $this, 'avatar_data' ), PHP_INT_MAX );
		add_filter( 'get_avatar_data', array( $this, 'avatar_data' ), PHP_INT_MAX );
	}

	/**
	 * Replace only the default or a Gravatar avatar URL.
	 *
	 * @param array $args Avatar data.
	 * @return array
	 */
	public function avatar_data( array $args ): array {
		$url  = $args['url'] ?? '';
		$host = is_string( $url ) ? strtolower( rtrim( (string) wp_parse_url( $url, PHP_URL_HOST ), '.' ) ) : '';

		if ( '' === $url || 'gravatar.com' === $host || str_ends_with( $host, '.gravatar.com' ) ) {
			$args['url']          = includes_url( 'images/blank.gif' );
			$args['found_avatar'] = false;
		}

		return $args;
	}
}
