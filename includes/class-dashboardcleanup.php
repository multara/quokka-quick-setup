<?php
/**
 * Dashboard Cleanup module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Hides selected core dashboard widgets without changing user preferences. */
final class DashboardCleanup implements ModuleInterface {

	private const WIDGETS = array(
		'dashboard_hide_site_health' => 'dashboard_site_health',
		'dashboard_hide_glance'      => 'dashboard_right_now',
		'dashboard_hide_activity'    => 'dashboard_activity',
		'dashboard_hide_quick_draft' => 'dashboard_quick_press',
		'dashboard_hide_news'        => 'dashboard_primary',
	);

	private const WELCOME = 'dashboard_hide_welcome';

	/** Return the module ID. */
	public function id(): string {
		return 'dashboard_cleanup';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Dashboard Cleanup', 'quokka-setup' ),
			'description' => __( 'Hide selected WordPress widgets on this site’s dashboard without changing personal Screen Options.', 'quokka-setup' ),
			'fields'      => array(
				'dashboard_hide_site_health' => array( 'label' => __( 'Hide Site Health Status', 'quokka-setup' ) ),
				'dashboard_hide_glance'      => array( 'label' => __( 'Hide At a Glance', 'quokka-setup' ) ),
				'dashboard_hide_activity'    => array( 'label' => __( 'Hide Activity', 'quokka-setup' ) ),
				'dashboard_hide_quick_draft' => array( 'label' => __( 'Hide Quick Draft', 'quokka-setup' ) ),
				'dashboard_hide_news'        => array( 'label' => __( 'Hide WordPress Events and News', 'quokka-setup' ) ),
				self::WELCOME                => array( 'label' => __( 'Hide the welcome panel', 'quokka-setup' ) ),
			),
		);
	}

	/** Return the schema for the dashboard switches. */
	public static function schema(): array {
		return array_fill_keys(
			array_merge( array_keys( self::WIDGETS ), array( self::WELCOME ) ),
			array(
				'type'    => 'boolean',
				'default' => false,
			)
		);
	}

	/**
	 * Register widget removal only in the site admin.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		if ( ! is_blog_admin() ) {
			return;
		}

		$values = $settings->all();

		add_action(
			'wp_dashboard_setup',
			static function () use ( $values ): void {
				foreach ( self::WIDGETS as $key => $widget ) {
					if ( $values[ $key ] ) {
						foreach ( array( 'normal', 'side', 'advanced', 'column3', 'column4' ) as $context ) {
							remove_meta_box( $widget, 'dashboard', $context );
						}
					}
				}

				if ( $values[ self::WELCOME ] ) {
					CoreHooks::remove( 'welcome_panel', 'wp_welcome_panel' );
				}
			},
			PHP_INT_MAX
		);
	}
}
