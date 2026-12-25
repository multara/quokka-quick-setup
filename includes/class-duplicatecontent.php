<?php
/**
 * Duplicate Content module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Creates an editable draft from a post or page. */
final class DuplicateContent implements ModuleInterface {

	public const ACTION = 'quokka_setup_duplicate_content';

	/** Return the module ID. */
	public function id(): string {
		return 'duplicate_content';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'utilities',
			'label'       => __( 'Duplicate Content', 'quokka-setup' ),
			'description' => __( 'Use Duplicate as draft in the Posts or Pages list to copy content, permitted fields, taxonomy terms and the featured image.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the admin row action and POST handler.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		if ( is_admin() ) {
			add_filter( 'post_row_actions', array( $this, 'row_action' ), 10, 2 );
			add_filter( 'page_row_actions', array( $this, 'row_action' ), 10, 2 );
			add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
			add_action( 'admin_notices', array( $this, 'notice' ) );
		}
	}

	/**
	 * Add a POST button without nesting forms in the post list.
	 *
	 * @param array    $actions Existing row actions.
	 * @param \WP_Post $post    Source post.
	 * @return array
	 */
	public function row_action( array $actions, \WP_Post $post ): array {
		if ( ! $this->allowed( $post ) ) {
			return $actions;
		}

		$form_id = 'quokka-setup-duplicate-' . $post->ID;

		add_action(
			'admin_footer',
			static function () use ( $form_id, $post ): void {
				?>
				<form id="<?php echo esc_attr( $form_id ); ?>" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<input type="hidden" name="quokka_setup_source" value="<?php echo esc_attr( (string) $post->ID ); ?>">
					<?php wp_nonce_field( self::ACTION . '_' . $post->ID, '_wpnonce', false ); ?>
				</form>
				<?php
			}
		);

		$actions[ self::ACTION ] = sprintf(
			'<button type="submit" form="%s" class="button-link">%s</button>',
			esc_attr( $form_id ),
			esc_html__( 'Duplicate as draft', 'quokka-setup' )
		);

		return $actions;
	}

	/** Verify and process the admin POST. */
	public function handle(): void {
		AdminPage::require_post();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The source ID scopes the nonce verified immediately below.
		$source_id = isset( $_POST['quokka_setup_source'] ) && is_string( $_POST['quokka_setup_source'] ) ? filter_var( wp_unslash( $_POST['quokka_setup_source'] ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) : false;

		if ( false === $source_id ) {
			wp_die( esc_html__( 'Choose a valid post or page to duplicate.', 'quokka-setup' ), '', array( 'response' => 400 ) );
		}

		check_admin_referer( self::ACTION . '_' . $source_id );
		$draft = $this->duplicate( $source_id );

		if ( is_wp_error( $draft ) && 'quokka_setup_duplicate_forbidden' === $draft->get_error_code() ) {
			wp_die( esc_html( $draft->get_error_message() ), '', array( 'response' => 403 ) );
		}

		$source = get_post( $source_id );
		$url    = admin_url( $source && 'page' === $source->post_type ? 'edit.php?post_type=page' : 'edit.php' );

		if ( ! is_wp_error( $draft ) ) {
			$edit_url = get_edit_post_link( $draft, 'raw' );
			$url      = $edit_url ? $edit_url : $url;
		}

		wp_safe_redirect( add_query_arg( 'quokka_setup_duplicate', is_wp_error( $draft ) ? 'error' : 'done', $url ) );
		exit;
	}

	/** Show the result of the operation on the list or edit screen. */
	public function notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
		$status = isset( $_GET['quokka_setup_duplicate'] ) && is_string( $_GET['quokka_setup_duplicate'] ) ? sanitize_key( wp_unslash( $_GET['quokka_setup_duplicate'] ) ) : '';

		if ( 'done' === $status ) {
			wp_admin_notice( __( 'Draft copy created.', 'quokka-setup' ), array( 'type' => 'success' ) );
		} elseif ( 'error' === $status ) {
			wp_admin_notice( __( 'The draft copy could not be completed. Check the draft list before trying again.', 'quokka-setup' ), array( 'type' => 'error' ) );
		}
	}

