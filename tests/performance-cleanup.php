<?php
/**
 * Integration tests for Quokka Performance and Cleanup modules.
 *
 * @package QuokkaSetup
 */

use Quokka\Setup\CleanHtmlHead;
use Quokka\Setup\DashboardCleanup;
use Quokka\Setup\DisableComments;
use Quokka\Setup\DisableDashicons;
use Quokka\Setup\DisableEmojiScripts;
use Quokka\Setup\DisableGravatar;
use Quokka\Setup\DisableOEmbed;
use Quokka\Setup\DisablePingbacks;
use Quokka\Setup\DisableRss;
use Quokka\Setup\DisableXmlRpc;
use Quokka\Setup\LimitPostRevisions;
use Quokka\Setup\SettingsRepository;

if ( 'cli' !== PHP_SAPI || '1' !== getenv( 'QUOKKA_DISPOSABLE_SITE' ) || ! is_file( $argv[1] ?? '' ) ) {
	exit( "Run with QUOKKA_DISPOSABLE_SITE=1 and the path to a disposable site's wp-load.php.\n" );
}

// Capture the live repository before the WordPress Plugins API is loaded.
$GLOBALS['wp_filter']['quokka_setup_ready'][10][] = array( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed the native pre-bootstrap hook table.
	'function'      => static function ( SettingsRepository $repository ): void {
		$GLOBALS['quokka_test_repository'] = $repository;
	},
	'accepted_args' => 1,
);
$_SERVER['SERVER_NAME']                           = 'quokka.test';
require $argv[1];

if ( ! isset( $GLOBALS['quokka_test_repository'] ) || ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	throw new RuntimeException( 'Activate Quokka on a disposable local or development WordPress installation.' );
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Assert an integration result.
 *
 * @param bool   $condition Expected condition.
 * @param string $message   Scenario description.
 * @throws RuntimeException When a check fails.
 */
function quokka_setup_test_cleanup_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test failure.
	}

	printf( "PASS %s\n", $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain CLI output.
}

/**
 * List revision IDs even when creation of future revisions is disabled.
 *
 * @param int $post_id Fixture post ID.
 * @return int[]
 */
function quokka_setup_test_revision_ids( int $post_id ): array {
	return array_keys( wp_get_post_revisions( $post_id, array( 'check_enabled' => false ) ) );
}

/**
 * Exercise the modules against WordPress APIs without altering existing posts.
 *
 * @param SettingsRepository $settings The live repository.
 */
