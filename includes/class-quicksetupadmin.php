<?php
/**
 * Quick Setup admin flow.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Handles the review and confirmation forms with short-lived, user-scoped state. */
final class QuickSetupAdmin {

	public const REVIEW = 'quokka_setup_quick_review';
	public const APPLY  = 'quokka_setup_quick_apply';

	/**
	 * Connect the wizard to the setup service and preset registry.
	 *
	 * @param QuickSetup     $setup    Wizard service.
	 * @param PresetRegistry $registry Available presets.
	 */
	public function __construct( private QuickSetup $setup, private PresetRegistry $registry ) {}

	/** Register authenticated admin form handlers. */
	public function register(): void {
		add_action( 'admin_post_' . self::REVIEW, array( $this, 'review' ) );
		add_action( 'admin_post_' . self::APPLY, array( $this, 'apply' ) );
	}

	/** Render the selected step without writing settings. */
	public function render(): void {
		$presets = $this->registry->built_ins();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation to a user-scoped review.
		$id    = isset( $_GET['run'] ) && is_string( $_GET['run'] ) ? self::run_id( sanitize_key( wp_unslash( $_GET['run'] ) ) ) : '';
		$key   = self::state_key( $id );
		$state = $id ? get_transient( $key . '_result' ) : false;
		$state = $id && ! $state ? get_transient( $key ) : $state;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preset selection.
		$type   = $state['type'] ?? ( isset( $_GET['type'] ) && is_string( $_GET['type'] ) ? sanitize_key( wp_unslash( $_GET['type'] ) ) : '' );
		$preset = $presets[ $type ] ?? null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$editing  = isset( $_GET['edit'] ) && $state && ! isset( $state['results'] );
		$step     = $state && ! $editing ? 3 : ( $preset ? 2 : 1 );
		$groups   = $this->setup->groups();
		$fields   = $this->setup->fields();
		$error    = $id && ! $state ? __( 'This review is unavailable. Start a new review to continue.', 'quokka-setup' ) : '';
		$choices  = $editing ? $state['plan'] : array();
		$defaults = 2 === $step && ! $editing ? $this->setup->recommendations( $preset ) : array();

		require dirname( __DIR__ ) . '/templates/quick-setup.php';
	}

	/** Validate the selected values and save the review. */
	public function review(): void {
		self::authorize();
		check_admin_referer( self::REVIEW );
		$type = isset( $_POST['type'] ) && is_string( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';

		if ( ! isset( $this->registry->built_ins()[ $type ] ) ) {
			self::abort( __( 'Select a website type and try again.', 'quokka-setup' ) );
		}

		// QuickSetup::plan() validates the selected keys and sanitizes values by type.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$selected = wp_unslash( $_POST['selected'] ?? array() );
		$values   = wp_unslash( $_POST['values'] ?? array() );
		$toggles  = wp_unslash( $_POST['toggles'] ?? array() );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! is_array( $selected ) || ! is_array( $values ) || ! is_array( $toggles ) ) {
			self::abort( __( 'The submitted configuration is invalid.', 'quokka-setup' ) );
		}

		$plan = $this->setup->plan( $selected, $values, $toggles );
		if ( is_wp_error( $plan ) ) {
			self::abort( $plan->get_error_message() );
		}

		$id = wp_generate_uuid4();
		if ( ! set_transient(
			self::state_key( $id ),
			array(
				'type' => $type,
				'plan' => $plan,
			),
			HOUR_IN_SECONDS
		) ) {
			self::abort( __( 'The review could not be saved. Try again.', 'quokka-setup' ), 500 );
		}

		self::redirect( $id );
	}

	/** Verify and consume a confirmed review before applying it. */
	public function apply(): void {
		self::authorize();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The sanitized review ID scopes the nonce checked immediately below.
		$id = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? self::run_id( sanitize_key( wp_unslash( $_POST['run'] ) ) ) : '';
		check_admin_referer( self::APPLY . '_' . $id );

		$key   = self::state_key( $id );
		$state = $id ? get_transient( $key ) : false;

		if ( ! $state ) {
			self::redirect( $id );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The review-specific nonce was verified above.
		if ( ! isset( $_POST['confirm'] ) || '1' !== $_POST['confirm'] ) {
			self::abort( __( 'Confirm the listed settings before applying them.', 'quokka-setup' ) );
		}

		// Consume the reviewed plan before writing, so refresh cannot submit it again.
		if ( ! delete_transient( $key ) ) {
			self::redirect( $id );
		}

		$state['results'] = $this->setup->apply( $state['plan'] );
		if ( ! set_transient( $key . '_result', $state, HOUR_IN_SECONDS ) ) {
			$fields = $this->setup->fields();
			ob_start();
			require dirname( __DIR__ ) . '/templates/quick-setup-results.php';
			wp_die( wp_kses_post( ob_get_clean() ), '', array( 'response' => 200 ) );
		}

		self::redirect( $id );
	}

	/**
	 * Format one value for display.
	 *
	 * @param bool|string $value Current or proposed value.
	 */
	private static function display_value( bool|string $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? __( 'Enabled', 'quokka-setup' ) : __( 'Disabled', 'quokka-setup' );
		}

		return '' === $value ? __( '(empty)', 'quokka-setup' ) : $value;
	}

	/** Require POST and the site settings capability. */
	private static function authorize(): void {
		AdminPage::require_post();

		if ( ! current_user_can( 'manage_options' ) ) {
			self::abort( __( 'You do not have permission to change site settings.', 'quokka-setup' ), 403 );
		}
	}

	/**
	 * Validate a review ID.
	 *
	 * @param string $id Sanitized request value.
	 */
	private static function run_id( string $id ): string {
		return wp_is_uuid( $id, 4 ) ? $id : '';
	}

	/**
	 * Scope the review cache to the current user.
	 *
	 * @param string $id Review ID.
	 */
	private static function state_key( string $id ): string {
		return 'quokka_setup_run_' . get_current_user_id() . '_' . $id;
	}

	/**
	 * Display an escaped request error.
	 *
	 * @param string $message Error message.
	 * @param int    $status  HTTP status.
	 */
	private static function abort( string $message, int $status = 400 ): void {
		wp_die(
			esc_html( $message ),
			'',
			array(
				'response'  => absint( $status ),
				'back_link' => true,
			)
		);
	}

	/**
	 * Return to a review or result page.
	 *
	 * @param string $id Review ID.
	 */
	private static function redirect( string $id ): void {
		wp_safe_redirect( add_query_arg( 'run', $id, AdminPage::url( 'quick-setup' ) ), 303 );
		exit;
	}
}
