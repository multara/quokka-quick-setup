<?php
/**
 * Settings navigation and module metadata.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Builds the admin sections from the currently registered modules. */
final class AdminSections {

	/**
	 * Section labels keyed by ID.
	 *
	 * @var array<string, string>
	 */
	private array $sections;

	/**
	 * Metadata keyed by module ID.
	 *
	 * @var array
	 */
	private array $metadata;

	/**
	 * Build navigation and resolve module metadata once per screen or save.
	 *
	 * @param ModuleRegistry     $modules  Module registry.
	 * @param SettingsRepository $settings Settings repository.
	 */
	public function __construct( private ModuleRegistry $modules, private SettingsRepository $settings ) {
		$this->sections = array(
			'quick-setup'      => __( 'Quick Setup', 'quokka-setup' ),
			'overview'         => __( 'Overview', 'quokka-setup' ),
			'urls'             => __( 'URLs', 'quokka-setup' ),
			'performance'      => __( 'Performance', 'quokka-setup' ),
			'cleanup'          => __( 'Cleanup', 'quokka-setup' ),
			'general-settings' => __( 'General Settings', 'quokka-setup' ),
			'utilities'        => __( 'Utilities', 'quokka-setup' ),
		);

		/**
		 * Add sections to the Quokka settings navigation.
		 *
		 * @param array<string, string> $sections Additional sections keyed by ID.
		 */
		$extensions = apply_filters( 'quokka_setup_admin_sections', array() );

		foreach ( (array) $extensions as $id => $label ) {
			if ( is_string( $id ) && preg_match( '/^[a-z][a-z0-9_-]*$/D', $id ) && is_string( $label ) && '' !== trim( $label ) && ! isset( $this->sections[ $id ] ) ) {
				$this->sections[ $id ] = $label;
			}
		}

		$this->metadata = $this->modules->admin_metadata();
	}

	/**
	 * Return section labels in their display order.
	 *
	 * @return array
	 */
	public function sections(): array {
		return $this->sections;
	}

	/**
	 * Collect visible cards and their fields by section.
	 *
	 * @return array
	 */
	public function cards(): array {
		$cards = array();

		foreach ( $this->metadata as $id => $meta ) {
			$section = $meta['section'] ?? null;

			if ( ! is_string( $section ) || 'overview' === $section || ! isset( $this->sections[ $section ] ) || ! is_string( $meta['label'] ?? null ) || '' === trim( $meta['label'] ) ) {
				continue;
			}

			$enable_key = 'module_' . $id . '_enabled';
			$fields     = array(
				$enable_key => array(
					'type'  => 'boolean',
					'label' => $meta['label'],
				),
			);

			foreach ( (array) ( $meta['fields'] ?? array() ) as $key => $field ) {
				if ( ! is_string( $key ) || 'delete_on_uninstall' === $key || preg_match( '/^module_.*_enabled$/D', $key ) || ! is_string( $field['label'] ?? null ) ) {
					continue;
				}

				$type = $this->settings->type( $key );

				if ( null !== $type ) {
					$fields[ $key ] = array(
						'type'        => $type,
						'minimum'     => $this->settings->minimum( $key ),
						'parent'      => $enable_key,
						'label'       => $field['label'],
						'description' => (string) ( $field['description'] ?? '' ),
					);
				}
			}

			$cards[ $section ][ $id ] = array(
				'label'       => $meta['label'],
				'description' => (string) ( $meta['description'] ?? '' ),
				'warning'     => (string) ( $meta['warning'] ?? '' ),
				'conflicts'   => (array) ( $meta['conflicts'] ?? array() ),
				'details'     => $meta['details'] ?? null,
				'panel'       => $meta['panel'] ?? null,
				'fields'      => $fields,
			);
		}

		$cards['cleanup']['quokka-core-uninstall'] = array(
			'label'       => __( 'Remove Quokka settings on deletion', 'quokka-setup' ),
			'description' => __( 'Remove saved Quokka settings for this site when you delete the plugin.', 'quokka-setup' ),
			'warning'     => __( 'Deleting the plugin with this setting enabled permanently removes its saved settings for this site.', 'quokka-setup' ),
			'conflicts'   => array(),
			'fields'      => array(
				'delete_on_uninstall' => array(
					'type'  => 'boolean',
					'label' => __( 'Remove Quokka settings on deletion', 'quokka-setup' ),
				),
			),
		);

		return $cards;
	}

	/**
	 * Return the fields a given section is allowed to update.
	 *
	 * @param string $section Section ID.
	 * @return array
	 */
	public function fields( string $section ): array {
		$fields = array();

		foreach ( $this->cards()[ $section ] ?? array() as $card ) {
			$fields += $card['fields'];
		}

		return $fields;
	}

	/**
	 * Return labels for the active features, including headless modules.
	 *
	 * @param array $values Validated settings values.
	 * @return string[]
	 */
	public function active_features( array $values ): array {
		$active = array();

		foreach ( $this->modules->ids() as $id ) {
			if ( true === ( $values[ 'module_' . $id . '_enabled' ] ?? false ) ) {
				$label    = $this->metadata[ $id ]['label'] ?? null;
				$active[] = is_string( $label ) && '' !== trim( $label ) ? $label : $id;
			}
		}

		return $active;
	}
}
