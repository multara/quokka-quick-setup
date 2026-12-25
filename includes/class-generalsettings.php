<?php
/**
 * General Settings module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Edits a scoped set of standard WordPress site options. */
final class GeneralSettings implements ModuleInterface {

	public const ACTION = 'quokka_setup_save_general';

	private const FIELDS = array( 'blogname', 'blogdescription', 'timezone_string', 'date_format', 'time_format', 'WPLANG' );

	/** Return the module ID. */
	public function id(): string {
		return 'general_settings';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'general-settings',
			'label'       => __( 'General Settings', 'quokka-setup' ),
			'description' => __( 'Edit the site identity, timezone, date and time formats, and installed site language.', 'quokka-setup' ),
			'panel'       => array( $this, 'render' ),
		);
	}

	/**
	 * Register the authenticated save action.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		}
	}

	/** Show the native options and installed languages. */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$timezone  = get_option( 'timezone_string' );
		$timezone  = $timezone ? $timezone : 'UTC' . sprintf( '%+g', (float) get_option( 'gmt_offset' ) );
		$languages = get_available_languages();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
		$status = isset( $_GET['quokka_setup_general'] ) && is_string( $_GET['quokka_setup_general'] ) ? sanitize_key( wp_unslash( $_GET['quokka_setup_general'] ) ) : '';

		require dirname( __DIR__ ) . '/templates/general-settings.php';
	}

	/** Verify the admin request, save and report the result. */
	public function handle(): void {
		AdminPage::require_post();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change site settings.', 'quokka-setup' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );
		$input = array();

		foreach ( self::FIELDS as $key ) {
			$field         = 'quokka_setup_' . $key;
			$input[ $key ] = isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : null;
		}

		$result = $this->save( $input );
		$status = is_wp_error( $result ) ? $result->get_error_code() : 'saved';

		wp_safe_redirect( add_query_arg( 'quokka_setup_general', $status, AdminPage::url( 'general-settings' ) ) . '#quokka-setup-general' );
		exit;
	}

	/**
	 * Validate all inputs before updating the standard WordPress options.
	 *
	 * @param array $input Submitted site settings.
	 * @return true|\WP_Error
	 */
	public function save( array $input ): bool|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to change site settings.', 'quokka-setup' ) );
		}

		$options = array();
		foreach ( self::FIELDS as $field ) {
			if ( ! is_string( $input[ $field ] ?? null ) ) {
				return new \WP_Error( 'invalid', __( 'Fill in the site settings using the available choices.', 'quokka-setup' ) );
			}
			$options[ $field ] = sanitize_text_field( $input[ $field ] );
		}

		$timezone = $options['timezone_string'];
		$offset   = null;

		if ( preg_match( '/^UTC([+-]\d{1,2}(?:\.(?:25|5|75))?)$/D', $timezone, $matches ) ) {
			$offset = (float) $matches[1];
			if ( $offset < -12 || $offset > 14 ) {
				return new \WP_Error( 'invalid', __( 'Select a valid timezone.', 'quokka-setup' ) );
			}
		} elseif ( ! in_array( $timezone, timezone_identifiers_list( \DateTimeZone::ALL_WITH_BC ), true ) ) {
			return new \WP_Error( 'invalid', __( 'Select a valid timezone.', 'quokka-setup' ) );
		}

		if ( '' === $options['date_format'] || '' === $options['time_format'] || strlen( $options['date_format'] ) > 100 || strlen( $options['time_format'] ) > 100 ) {
			return new \WP_Error( 'invalid', __( 'Enter valid date and time formats.', 'quokka-setup' ) );
		}

		if ( ! in_array( $options['WPLANG'], array_merge( array( '', 'en_US' ), get_available_languages() ), true ) ) {
			return new \WP_Error( 'invalid', __( 'Select a language installed on this site.', 'quokka-setup' ) );
		}

		$options['WPLANG'] = 'en_US' === $options['WPLANG'] ? '' : $options['WPLANG'];
		if ( null !== $offset ) {
			$options['timezone_string'] = '';
			$options['gmt_offset']      = $offset;
		}

		foreach ( $options as $field => $value ) {
			$value = sanitize_option( $field, $value );
			if ( (string) get_option( $field, '' ) !== (string) $value && ! update_option( $field, $value ) && (string) get_option( $field, '' ) !== (string) $value ) {
				return new \WP_Error( 'error', __( 'Some settings could not be saved. Review the current values before trying again.', 'quokka-setup' ) );
			}
		}

		return true;
	}
}
