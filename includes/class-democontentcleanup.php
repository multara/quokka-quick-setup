<?php
/**
 * Demo Content Cleanup module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Identifies unchanged stock WordPress examples and trashes explicit selections. */
final class DemoContentCleanup implements ModuleInterface {

	public const ACTION = 'quokka_setup_trash_demo';

	private const FIRST_POST    = 'Welcome to WordPress. This is your first post. Edit or delete it, then start writing!';
	private const FIRST_COMMENT = "Hi, this is a comment.\nTo get started with moderating, editing, and deleting comments, please visit the Comments screen in the dashboard.\nCommenter avatars come from <a href=\"%s\">Gravatar</a>.";

	/** Return the module ID. */
	public function id(): string {
		return 'demo_content_cleanup';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'cleanup',
			'label'       => __( 'Demo Content Cleanup', 'quokka-setup' ),
			'description' => __( 'Review likely WordPress sample content. Select the items you want to move to the Trash.', 'quokka-setup' ),
			'panel'       => array( $this, 'render' ),
		);
	}

	/**
	 * Register the authenticated cleanup action.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		if ( is_admin() ) {
			add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		}
	}

	/** Show the preview and result of the latest request. */
	public function render(): void {
		$candidates = $this->candidates();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
		$status = isset( $_GET['quokka_setup_demo'] ) && is_string( $_GET['quokka_setup_demo'] ) ? sanitize_key( wp_unslash( $_GET['quokka_setup_demo'] ) ) : '';

		require dirname( __DIR__ ) . '/templates/demo-content-cleanup.php';
	}

	/**
	 * Find readable, unchanged installation examples using exact stock fingerprints.
	 *
	 * @return array<string, \WP_Post|\WP_Comment>
	 */
	public function candidates(): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array();
		}

		$candidates = array();
		foreach ( array( false, true ) as $localized ) {
			$stock = $this->stock( $localized );

			foreach ( $stock as $type => $data ) {
				$post = get_page_by_path( $data['slug'], OBJECT, array( $type ) );
				if ( ! $post || ! $this->matches_post( $post, $data ) ) {
					continue;
				}

				$comments      = $this->comments( $post->ID );
				$has_protected = false;

				foreach ( $comments as $comment ) {
					if ( 'post' !== $type || ! $this->matches_comment( $comment, $localized ) ) {
						$has_protected = true;
					} elseif ( '1' === $comment->comment_approved && current_user_can( 'edit_comment', $comment->comment_ID )
						&& ! get_comments(
							array(
								'parent' => $comment->comment_ID,
								'status' => 'any',
								'type'   => 'all',
								'count'  => true,
							)
						) ) {
						$candidates[ 'comment-' . $comment->comment_ID ] = $comment;
					} elseif ( 'trash' !== $comment->comment_approved ) {
						$has_protected = true;
					}
				}

				if ( ! $has_protected && $this->can_trash_post( $post ) ) {
					$candidates[ 'post-' . $post->ID ] = $post;
				}
			}
		}

		return $candidates;
	}

	/** Verify, recheck the selected candidates and report the result. */
	public function handle(): void {
		AdminPage::require_post();

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to clean up demo content.', 'quokka-setup' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every scalar selection is validated against the typed ID pattern and a fresh candidate lookup.
		$selection = isset( $_POST['quokka_setup_demo_items'] ) && is_array( $_POST['quokka_setup_demo_items'] ) ? wp_unslash( $_POST['quokka_setup_demo_items'] ) : array();
		$confirmed = isset( $_POST['quokka_setup_demo_confirm'] ) && '1' === $_POST['quokka_setup_demo_confirm'];
		$result    = $this->trash_selected( $selection, $confirmed );
		$status    = is_wp_error( $result ) ? $result->get_error_code() : ( $result['skipped'] ? 'partial' : 'done' );

		wp_safe_redirect( add_query_arg( 'quokka_setup_demo', $status, AdminPage::url( 'cleanup' ) ) . '#quokka-setup-demo' );
		exit;
	}

	/**
	 * Trash only confirmed, currently eligible selections.
	 *
	 * @param array $selection Form selection IDs.
	 * @param bool  $confirmed Explicit confirmation.
	 * @return array|\WP_Error
	 */
	public function trash_selected( array $selection, bool $confirmed ): array|\WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'forbidden', __( 'You do not have permission to clean up demo content.', 'quokka-setup' ) );
		}

		if ( ! $confirmed || ! $selection ) {
			return new \WP_Error( 'confirm', __( 'Select the items to trash and confirm your choice.', 'quokka-setup' ) );
		}

		if ( ! EMPTY_TRASH_DAYS ) {
			return new \WP_Error( 'trash_disabled', __( 'The WordPress Trash is disabled.', 'quokka-setup' ) );
		}

		foreach ( $selection as $key ) {
			if ( ! is_string( $key ) || ! preg_match( '/^(post|comment)-[1-9][0-9]*$/D', $key ) ) {
				return new \WP_Error( 'invalid', __( 'The item selection is invalid.', 'quokka-setup' ) );
			}
		}

		$selection  = array_unique( $selection );
		$candidates = $this->candidates();
		$trashed    = 0;

		// A selected demo comment must be trashed before its post.
		sort( $selection, SORT_STRING );
		foreach ( $selection as $key ) {
			$item = $candidates[ $key ] ?? null;
			if ( $item instanceof \WP_Comment && current_user_can( 'edit_comment', $item->comment_ID ) && wp_trash_comment( $item->comment_ID ) ) {
				++$trashed;
			} elseif ( $item instanceof \WP_Post && $this->can_trash_post( $item ) ) {
				$comments = $this->comments( $item->ID );
				foreach ( $comments as $comment ) {
					if ( 'trash' !== $comment->comment_approved || ( ! $this->matches_comment( $comment, false ) && ! $this->matches_comment( $comment, true ) ) ) {
						continue 2;
					}
				}
				if ( wp_trash_post( $item->ID ) instanceof \WP_Post && 'trash' === get_post_status( $item->ID ) ) {
					++$trashed;
				}
			}
		}

		return array(
			'trashed' => $trashed,
			'skipped' => count( $selection ) - $trashed,
		);
	}

	/**
	 * Build the installer fingerprints for English or the site locale.
	 *
	 * @param bool $localized Whether to use the site locale.
	 * @return array
	 */
	private function stock( bool $localized ): array {
		$switched  = $localized && switch_to_locale( $this->site_locale() );
		$translate = static fn( string $text ): string => $localized ? translate( $text ) : $text; // phpcs:ignore WordPress.WP.I18n -- Compare exact stock strings against the existing WordPress translations.
		$paragraph = static fn( string $text ): string => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
		$quote     = static fn( string $text ): string => "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">\n" . $paragraph( $text ) . "\n</blockquote>\n<!-- /wp:quote -->";

		$page = array(
			$paragraph( $translate( "This is an example page. It's different from a blog post because it will stay in one place and will show up in your site navigation (in most themes). Most people start with an About page that introduces them to potential site visitors. It might say something like this:" ) ),
			$quote( $translate( "Hi there! I'm a bike messenger by day, aspiring actor by night, and this is my website. I live in Los Angeles, have a great dog named Jack, and I like pi&#241;a coladas. (And gettin' caught in the rain.)" ) ),
			$paragraph( $translate( '...or something like this:' ) ),
			$quote( $translate( 'The XYZ Doohickey Company was founded in 1971, and has been providing quality doohickeys to the public ever since. Located in Gotham City, XYZ employs over 2,000 people and does all kinds of awesome things for the Gotham community.' ) ),
			$paragraph( sprintf( $translate( 'As a new WordPress user, you should go to <a href="%s">your dashboard</a> to delete this page and create new pages for your content. Have fun!' ), admin_url() ) ),
		);

		$stock = array(
			'post' => array(
				// phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.TextDomainMismatch -- Match WordPress core's existing localized slug.
				'slug'    => sanitize_title( $localized ? translate_with_gettext_context( 'hello-world', 'Default post slug', 'default' ) : 'hello-world' ),
				'title'   => $translate( 'Hello world!' ),
				'content' => $paragraph( $translate( self::FIRST_POST ) ),
			),
			'page' => array(
				'slug'    => $translate( 'sample-page' ),
				'title'   => $translate( 'Sample Page' ),
				'content' => implode( "\n\n", $page ),
			),
		);

		if ( $switched ) {
			restore_previous_locale();
		}
		return $stock;
	}

	/** Return the site locale independently of the administrator's account language. */
	private function site_locale(): string {
		$locale = get_option( 'WPLANG' );
		return $locale ? $locale : get_locale();
	}

	/**
	 * Compare a candidate's stock content and original installation URL.
	 *
	 * @param \WP_Post $post Candidate.
	 * @param array    $data Stock fingerprint.
	 * @return bool
	 */
	private function matches_post( \WP_Post $post, array $data ): bool {
		$guid_key = 'page' === $post->post_type ? 'page_id' : 'p';

		$content = trim( str_replace( "\r\n", "\n", $post->post_content ) );
		// WordPress 6.5 used an unwrapped paragraph inside the demo quote blocks.
		$content = str_replace(
			array( "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><p>", "</p></blockquote>\n<!-- /wp:quote -->" ),
			array( "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\">\n<!-- wp:paragraph -->\n<p>", "</p>\n<!-- /wp:paragraph -->\n</blockquote>\n<!-- /wp:quote -->" ),
			$content
		);

		return current_user_can( 'read_post', $post->ID ) && 'publish' === $post->post_status && $data['title'] === $post->post_title
			&& 0 === (int) $post->post_parent && '' === $post->post_excerpt && '' === $post->post_password
			&& $post->post_modified_gmt === $post->post_date_gmt
			&& ( $guid_key . '=' . $post->ID ) === wp_parse_url( $post->guid, PHP_URL_QUERY )
			&& $content === $data['content'];
	}

	/**
	 * Check whether this post is safe and authorized to trash.
	 *
	 * @param \WP_Post $post Post or page.
	 * @return bool
	 */
	private function can_trash_post( \WP_Post $post ): bool {
		if ( ! current_user_can( 'delete_post', $post->ID ) || is_sticky( $post->ID ) || has_post_thumbnail( $post )
			|| in_array( $post->ID, array_map( 'intval', array( get_option( 'page_on_front' ), get_option( 'page_for_posts' ), get_option( 'wp_page_for_privacy_policy' ) ) ), true ) ) {
			return false;
		}

		$allowed_meta = array( '_edit_lock', '_edit_last', '_wp_trash_meta_comments_status' );
		if ( 'page' === $post->post_type && array( 'default' ) === get_post_meta( $post->ID, '_wp_page_template', false ) ) {
			$allowed_meta[] = '_wp_page_template';
		}

		if ( array_diff( array_keys( get_post_meta( $post->ID ) ), $allowed_meta ) ) {
			return false;
		}

		return 'page' !== $post->post_type || ! get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array_keys( get_post_stati() ),
				'post_parent'    => $post->ID,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
	}

	/**
	 * Read comment candidates, including nonpublic comments that can protect the post.
	 *
	 * @param int $post_id Parent post ID.
	 * @return \WP_Comment[]
	 */
	private function comments( int $post_id ): array {
		return get_comments(
			array(
				'post_id'      => $post_id,
				'status'       => 'any',
				'type'         => 'all',
				'hierarchical' => false,
			)
		);
	}

	/**
	 * Match the stock comment without trusting its ID or display name alone.
	 *
	 * @param \WP_Comment $comment   Candidate comment.
	 * @param bool        $localized Whether to use the site locale.
	 * @return bool
	 */
	private function matches_comment( \WP_Comment $comment, bool $localized ): bool {
		$switched  = $localized && switch_to_locale( $this->site_locale() );
		$translate = static fn( string $text ): string => $localized ? translate( $text ) : $text; // phpcs:ignore WordPress.WP.I18n -- Compare exact stock strings against the existing WordPress translations.

		$matches = in_array( $comment->comment_type, array( '', 'comment' ), true )
			&& 0 === (int) $comment->user_id && 0 === (int) $comment->comment_parent
			&& '' === $comment->comment_author_IP && '' === $comment->comment_agent
			&& get_post_field( 'post_date_gmt', $comment->comment_post_ID ) === $comment->comment_date_gmt
			&& 'wapuu@wordpress.example' === $comment->comment_author_email
			&& $translate( 'A WordPress Commenter' ) === $comment->comment_author
			&& $translate( 'https://wordpress.org/' ) === $comment->comment_author_url
			&& in_array(
				trim( str_replace( "\r\n", "\n", $comment->comment_content ) ),
				array(
					sprintf( $translate( self::FIRST_COMMENT ), esc_url( $translate( 'https://gravatar.com/' ) ) ),
					sprintf( $translate( self::FIRST_COMMENT ), esc_url( $translate( 'https://en.gravatar.com/' ) ) ),
				),
				true
			);

		if ( $switched ) {
			restore_previous_locale();
		}
		return $matches;
	}
}
