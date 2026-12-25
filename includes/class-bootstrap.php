<?php
/**
 * Plugin bootstrap and extension hooks.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Wires the plugin into WordPress after all active plugins are loaded. */
final class Bootstrap {

	/**
	 * Build the runtime services and register their hooks.
	 *
	 * @param string $plugin_file Main plugin file path.
	 */
	public static function boot( string $plugin_file ): void {
		$modules = new ModuleRegistry();

		$built_in = array(
			new SlugTransliteration(),
			new MediaFilenameTransliteration(),
			new RemoveCategoryBase(),
			new PermalinkStructure(),
			new DisableEmojiScripts(),
			new DisableGravatar(),
			new DisableOEmbed(),
			new LimitPostRevisions(),
			new DisableDashicons(),
			new CleanHtmlHead(),
			new DashboardCleanup(),
			new DisableRss(),
			new DisableComments(),
			new DisablePingbacks(),
			new DisableXmlRpc(),
			new DuplicateContent(),
			new ImageUploadLimit(),
			new DemoContentCleanup(),
			new GeneralSettings(),
		);

		foreach ( $built_in as $module ) {
			$modules->register( $module, array( $module, 'admin' ) );
		}

		add_filter( 'quokka_setup_prepare_settings_record', array( LimitPostRevisions::class, 'protect_history' ), 10, 2 );

		add_action( 'update_option_' . SettingsRepository::OPTION, array( RemoveCategoryBase::class, 'settings_changed' ), 10, 2 );
		add_action(
			'add_option_' . SettingsRepository::OPTION,
			static function ( string $option, mixed $value ): void {
				RemoveCategoryBase::settings_changed( null, $value );
			},
			10,
			2
		);

		/**
		 * Register additional modules before the module registry is locked.
		 *
		 * @since 0.1.0
		 *
		 * @param ModuleRegistry $modules The module registry.
		 */
		do_action( 'quokka_setup_register_modules', $modules );

		/**
		 * Extend the definitions used to validate stored settings.
		 *
		 * @since 0.1.0
		 *
		 * @param array $schema Add-on settings keyed by setting ID.
		 */
		$extensions = apply_filters( 'quokka_setup_settings_schema', array() );
		$schema     = array_replace(
			(array) $extensions,
			LimitPostRevisions::schema(),
			CleanHtmlHead::schema(),
			DashboardCleanup::schema(),
			DisableOEmbed::schema(),
			ImageUploadLimit::schema(),
			$modules->enablement_schema()
		);
		$settings   = new SettingsRepository( $schema );
		$presets    = new PresetRegistry( $settings );

		if ( is_admin() ) {
			$wizard = new QuickSetupAdmin( new QuickSetup( $settings, $modules ), $presets );
			$wizard->register();
			$page = new AdminPage( $settings, $modules, $plugin_file, $wizard );

			add_action( 'admin_init', array( $settings, 'maybe_upgrade' ) );
			add_action( 'admin_menu', array( $page, 'register' ) );
			add_action( 'admin_init', array( $page, 'register_settings' ) );
			add_action( 'admin_enqueue_scripts', array( $page, 'enqueue' ) );
			add_action( 'check_admin_referer', array( $page, 'prepare_submission' ), 10, 2 );
		}

		$modules->register_enabled_hooks( $settings );

		/**
		 * Expose the initialized Lite services to add-ons.
		 *
		 * @since 0.1.0
		 *
		 * @param SettingsRepository $settings Validated settings store.
		 * @param PresetRegistry      $presets  Presets available to this request.
		 */
		do_action( 'quokka_setup_ready', $settings, $presets );
	}
}