	/**
	 * Validate access and duplicate one post or page.
	 *
	 * @param int $source_id Source object ID.
	 * @return int|\WP_Error
	 */
	public function duplicate( int $source_id ): int|\WP_Error {
		$source = $source_id > 0 ? get_post( $source_id ) : null;

		if ( ! $source || ! $this->allowed( $source ) ) {
			return new \WP_Error( 'quokka_setup_duplicate_forbidden', __( 'You do not have permission to duplicate this post or page.', 'quokka-setup' ) );
		}

		$draft = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $source->post_type,
					'post_status'    => 'draft',
					'post_author'    => get_current_user_id(),
					'post_title'     => sprintf(
						/* translators: %s: Original post or page title. */
						__( '%s (copy)', 'quokka-setup' ),
						$source->post_title
					),
					'post_content'   => $source->post_content,
					'post_excerpt'   => $source->post_excerpt,
					'post_password'  => $source->post_password,
					'comment_status' => $source->comment_status,
					'ping_status'    => $source->ping_status,
					'post_parent'    => $source->post_parent && current_user_can( 'read_post', $source->post_parent ) ? $source->post_parent : 0,
					'menu_order'     => $source->menu_order,
				)
			),
			true
		);

		if ( is_wp_error( $draft ) ) {
			return $draft;
		}

		if ( ! $this->copy_details( $source, $draft ) ) {
			// Roll back only the incomplete draft created by this operation.
			wp_delete_post( $draft, true );
			return new \WP_Error( 'quokka_setup_duplicate_incomplete', __( 'Some details could not be copied to the new draft.', 'quokka-setup' ) );
		}

		return $draft;
	}

	/**
	 * Check both access to the original and permission to create its post type.
	 *
	 * @param \WP_Post $post Source object.
	 * @return bool
	 */
	private function allowed( \WP_Post $post ): bool {
		$type = get_post_type_object( $post->post_type );

		return $type && in_array( $post->post_type, array( 'post', 'page' ), true )
			&& ! in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true )
			&& current_user_can( 'read_post', $post->ID ) && current_user_can( 'edit_post', $post->ID )
			&& current_user_can( $type->cap->create_posts );
	}

	/**
	 * Copy allowed relationships and metadata.
	 *
	 * @param \WP_Post $source Source post or page.
	 * @param int      $draft  Newly created draft.
	 * @return bool
	 */
	private function copy_details( \WP_Post $source, int $draft ): bool {
		foreach ( get_object_taxonomies( $source->post_type, 'objects' ) as $taxonomy ) {
			if ( ! current_user_can( $taxonomy->cap->assign_terms ) ) {
				continue;
			}

			$terms = wp_get_object_terms( $source->ID, $taxonomy->name, array( 'fields' => 'ids' ) );

			if ( is_wp_error( $terms ) || is_wp_error( wp_set_object_terms( $draft, array_map( 'intval', $terms ), $taxonomy->name ) ) ) {
				return false;
			}
		}

		$keys = array();
		foreach ( array_replace( get_registered_meta_keys( 'post' ), get_registered_meta_keys( 'post', $source->post_type ) ) as $key => $definition ) {
			if ( ! empty( $definition['show_in_rest'] ) && ! is_protected_meta( $key, 'post' ) ) {
				$keys[] = $key;
			}
		}

		/**
		 * Adjust the allowlist of metadata keys copied to a draft.
		 *
		 * @param string[] $keys   Public registered keys exposed to REST by default.
		 * @param \WP_Post $source Original post.
		 */
		$keys = apply_filters( 'quokka_setup_duplicate_meta_keys', $keys, $source );

		foreach ( array_unique( array_filter( (array) $keys, 'is_string' ) ) as $key ) {
			if ( in_array( $key, array( '_thumbnail_id', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_old_date', '_wp_page_template' ), true )
				|| ! current_user_can( 'edit_post_meta', $source->ID, $key ) || ! current_user_can( 'add_post_meta', $draft, $key ) ) {
				continue;
			}

			foreach ( get_post_meta( $source->ID, $key, false ) as $value ) {
				if ( ! add_post_meta( $draft, $key, wp_slash( $value ) ) ) {
					return false;
				}
			}
		}

		$template = get_page_template_slug( $source );
		if ( $template && isset( wp_get_theme()->get_page_templates( $source, $source->post_type )[ $template ] )
			&& ! update_post_meta( $draft, '_wp_page_template', $template ) ) {
			return false;
		}

		$thumbnail = get_post_thumbnail_id( $source );
		return ! $thumbnail || ! wp_attachment_is_image( $thumbnail ) || ! current_user_can( 'read_post', $thumbnail ) || (bool) set_post_thumbnail( $draft, $thumbnail );
	}
}
