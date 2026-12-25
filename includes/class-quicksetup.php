<?php
/**
 * Quick Setup configuration and application.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/** Builds allowlisted plans and applies them one setting at a time. */
final class QuickSetup {

	public const HISTORY = 'quokka_setup_quick_history';

	private const DASHBOARD = 'module_dashboard_cleanup_enabled';

	/**
	 * Cached groups for the current request.
	 *
	 * @var array|null
	 */
	private ?array $groups = null;

	/**
	 * Connect the wizard to existing settings and modules.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 * @param ModuleRegistry     $modules Existing module definitions.
	 */
	public function __construct( private SettingsRepository $settings, private ModuleRegistry $modules ) {}

	/** Return groups and their editable settings in display order. */
	public function groups(): array {
		if ( null !== $this->groups ) {
			return $this->groups;
		}

		$groups = array(
			'urls'        => array(
				'label'  => __( 'URLs', 'quokka-setup' ),
				'fields' => array(),
			),
			'performance' => array(
				'label'  => __( 'Performance', 'quokka-setup' ),
				'fields' => array(),
			),
			'cleanup'     => array(
				'label'  => __( 'Cleanup', 'quokka-setup' ),
				'fields' => array(),
			),
			'general'     => array(
				'label'  => __( 'General Settings', 'quokka-setup' ),
				'fields' => array(
					'blogname'        => array(
						'label' => __( 'Site Title', 'quokka-setup' ),
						'type'  => 'string',
					),
					'blogdescription' => array(
						'label' => __( 'Tagline', 'quokka-setup' ),
						'type'  => 'string',
					),
				),
			),
			'utilities'   => array(
				'label'  => __( 'Utilities', 'quokka-setup' ),
				'fields' => array(),
			),
		);

		$catalog  = array(
			'slug_transliteration'           => 'urls',
			'media_filename_transliteration' => 'urls',
			'remove_category_base'           => 'urls',
			'disable_emoji_scripts'          => 'performance',
			'dashboard_cleanup'              => 'cleanup',
			'disable_comments'               => 'cleanup',
			'disable_rss'                    => 'cleanup',
			'disable_xml_rpc'                => 'cleanup',
			'duplicate_content'              => 'utilities',
		);
		$risks    = array( 'remove_category_base', 'disable_comments', 'disable_rss', 'disable_xml_rpc' );
		$metadata = $this->modules->admin_metadata();

		foreach ( $catalog as $module => $group ) {
			$meta = $metadata[ $module ];
			$groups[ $group ]['fields'][ 'module_' . $module . '_enabled' ] = array(
				'label'       => $meta['label'],
				'type'        => 'boolean',
				'description' => $meta['description'],
				'warning'     => in_array( $module, $risks, true ) ? $meta['warning'] : '',
			);
		}

		foreach ( $metadata['dashboard_cleanup']['fields'] as $key => $widget ) {
			$groups['cleanup']['fields'][ $key ] = array(
				'label'  => $widget['label'],
				'type'   => 'boolean',
				'parent' => self::DASHBOARD,
			);
		}

		$this->groups = $groups;
		return $groups;
	}

	/** Return the settings that can be changed through the wizard. */
	public function fields(): array {
		return array_merge( ...array_column( $this->groups(), 'fields' ) );
	}

	/**
	 * Read the effective value for an allowlisted field.
	 *
	 * @param string $key Setting ID.
	 * @param array  $field Field definition.
	 */
	public function current( string $key, array $field ): bool|string {
		return 'boolean' === $field['type'] ? $this->settings->all()[ $key ] : (string) get_option( $key, '' );
	}