function quokka_setup_test_cleanup( SettingsRepository $settings ): void {
	$modules = array(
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
	);

	$values = $settings->all();
	foreach ( $modules as $module ) {
		quokka_setup_test_cleanup_check( false === ( $values[ 'module_' . $module->id() . '_enabled' ] ?? null ), 'disabled by default: ' . $module->id() );
	}

	$record    = get_option( SettingsRepository::OPTION, null );
	$test_post = wp_insert_post(
		array(
			'post_title'     => 'Quokka cleanup integration fixture',
			'post_status'    => 'publish',
			'comment_status' => 'open',
			'ping_status'    => 'open',
			'post_content'   => 'Initial text 🐨',
		),
		true
	);
	quokka_setup_test_cleanup_check( is_int( $test_post ), 'post fixture created' );

	try {
		quokka_setup_test_cleanup_check( false !== has_action( 'wp_head', 'print_emoji_detection_script' ), 'core emoji detection is present before opting in' );
		$emoji = new DisableEmojiScripts();
		$emoji->register_hooks( $settings );
		$emoji->remove_admin_callbacks();
		quokka_setup_test_cleanup_check( false === has_action( 'wp_head', 'print_emoji_detection_script' ) && false === has_action( 'admin_print_scripts', 'print_emoji_detection_script' ), 'frontend and admin emoji detection removed' );
		quokka_setup_test_cleanup_check( false === has_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' ) && false === has_action( 'wp_print_styles', 'print_emoji_styles' ), 'current and legacy emoji style callbacks removed' );
		quokka_setup_test_cleanup_check( str_contains( get_post_field( 'post_content', $test_post ), '🐨' ) && '🐨' === apply_filters( 'the_content_feed', '🐨' ), 'Unicode emoji remain in stored content and feeds' );

		( new DisableGravatar() )->register_hooks( $settings );
		quokka_setup_test_cleanup_check( str_ends_with( get_avatar_url( 'fixture@example.test' ), '/wp-includes/images/blank.gif' ), 'Gravatar URL replaced with the local placeholder' );
		$local_avatar = static function ( array $args ): array {
			$args['url'] = home_url( '/local-avatar.png' );
			return $args;
		};
		add_filter( 'pre_get_avatar_data', $local_avatar, 20 );
		quokka_setup_test_cleanup_check( str_ends_with( get_avatar_url( 'fixture@example.test' ), '/local-avatar.png' ), 'explicit local avatar provider remains intact' );
		remove_filter( 'pre_get_avatar_data', $local_avatar, 20 );

		$embed = new DisableOEmbed();
		$embed->register_hooks( $settings );
		quokka_setup_test_cleanup_check( false === has_action( 'wp_head', 'wp_oembed_add_discovery_links' ) && false !== has_action( 'rest_api_init', 'wp_oembed_register_route' ), 'oEmbed discovery removed independently of the embed REST route' );
		wp_enqueue_script( 'wp-embed' );
		quokka_setup_test_cleanup_check( wp_script_is( 'wp-embed', 'enqueued' ) && false === has_action( 'wp_print_footer_scripts', array( $embed, 'dequeue' ) ), 'oEmbed host processing remains enabled without separate opt-in' );
		wp_dequeue_script( 'wp-embed' );
		quokka_setup_test_cleanup_check( true === $settings->save( array( 'oembed_disable_host_script' => true ) ), 'store the independent embed host option' );
		( new DisableOEmbed() )->register_hooks( $settings );
		$embed_host = new DisableOEmbed();
		wp_enqueue_script( 'wp-embed' );
		$embed_host->dequeue();
		quokka_setup_test_cleanup_check( ! wp_script_is( 'wp-embed', 'enqueued' ) && false === has_filter( 'embed_oembed_html', 'wp_maybe_enqueue_oembed_host_js' ), 'explicit opt-in removes the embed host script' );

		( new DisableDashicons() )->register_hooks( $settings );
		$dashicons = new DisableDashicons();
		wp_register_style( 'quokka-test-icons', false, array( 'dashicons' ), '1' );
		wp_register_style( 'quokka-test-theme', false, array( 'quokka-test-icons' ), '1' );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'quokka-test-theme' );
		$dashicons->dequeue();
		quokka_setup_test_cleanup_check( wp_style_is( 'dashicons', 'enqueued' ), 'Dashicons preserved for a transitive style dependency' );
		wp_dequeue_style( 'quokka-test-theme' );
		$dashicons->dequeue();
		quokka_setup_test_cleanup_check( ! wp_style_is( 'dashicons', 'enqueued' ) && wp_style_is( 'dashicons', 'registered' ), 'standalone guest Dashicons dequeued without deregistration' );
		$administrators = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		wp_set_current_user( (int) reset( $administrators ) );
		wp_enqueue_style( 'dashicons' );
		$dashicons->dequeue();
		quokka_setup_test_cleanup_check( wp_style_is( 'dashicons', 'enqueued' ), 'Dashicons preserved for an authenticated visitor' );
		wp_set_current_user( 0 );
		wp_dequeue_style( 'dashicons' );

		quokka_setup_test_cleanup_check( is_wp_error( $settings->save( array( 'post_revision_limit' => -1 ) ) ), 'negative revision limit rejected' );
		wp_update_post(
			array(
				'ID'           => $test_post,
				'post_content' => 'Historical edit one',
			)
		);
		wp_update_post(
			array(
				'ID'           => $test_post,
				'post_content' => 'Historical edit two',
			)
		);
		$historical = quokka_setup_test_revision_ids( $test_post );
		quokka_setup_test_cleanup_check( count( $historical ) >= 2, 'existing revision history fixture' );
		quokka_setup_test_cleanup_check(
			true === $settings->save(
				array(
					'module_limit_post_revisions_enabled' => true,
					'post_revision_limit'                 => 1,
				)
			) && quokka_setup_test_revision_ids( $test_post ) === $historical,
			'enabling retention does not delete earlier revisions'
		);
		( new LimitPostRevisions() )->register_hooks( $settings );
		wp_update_post(
			array(
				'ID'           => $test_post,
				'post_content' => 'First future edit',
			)
		);
		wp_update_post(
			array(
				'ID'           => $test_post,
				'post_content' => 'Second future edit',
			)
		);
		wp_update_post(
			array(
				'ID'           => $test_post,
				'post_content' => 'Third future edit',
			)
		);
		$after = quokka_setup_test_revision_ids( $test_post );
		quokka_setup_test_cleanup_check( ! array_diff( $historical, $after ) && 1 === count( array_diff( $after, $historical ) ), 'later saves preserve historical revisions and keep only one new revision' );
		quokka_setup_test_cleanup_check( true === $settings->save( array( 'post_revision_limit' => 0 ) ), 'zero revision limit accepted' );
		( new LimitPostRevisions() )->register_hooks( $settings );
		wp_update_post(
			array(
				'ID'           => $test_post,
				'post_content' => 'No regular revision for this edit',
			)
		);
		quokka_setup_test_cleanup_check( quokka_setup_test_revision_ids( $test_post ) === $after, 'zero stops regular revisions while retaining all stored history' );

		quokka_setup_test_cleanup_check( true === $settings->save( array( 'head_remove_generator' => true ) ), 'store one HTML head switch' );
		( new CleanHtmlHead() )->register_hooks( $settings );
		ob_start();
		do_action( 'wp_head' );
		ob_end_clean();
		quokka_setup_test_cleanup_check( false === has_action( 'wp_head', 'wp_generator' ) && false !== has_action( 'wp_head', 'rsd_link' ) && false !== has_action( 'wp_head', 'rest_output_link_wp_head' ), 'head cleanup removes only the selected element' );

		set_current_screen( 'dashboard' );
		add_meta_box( 'dashboard_activity', 'Fixture activity', '__return_empty_string', 'dashboard', 'normal' );
		add_meta_box( 'dashboard_quick_press', 'Fixture draft', '__return_empty_string', 'dashboard', 'side' );
		quokka_setup_test_cleanup_check( true === $settings->save( array( 'dashboard_hide_activity' => true ) ), 'store one dashboard widget switch' );
		( new DashboardCleanup() )->register_hooks( $settings );
		do_action( 'wp_dashboard_setup' );
		$boxes = $GLOBALS['wp_meta_boxes']['dashboard'];
		quokka_setup_test_cleanup_check( false === $boxes['normal']['default']['dashboard_activity'] && is_array( $boxes['side']['default']['dashboard_quick_press'] ), 'dashboard removes only the selected widget' );

		$rss = new DisableRss();
		$rss->register_hooks( $settings );
		quokka_setup_test_cleanup_check( 0 === has_action( 'template_redirect', array( $rss, 'reject_feed_request' ) ) && false === has_action( 'wp_head', 'feed_links' ), 'RSS removes automatic feed links' );

		$existing_comment = wp_insert_comment(
			array(
				'comment_post_ID'  => $test_post,
				'comment_content'  => 'Existing conversation',
				'comment_approved' => 1,
			)
		);
		( new DisableComments() )->register_hooks( $settings );
		quokka_setup_test_cleanup_check( ! comments_open( $test_post ) && get_comment( $existing_comment ) instanceof WP_Comment && pings_open( $test_post ), 'comments close without deleting existing discussions or closing pingbacks' );
		$rest_comment = new WP_REST_Request( 'POST', '/wp/v2/comments' );
		quokka_setup_test_cleanup_check( is_wp_error( apply_filters( 'rest_pre_insert_comment', array(), $rest_comment ) ), 'new REST comment creation rejected' );
		$editor_note = array( 'comment_type' => 'note' );
		quokka_setup_test_cleanup_check( apply_filters( 'rest_pre_insert_comment', $editor_note, $rest_comment ) === $editor_note, 'editor notes remain available through their native permission checks' );

		( new DisablePingbacks() )->register_hooks( $settings );
		$methods = array(
			'pingback.ping'                    => 'one',
			'pingback.extensions.getPingbacks' => 'two',
			'wp.getPosts'                      => 'three',
		);
		quokka_setup_test_cleanup_check( ! pings_open( $test_post ) && array( 'wp.getPosts' => 'three' ) === apply_filters( 'xmlrpc_methods', $methods ), 'both pingback XML-RPC methods removed while other methods remain' );
		quokka_setup_test_cleanup_check( false === has_action( 'do_all_pings', 'do_all_trackbacks' ) && false === has_action( 'do_all_pings', 'do_all_pingbacks' ) && false !== has_action( 'do_all_pings', 'do_all_enclosures' ), 'ping delivery disabled while enclosures still run' );

		( new DisableXmlRpc() )->register_hooks( $settings );
		quokka_setup_test_cleanup_check( false === apply_filters( 'xmlrpc_enabled', true ) && array() === apply_filters( 'xmlrpc_methods', $methods ), 'XML-RPC native authentication and method registry disabled' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/types' ) );
		quokka_setup_test_cleanup_check( 200 === $response->get_status(), 'ordinary WordPress REST routing remains available' );
	} finally {
		wp_delete_post( $test_post, true );
		if ( null === $record ) {
			delete_option( SettingsRepository::OPTION );
		} else {
			update_option( SettingsRepository::OPTION, $record );
		}
	}
}

quokka_setup_test_cleanup( $GLOBALS['quokka_test_repository'] );
