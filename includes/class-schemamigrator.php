<?php
/**
 * Core settings migrations.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Upgrades a settings snapshot one schema version at a time. */
final class SchemaMigrator {

	public const VERSION = 1;

	/**
	 * Return an upgraded snapshot, or null for an unsupported record.
	 *
	 * @param mixed $record Raw option value. Null represents an absent option.
	 * @return array|null
	 */
	public static function upgrade( mixed $record ): ?array {
		if ( null === $record ) {
			$record = array();
		}

		if ( ! is_array( $record ) ) {
			return null;
		}

		// Schema 0 stores settings directly in the option.
		if ( ! array_key_exists( 'schema_version', $record ) ) {
			$record = array(
				'schema_version' => 1,
				'values'         => $record,
			);
		}

		if ( self::VERSION !== $record['schema_version'] || ! isset( $record['values'] ) || ! is_array( $record['values'] ) ) {
			return null;
		}

		return $record;
	}
}