	/**
	 * Preselect recommendations only where they cannot replace saved choices.
	 *
	 * @param PresetInterface $preset Chosen site preset.
	 */
	public function recommendations( PresetInterface $preset ): array {
		if ( get_option( self::HISTORY, array() ) ) {
			return array();
		}

		$fields = $this->fields();
		$values = array_diff_key( array_intersect_key( $preset->values(), $fields ), $this->settings->stored_values() );

		return array_filter(
			$values,
			fn( $value, $key ) => empty( $fields[ $key ]['warning'] ) && $value !== $this->current( $key, $fields[ $key ] ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Validate selected inputs and capture what will be shown at confirmation.
	 *
	 * @param array $selected Selected field IDs and flags.
	 * @param array $input    Submitted field values.
	 * @param array $toggles  Submitted choices for module switches.
	 */
	public function plan( array $selected, array $input, array $toggles = array() ): array|WP_Error {
		$fields = $this->fields();
		$plan   = array();

		foreach ( $toggles as $key => $choice ) {
			if ( 'boolean' !== ( $fields[ $key ]['type'] ?? null ) || ! in_array( $choice, array( 'keep', '1', '0' ), true ) || isset( $selected[ $key ] ) ) {
				return self::invalid();
			}

			if ( 'keep' !== $choice ) {
				$selected[ $key ] = '1';
				$input[ $key ]    = $choice;
			}
		}

		foreach ( $selected as $key => $enabled ) {
			$field = $fields[ $key ] ?? null;
			$value = $input[ $key ] ?? null;

			if ( '1' !== $enabled || null === $field || ! is_string( $value ) ) {
				return self::invalid();
			}

			if ( 'boolean' === $field['type'] ) {
				if ( ! in_array( $value, array( '0', '1' ), true ) ) {
					return self::invalid();
				}
				$value = '1' === $value;
			} else {
				$value = sanitize_option( $key, sanitize_text_field( $value ) );
			}

			$plan[ $key ] = array(
				'before' => $this->current( $key, $field ),
				'after'  => $value,
			);
		}

		// Resolve dependencies against the full selection before generating the review.
		$dashboard_enabled = $plan[ self::DASHBOARD ]['after'] ?? $this->settings->all()[ self::DASHBOARD ];
		foreach ( array_keys( $plan ) as $key ) {
			if ( ! $dashboard_enabled && isset( $fields[ $key ]['parent'] ) ) {
				unset( $plan[ $key ] );
			}
		}

		return array_replace( array_intersect_key( $fields, $plan ), $plan );
	}

	/**
	 * Apply a confirmed plan, preserving each original value before writing.
	 *
	 * @param array $plan Confirmed per-setting changes.
	 */
	public function apply( array $plan ): array {
		$fields  = $this->fields();
		$results = array();

		// Apply the parent before its widget settings, even for reordered submissions.
		foreach ( array_replace( array_intersect_key( $fields, $plan ), $plan ) as $key => $change ) {
			$field = $fields[ $key ] ?? null;

			if (
				! current_user_can( 'manage_options' ) || null === $field
				|| ! is_array( $change )
				|| gettype( $change['before'] ?? null ) !== $field['type']
				|| gettype( $change['after'] ?? null ) !== $field['type']
			) {
				$results[ $key ] = self::invalid();
				continue;
			}

			if ( isset( $field['parent'] ) && ! $this->settings->all()[ $field['parent'] ] ) {
				$results[ $key ] = new WP_Error( 'dashboard_disabled', __( 'Dashboard Cleanup must be enabled to change its widget settings.', 'quokka-setup' ) );
				continue;
			}

			$results[ $key ] = $this->apply_one( $key, $field, $change );
		}

		return $results;
	}

	/**
	 * Apply and verify one confirmed change.
	 *
	 * @param string $key Setting ID.
	 * @param array  $field Field definition.
	 * @param array  $change Original and requested values.
	 */
	private function apply_one( string $key, array $field, array $change ): string|WP_Error {
		$current = $this->current( $key, $field );
		$target  = $change['after'];

		if ( $current === $target ) {
			return 'unchanged';
		}

		if ( $change['before'] !== $current ) {
			return new WP_Error( 'stale', __( 'This setting changed after review. Review its current value before trying again.', 'quokka-setup' ) );
		}

		$history         = get_option( self::HISTORY, array() );
		$history         = is_array( $history ) ? $history : array();
		$history[ $key ] = $change;

		if ( ! update_option( self::HISTORY, $history, false ) && get_option( self::HISTORY ) !== $history ) {
			return new WP_Error( 'backup_failed', __( 'The original value could not be saved for rollback.', 'quokka-setup' ) );
		}

		if ( 'boolean' === $field['type'] ) {
			$saved = $this->settings->save( array( $key => $target ) );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		} else {
			update_option( $key, $target );
		}

		return $target === $this->current( $key, $field )
			? 'applied'
			: new WP_Error( 'save_failed', __( 'WordPress did not save the requested value.', 'quokka-setup' ) );
	}

	/**
	 * Create an error for an unrecognized value or selection.
	 */
	private static function invalid(): WP_Error {
		return new WP_Error( 'invalid', __( 'The submitted configuration could not be verified. Review the settings and try again.', 'quokka-setup' ) );
	}
}
