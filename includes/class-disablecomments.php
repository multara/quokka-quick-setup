<?php
/**
 * Disable Comments module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Close new comments on WordPress content. Existing discussions stay visible and can still be moderated. */
final class DisableComments implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'disable_comments';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Disable Comments', 'quokka-setup' ),
			'description' => __( 'Close new comments on WordPress content. Existing discussions stay visible and can still be moderated.', 'quokka-setup' ),
			'warning'     => __( 'Readers can see previous replies but cannot add to discussions. Pingbacks and trackbacks have a separate switch.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the enabled module.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		add_filter( 'comments_open', '__return_false', PHP_INT_MAX );
		add_filter( 'pre_comment_approved', array( $this, 'reject_new_comment' ), PHP_INT_MAX, 2 );
		add_filter( 'rest_pre_insert_comment', array( $this, 'reject_rest_comment' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Reject new ordinary comments submitted through WordPress moderation.
	 *
	 * @param mixed $approved Approval status.
	 * @param array $comment  New comment data.
	 * @return mixed
	 */
	public function reject_new_comment( mixed $approved, array $comment ): mixed {
		return in_array( $comment['comment_type'] ?? '', array( '', 'comment' ), true ) ? $this->closed_error() : $approved;
	}

	/**
	 * Reject creation through the native REST comments collection.
	 *
	 * @param mixed            $comment Prepared comment data.
	 * @param \WP_REST_Request $request REST request.
	 * @return mixed
	 */
	public function reject_rest_comment( mixed $comment, \WP_REST_Request $request ): mixed {
		if ( is_array( $comment ) && '/wp/v2/comments' === rtrim( $request->get_route(), '/' ) && in_array( $comment['comment_type'] ?? '', array( '', 'comment' ), true ) ) {
			return $this->closed_error();
		}

		return $comment;
	}

	/** Return the common error for a disabled discussion. */
	private function closed_error(): \WP_Error {
		return new \WP_Error( 'quokka_setup_comments_closed', __( 'Comments are closed on this site.', 'quokka-setup' ), array( 'status' => 403 ) );
	}
}
