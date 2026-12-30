<?php
/**
 * Site settings page.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Registers and renders the Quokka screens and handles their Settings API forms. */
final class AdminPage {

	public const SLUG  = 'quokka-setup';
	public const GROUP = 'quokka_setup_admin';

	/**
	 * Screen hook returned by WordPress.
	 *
	 * @var string|false
	 */
	private string|false $screen_hook = false;

	/**
	 * Whether the next setting value comes from the verified admin form.
	 *
	 * @var bool
	 */
	private bool $form_submission = false;

	/**
	 * Connect the page to the shared settings and modules.
	 *
	 * @param SettingsRepository $settings    Settings repository.
	 * @param ModuleRegistry     $modules     Module registry.
	 * @param string             $plugin_file Main plugin file.
	 * @param QuickSetupAdmin    $wizard      Quick Setup flow.
	 */
	public function __construct(
		private SettingsRepository $settings,
		private ModuleRegistry $modules,
		private string $plugin_file,
		private QuickSetupAdmin $wizard
	) {}

	/** Register the site settings page. */
	public function register(): void {
		$this->screen_hook = add_options_page(
			__( 'Quokka Setup', 'quokka-setup' ),
			__( 'Quokka Setup', 'quokka-setup' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/** Register the existing option with the Settings API. */
	public function register_settings(): void {
		register_setting(
			self::GROUP,
			SettingsRepository::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Load assets only on the Quokka screen.
	 *
	 * @param string $hook_suffix Current WordPress admin screen hook.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( $this->screen_hook !== $hook_suffix ) {
			return;
		}

		$url = plugin_dir_url( $this->plugin_file );
		wp_enqueue_style( 'quokka-setup-admin', $url . 'assets/admin.css', array(), VERSION );
		wp_enqueue_script( 'quokka-setup-admin', $url . 'assets/admin.js', array(), VERSION, true );
	}

	/** Render the requested section. */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Quokka settings.', 'quokka-setup' ), '', array( 'response' => 403 ) );
		}

		$view     = new AdminSections( $this->modules, $this->settings );
		$sections = $view->sections();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$section = isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'quick-setup';
		$section = isset( $sections[ $section ] ) ? $section : 'quick-setup';
		$values  = $this->settings->all();
		$cards   = $view->cards();
		$active  = $view->active_features( $values );

		require plugin_dir_path( $this->plugin_file ) . 'templates/admin.php';
	}

	/** Require POST and a scalar form nonce before processing a write form. */
	public static function require_post(): void {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only the exact HTTP method token is accepted.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Submit the form using POST to continue.', 'quokka-setup' ), '', array( 'response' => 405 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller verifies the action-specific nonce.
		if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) ) {
			wp_die( esc_html__( 'The form could not be verified. Reload the page and try again.', 'quokka-setup' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Scope patch handling to the Settings API's verified form submission.
	 *
	 * @param string    $action Nonce action.
	 * @param int|false $result Nonce verification result.
	 */
	public function prepare_submission( string $action, int|false $result ): void {
		global $pagenow;

		if ( 'options.php' === $pagenow && self::GROUP . '-options' === $action && $result && current_user_can( 'manage_options' ) ) {
			self::require_post();
			$this->form_submission = true;
		}
	}

	/**
	 * Sanitize submissions and versioned records passed to the Settings API.
	 *
	 * @param mixed $input New option value.
	 * @return mixed
	 */
	public function sanitize_settings( mixed $input ): mixed {
		$previous = get_option( SettingsRepository::OPTION );

		if ( $this->form_submission ) {
			// WordPress can sanitize again when creating an option for the first time.
			$this->form_submission = false;
			return $this->merge_submission( $input, $previous );
		}

		return $this->settings->sanitize_record( $input, $previous );
	}

	/**
	 * Convert an options.php form submission to a versioned settings record.
	 *
	 * @param mixed $input    Submitted option value, unslashed by WordPress.
	 * @param mixed $previous Previous option value.
	 * @return mixed
	 */
	private function merge_submission( mixed $input, mixed $previous ): mixed {
		$view   = new AdminSections( $this->modules, $this->settings );
		$fields = is_array( $input ) && is_string( $input['section'] ?? null ) ? $view->fields( $input['section'] ) : array();
		$patch  = is_array( $input ) ? ( $input['values'] ?? null ) : null;

		if ( ! is_array( $patch ) || ! $patch || array_diff_key( $patch, $fields ) ) {
			add_settings_error( SettingsRepository::OPTION, 'quokka_setup_invalid_form', __( 'The submitted settings could not be verified. Reload this page and try again.', 'quokka-setup' ) );
			return $previous;
		}

		foreach ( $patch as $key => $value ) {
			$patch[ $key ] = is_string( $value ) ? self::parse_value( $value, $fields[ $key ]['type'] ) : null;
		}

		$saved_values = $this->settings->all();
		foreach ( array_keys( $patch ) as $key ) {
			$parent = $fields[ $key ]['parent'] ?? null;

			if ( null !== $parent && true !== ( array_key_exists( $parent, $patch ) ? $patch[ $parent ] : $saved_values[ $parent ] ) ) {
				unset( $patch[ $key ] );
			}
		}

		if ( ! $patch ) {
			return $previous;
		}

		// WordPress passes false when the option has yet to be created.
		$stored = false === $previous ? get_option( SettingsRepository::OPTION, null ) : $previous;
		$record = $this->settings->prepare_update( $stored, $patch );

		if ( is_wp_error( $record ) ) {
			add_settings_error( SettingsRepository::OPTION, $record->get_error_code(), $record->get_error_message() );
			return $previous;
		}

		return $record;
	}

	/**
	 * Parse a browser field value according to the repository schema.
	 *
	 * @param string $value Submitted form value.
	 * @param string $type  Registered setting type.
	 * @return mixed Null represents invalid input.
	 */
	private static function parse_value( string $value, string $type ): mixed {
		return match ( $type ) {
			'boolean' => '1' === $value ? true : ( '0' === $value ? false : null ),
			'integer' => filter_var( $value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE ),
			'number'  => is_numeric( $value ) ? (float) $value : null,
			'string'  => sanitize_text_field( $value ),
			default   => null,
		};
	}

	/**
	 * Return the URL of a Quokka section.
	 *
	 * @param string $section Section ID.
	 * @return string
	 */
	public static function url( string $section ): string {
		return add_query_arg(
			array(
				'page'    => self::SLUG,
				'section' => $section,
			),
			admin_url( 'options-general.php' )
		);
	}
}
