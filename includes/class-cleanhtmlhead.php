<?php
/**
 * Clean HTML Head module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Removes individual WordPress metadata elements from the HTML head. */
final class CleanHtmlHead implements ModuleInterface {

	private const CALLBACKS = array(
		'head_remove_generator'      => array( 'wp_generator' ),
		'head_remove_rsd'            => array( 'rsd_link' ),
		'head_remove_shortlink'      => array( 'wp_shortlink_wp_head' ),
		'head_remove_rest_discovery' => array( 'rest_output_link_wp_head' ),
		'head_remove_legacy_links'   => array( 'wlwmanifest_link', 'index_rel_link', 'parent_post_rel_link', 'start_post_rel_link', 'adjacent_posts_rel_link_wp_head' ),
	);

	/** Return the module ID. */
	public function id(): string {
		return 'clean_html_head';
	}

	/** Return localized settings metadata for available core callbacks. */
	public function admin(): array {
		$labels = array(
			'head_remove_generator'      => __( 'Remove the generator meta tag', 'quokka-setup' ),
			'head_remove_rsd'            => __( 'Remove the RSD discovery link', 'quokka-setup' ),
			'head_remove_shortlink'      => __( 'Remove the shortlink tag', 'quokka-setup' ),
			'head_remove_rest_discovery' => __( 'Remove the REST API discovery tag', 'quokka-setup' ),
			'head_remove_legacy_links'   => __( 'Remove registered legacy manifest and relation links', 'quokka-setup' ),
		);
		$fields = array();

		foreach ( self::CALLBACKS as $key => $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( false !== has_action( 'wp_head', $callback ) ) {
					$fields[ $key ] = array( 'label' => $labels[ $key ] );
					break;
				}
			}
		}

		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Clean HTML Head', 'quokka-setup' ),
			'description' => __( 'Choose which tags to remove from the HTML head. REST routes and HTTP discovery headers stay available.', 'quokka-setup' ),
			'fields'      => $fields,
		);
	}

	/** Return the schema for the head switches. */
	public static function schema(): array {
		return array_fill_keys(
			array_keys( self::CALLBACKS ),
			array(
				'type'    => 'boolean',
				'default' => false,
			)
		);
	}

	/**
	 * Remove the selected callbacks before the public head renders.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		$values = $settings->all();

		add_action(
			'wp_head',
			static function () use ( $values ): void {
				foreach ( self::CALLBACKS as $key => $callbacks ) {
					if ( $values[ $key ] ) {
						foreach ( $callbacks as $callback ) {
							CoreHooks::remove( 'wp_head', $callback );
						}
					}
				}
			},
			0
		);
	}
}
