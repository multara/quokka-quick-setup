<?php
/**
 * Activation, deactivation and opt-in uninstall.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Manages the lifetime of the plugin settings. */
final class Lifecycle {

	/**
	 * Initialize storage on individual-site activation.
	 *
	 * @param bool $network_wide Whether the plugin is activated for the network.
	 */
	public static function activate( bool $network_wide ): void {
		if ( ! $network_wide ) {
			add_option( SettingsRepository::OPTION, SchemaMigrator::upgrade( null ), '', true );
		}
	}

	/**
	 * Keep settings and clear SEO caches for sites using shortened category paths.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for the network.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			self::for_each_site( array( self::class, 'maybe_clear_seo_cache' ) );
			return;
		}

		self::maybe_clear_seo_cache();
	}

	/** Clear SEO caches for the current site when its category URLs were active. */
	private static function maybe_clear_seo_cache(): void {
		$record = SchemaMigrator::upgrade( get_option( SettingsRepository::OPTION, null ) );

		if ( true === ( $record['values']['module_remove_category_base_enabled'] ?? false ) ) {
			RemoveCategoryBase::clear_seo_cache();
		}
	}

	/** Remove settings only on sites that opted in. */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::maybe_delete_settings();
			return;
		}

		self::for_each_site( array( self::class, 'maybe_delete_settings' ) );
	}

	/**
	 * Run a lifecycle callback once per site, in batches.
	 *
	 * @param callable $callback Site-scoped operation.
	 */
	private static function for_each_site( callable $callback ): void {
		$limit  = 100;
		$offset = 0;

		do {
			$site_ids = get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => $limit,
					'offset'                 => $offset,
					'orderby'                => 'id',
					'order'                  => 'ASC',
					'update_site_cache'      => false,
					'update_site_meta_cache' => false,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );

				try {
					$callback();
				} finally {
					restore_current_blog();
				}
			}

			$offset += $limit;
			$count   = count( $site_ids );
		} while ( $count === $limit );
	}

	/** Delete the current site's settings after checking stored consent. */
	private static function maybe_delete_settings(): void {
		$record = SchemaMigrator::upgrade( get_option( SettingsRepository::OPTION, null ) );

		if ( true === ( $record['values']['delete_on_uninstall'] ?? false ) ) {
			delete_option( SettingsRepository::OPTION );
			delete_option( QuickSetup::HISTORY );
		}
	}
}
