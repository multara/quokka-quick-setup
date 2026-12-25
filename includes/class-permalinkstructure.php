<?php
/**
 * Explicit selection of a standard WordPress permalink structure.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Lets an administrator preview and apply a standard permalink structure. */
final class PermalinkStructure implements ModuleInterface {

	public const ACTION = 'quokka_setup_apply_permalinks';

	/** Return the module ID. */
	public function id(): string {
		return 'permalink_structure';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'urls',
			'label'       => __( 'Permalink Structure', 'quokka-setup' ),
			'description' => __( 'Preview and apply one of the standard WordPress permalink structures.', 'quokka-setup' ),
			'warning'     => __( 'Changing the structure can break existing links and affect search indexing. Review the preview and confirm before applying.', 'quokka-setup' ),
			'panel'       => array( $this, 'render' ),
		);
	}

	/**
	 * Register the authenticated action when the tool is enabled.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION, array( $this, 'apply' ) );
		}
	}

	/**
	 * Return selectable structures using the site's existing WordPress prefixes.
	 *
	 * @return array
	 */
	public function structures(): array {
		global $wp_rewrite;

		$current = get_option( 'permalink_structure' );
		$prefix  = $wp_rewrite->using_index_permalinks() || ( '' === $current && ! got_url_rewrite() ) ? '/index.php' : '';

		if ( is_multisite() && is_main_site() && ! is_subdomain_install() && ( '' === $current || preg_match( '#^/(?:index\.php/)?blog/#', $current ) ) ) {
			$prefix .= '/blog';
		}

		return array(
			'plain'          => array( __( 'Plain', 'quokka-setup' ), '' ),
			'day-and-name'   => array( __( 'Day and name', 'quokka-setup' ), $prefix . '/%year%/%monthnum%/%day%/%postname%/' ),
			'month-and-name' => array( __( 'Month and name', 'quokka-setup' ), $prefix . '/%year%/%monthnum%/%postname%/' ),
			// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.TextDomainMismatch -- Match WordPress core's existing localized slug.
			'numeric'        => array( __( 'Numeric', 'quokka-setup' ), $prefix . '/' . translate_with_gettext_context( 'archives', 'sample permalink base', 'default' ) . '/%post_id%' ),
			'post-name'      => array( __( 'Post name', 'quokka-setup' ), $prefix . '/%postname%/' ),
		);
	}

	/** Render the confirmation form with sample URLs. */
	public function render(): void {
		$structures = $this->structures();
		$current    = get_option( 'permalink_structure' );
		$examples   = array(
			'%year%'     => '2026',
			'%monthnum%' => '12',
			'%day%'      => '20',
			'%postname%' => 'sample-post',
			'%post_id%'  => '123',
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice.
		$status = isset( $_GET['quokka_setup_permalinks'] ) && is_string( $_GET['quokka_setup_permalinks'] ) ? sanitize_key( wp_unslash( $_GET['quokka_setup_permalinks'] ) ) : '';

		require dirname( __DIR__ ) . '/templates/permalink-structure.php';
	}

	/** Save a confirmed, allow-listed structure through WordPress. */
	public function apply(): void {
		AdminPage::require_post();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change permalinks.', 'quokka-setup' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$selection = isset( $_POST['quokka_setup_structure'] ) && is_string( $_POST['quokka_setup_structure'] ) ? sanitize_key( wp_unslash( $_POST['quokka_setup_structure'] ) ) : '';
		$confirmed = isset( $_POST['quokka_setup_confirm'] ) && '1' === $_POST['quokka_setup_confirm'];
		$choices   = $this->structures();
		$status    = 'confirm';

		if ( $confirmed && isset( $choices[ $selection ] ) ) {
			$status = $this->apply_structure( $choices[ $selection ][1] ) ? 'saved' : 'error';
		}

		wp_safe_redirect( add_query_arg( 'quokka_setup_permalinks', $status, AdminPage::url( 'urls' ) ) . '#quokka-setup-permalink-form' );
		exit;
	}

	/**
	 * Persist a confirmed structure and refresh rules only after a successful change.
	 *
	 * @param string $structure Allow-listed WordPress permalink structure.
	 * @return bool
	 */
	private function apply_structure( string $structure ): bool {
		global $wp_rewrite;

		if ( get_option( 'permalink_structure' ) === $structure ) {
			return true;
		}

		$wp_rewrite->set_permalink_structure( $structure );

		if ( get_option( 'permalink_structure' ) !== $structure ) {
			return false;
		}

		flush_rewrite_rules();
		// Refresh the persisted rules with all endpoints and permastructs registered
		// under the new permalink structure on the next WordPress request.
		delete_option( 'rewrite_rules' );

		return true;
	}
}
