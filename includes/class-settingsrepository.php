<?php
/**
 * Site-scoped typed settings.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

use WP_Error;

/** Reads and validates settings stored in a single WordPress option. */
final class SettingsRepository {

	public const OPTION = 'quokka_setup_settings';

	/**
	 * Valid settings definitions.
	 *
	 * @var array<string, array>
	 */
	private array $schema = array(
		'delete_on_uninstall' => array(
			'type'    => 'boolean',
			'default' => false,
		),
	);

	/**
	 * Build the settings schema.
	 *
	 * @param array $extensions Settings definitions supplied by add-ons and modules.
	 */
	public function __construct( array $extensions = array() ) {
		foreach ( $extensions as $key => $definition ) {
			if (
				is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]*$/D', $key )
				&& ! isset( $this->schema[ $key ] ) && is_array( $definition )
				&& isset( $definition['type'] ) && array_key_exists( 'default', $definition )
				&& self::matches_definition( $definition['default'], $definition )
			) {
				$this->schema[ $key ] = $definition;
			}
		}
	}

	/**
	 * Return the validated values of registered settings.
	 *
	 * @return array
	 */
	public function all(): array {
		$record = SchemaMigrator::upgrade( get_option( self::OPTION, null ) );
		$values = array();

		foreach ( $this->schema as $key => $definition ) {
			$value          = $record['values'][ $key ] ?? null;
			$values[ $key ] = self::matches_definition( $value, $definition ) ? $value : $definition['default'];
		}

		return $values;
	}

	/** Return keys explicitly stored by this site, including false values. */
	public function stored_values(): array {
		$record = SchemaMigrator::upgrade( get_option( self::OPTION, null ) );
		return $record['values'] ?? array();
	}

	/**
	 * Validate a patch without writing it.
	 *
	 * @param array $values Setting keys and typed values.
	 * @return true|WP_Error
	 */
	public function validate( array $values ): bool|WP_Error {
		foreach ( $values as $key => $value ) {
			if ( ! isset( $this->schema[ $key ] ) || ! self::matches_definition( $value, $this->schema[ $key ] ) ) {
				return new WP_Error( 'quokka_setup_invalid_setting', __( 'The settings contain an invalid value.', 'quokka-setup' ) );
			}
		}

		return true;
	}

	/**
	 * Validate a programmatic write while retaining previously stored add-on values.
	 *
	 * @param mixed $input    Proposed record.
	 * @param mixed $previous Previously stored option.
	 * @return mixed
	 */
	public function sanitize_record( mixed $input, mixed $previous ): mixed {
		$record = is_array( $input ) ? SchemaMigrator::upgrade( $input ) : null;
		if ( null === $record ) {
			return $previous;
		}

		$old_values = SchemaMigrator::upgrade( $previous )['values'] ?? array();

		foreach ( $record['values'] as $key => $value ) {
			if ( array_key_exists( $key, $old_values ) && $old_values[ $key ] === $value ) {
				continue;
			}

			if ( ! isset( $this->schema[ $key ] ) || ! self::matches_definition( $value, $this->schema[ $key ] ) ) {
				return $previous;
			}
		}

		return $record;
	}

	/**
	 * Return a registered setting's type.
	 *
	 * @param string $key Setting ID.
	 * @return string|null
	 */
	public function type( string $key ): ?string {
		return $this->schema[ $key ]['type'] ?? null;
	}

	/**
	 * Return the lower bound of a registered integer setting.
	 *
	 * @param string $key Setting ID.
	 * @return int|null
	 */
	public function minimum( string $key ): ?int {
		$definition = $this->schema[ $key ] ?? array();

		return 'integer' === ( $definition['type'] ?? null ) && is_int( $definition['minimum'] ?? null ) ? $definition['minimum'] : null;
	}

	/**
	 * Prepare a validated patch for persistence.
	 *
	 * @param mixed $previous Raw stored record.
	 * @param array $values   Setting keys and typed values.
	 * @return array|WP_Error
	 */
	public function prepare_update( mixed $previous, array $values ): array|WP_Error {
		$valid = $this->validate( $values );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$record = SchemaMigrator::upgrade( $previous );

		if ( null === $record ) {
			return new WP_Error( 'quokka_setup_unsupported_schema', __( 'These settings use an unsupported format.', 'quokka-setup' ) );
		}

		$previous         = $record;
		$record['values'] = array_replace( $record['values'], $values );

		/**
		 * Add internal record metadata to a validated settings patch.
		 *
		 * @param array $record   New versioned settings record.
		 * @param array $previous Previous versioned settings record.
		 */
		return apply_filters( 'quokka_setup_prepare_settings_record', $record, $previous );
	}

	/**
	 * Merge validated values into the stored record.
	 *
	 * @param array $values Setting keys and typed values.
	 * @return true|WP_Error
	 */
	public function save( array $values ): bool|WP_Error {
		$previous = get_option( self::OPTION, null );
		$record   = $this->prepare_update( $previous, $values );

		if ( is_wp_error( $record ) ) {
			return $record;
		}

		if ( $record === $previous || update_option( self::OPTION, $record, true ) || get_option( self::OPTION, null ) === $record ) {
			return true;
		}

		return new WP_Error( 'quokka_setup_save_failed', __( 'The settings could not be saved.', 'quokka-setup' ) );
	}

	/** Persist upgrades for existing records when WordPress loads the admin. */
	public function maybe_upgrade(): void {
		$previous = get_option( self::OPTION, null );
		$record   = SchemaMigrator::upgrade( $previous );

		if ( null !== $previous && null !== $record && $record !== $previous ) {
			update_option( self::OPTION, $record, true );
		}
	}

	/**
	 * Compare a value against its definition without coercion.
	 *
	 * @param mixed $value      Setting value.
	 * @param array $definition Setting type and constraints.
	 * @return bool
	 */
	private static function matches_definition( mixed $value, array $definition ): bool {
		return match ( $definition['type'] ) {
			'boolean' => is_bool( $value ),
			'integer' => is_int( $value ) && ( ! is_int( $definition['minimum'] ?? null ) || $value >= $definition['minimum'] ),
			'number'  => is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ),
			'string'  => is_string( $value ),
			default   => false,
		};
	}
}
