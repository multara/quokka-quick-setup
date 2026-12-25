<?php
/**
 * Registry for validated settings presets.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Provides the fixed Lite presets and validates add-on presets. */
final class PresetRegistry {

	/**
	 * Connect preset validation to the shared schema.
	 *
	 * @param SettingsRepository $settings The settings repository.
	 */
	public function __construct( private SettingsRepository $settings ) {}

	/**
	 * Get the fixed website types.
	 *
	 * @return array<string, PresetInterface> Presets keyed by ID.
	 */
	public function built_ins(): array {
		$performance = array( 'module_disable_emoji_scripts_enabled' => true );
		$publishing  = array( 'module_slug_transliteration_enabled' => true );
		$dashboard   = array(
			'module_dashboard_cleanup_enabled' => true,
			'dashboard_hide_news'              => true,
			'dashboard_hide_welcome'           => true,
		);
		$editing     = array( 'module_duplicate_content_enabled' => true );

		return array(
			'blog'      => new BuiltInPreset( 'blog', __( 'Blog', 'quokka-setup' ), $performance + $publishing ),
			'business'  => new BuiltInPreset( 'business', __( 'Business Website', 'quokka-setup' ), $performance + $dashboard + $editing ),
			'portfolio' => new BuiltInPreset( 'portfolio', __( 'Portfolio', 'quokka-setup' ), $performance + $publishing + $editing ),
			'custom'    => new BuiltInPreset( 'custom', __( 'Custom', 'quokka-setup' ), array() ),
		);
	}

	/**
	 * Return valid presets keyed by ID.
	 *
	 * @return array
	 */
	public function all(): array {
		/**
		 * Extend the preset registry when a consumer requests available presets.
		 *
		 * @since 0.1.0
		 *
		 * @param array $presets Presets keyed by ID, each with a label and values.
		 */
		$built_ins = $this->built_ins();
		$presets   = apply_filters( 'quokka_setup_presets', array() );
		$valid     = array();

		foreach ( $built_ins as $id => $preset ) {
			$valid[ $id ] = array(
				'label'  => $preset->label(),
				'values' => $preset->values(),
			);
		}

		foreach ( (array) $presets as $id => $preset ) {
			if ( $preset instanceof PresetInterface && $id === $preset->id() ) {
				$preset = array(
					'label'  => $preset->label(),
					'values' => $preset->values(),
				);
			}

			if (
				! isset( $built_ins[ $id ] )
				&& is_string( $id ) && preg_match( '/^[a-z][a-z0-9_]*$/D', $id )
				&& is_array( $preset ) && is_string( $preset['label'] ?? null ) && '' !== $preset['label']
				&& is_array( $preset['values'] ?? null )
				&& ! array_key_exists( 'delete_on_uninstall', $preset['values'] )
				&& true === $this->settings->validate( $preset['values'] )
			) {
				$valid[ $id ] = $preset;
			}
		}

		return $valid;
	}
}
