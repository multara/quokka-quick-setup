<?php
/**
 * Integration tests for Quokka setup and daily tools on a fresh disposable site.
 *
 * @package QuokkaSetup
 */

use Quokka\Setup\DemoContentCleanup;
use Quokka\Setup\DuplicateContent;
use Quokka\Setup\GeneralSettings;
use Quokka\Setup\ImageUploadLimit;
use Quokka\Setup\SettingsRepository;

if ( 'cli' !== PHP_SAPI || '1' !== getenv( 'QUOKKA_DISPOSABLE_SITE' ) || ! is_file( $argv[1] ?? '' ) ) {
	exit( "Run with QUOKKA_DISPOSABLE_SITE=1 and the path to a fresh disposable site's wp-load.php.\n" );
}

$GLOBALS['wp_filter']['quokka_setup_ready'][10][] = array( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed the native pre-bootstrap hook table.
	'function'      => static function ( SettingsRepository $repository ): void {
		$GLOBALS['quokka_test_tools_repository'] = $repository;
	},
	'accepted_args' => 1,
);
$_SERVER['SERVER_NAME']                           = 'quokka.test';
require $argv[1];

if ( ! isset( $GLOBALS['quokka_test_tools_repository'] ) || ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	throw new RuntimeException( 'Activate Quokka on a fresh, disposable local or development installation.' );
}

require_once ABSPATH . 'wp-admin/includes/admin.php';

/**
 * Check one integration scenario.
 *
 * @param bool   $condition Expected result.
 * @param string $message   Scenario.
 * @throws RuntimeException If the assertion fails.
 */
function quokka_setup_test_tools_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain CLI failure.
	}

	printf( "PASS %s\n", $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain CLI output.
}

/**
 * Generate a disposable raster fixture and pass it through native uploads.
 *
 * @param string $kind jpeg, png or gif.
 * @param bool   $apng Whether to add an animation marker to the PNG.
 * @return int|WP_Error
 */
function quokka_setup_test_tools_upload( string $kind, bool $apng = false ): int|WP_Error {
	$test_file = wp_tempnam( 'quokka-tool-picture.' . $kind );
	$image     = imagecreatetruecolor( 320, 160 );

	if ( 'jpeg' === $kind ) {
		imagejpeg( $image, $test_file );
	} elseif ( 'gif' === $kind ) {
		imagegif( $image, $test_file );
	} else {
		imagepng( $image, $test_file );

		if ( $apng ) {
			$png   = file_get_contents( $test_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local binary fixture.
			$chunk = 'acTL' . pack( 'NN', 2, 0 );
			file_put_contents( $test_file, substr( $png, 0, 33 ) . pack( 'N', 8 ) . $chunk . pack( 'N', crc32( $chunk ) ) . substr( $png, 33 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Disposable binary fixture.
		}
	}

	try {
		return media_handle_sideload(
			array(
				'name'     => 'quokka-tool-picture.' . $kind,
				'tmp_name' => $test_file,
			),
			0
		);
	} finally {
		if ( is_file( $test_file ) ) {
			wp_delete_file( $test_file );
		}
	}
}

/**
 * Verify the independent tools using the current site's repository.
 *
 * @param SettingsRepository $settings Shared settings.
 */
function quokka_setup_test_tools( SettingsRepository $settings ): void {
	$tools       = array( new DuplicateContent(), new ImageUploadLimit(), new DemoContentCleanup(), new GeneralSettings() );
	$values      = $settings->all();
	$backup      = get_option( SettingsRepository::OPTION, null );
	$admin_ids   = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	$admin_id    = (int) reset( $admin_ids );
	$copies      = array();
	$attachments = array();
	$test_posts  = array();
	$test_user   = 0;
	$options     = array();

	foreach ( $tools as $tool ) {
		quokka_setup_test_tools_check( false === ( $values[ 'module_' . $tool->id() . '_enabled' ] ?? null ), 'disabled by default: ' . $tool->id() );
	}
	foreach ( array( 'blogname', 'blogdescription', 'timezone_string', 'gmt_offset', 'date_format', 'time_format', 'WPLANG' ) as $key ) {
		$options[ $key ] = get_option( $key, null );
	}

	wp_set_current_user( $admin_id );
	try {
		quokka_setup_test_tools_check( is_wp_error( $settings->save( array( 'image_upload_max_width' => 0 ) ) ), 'width must be positive' );
		quokka_setup_test_tools_check( true === $settings->save( array( 'image_upload_max_width' => 120 ) ), 'width preference stored' );

		$thumbnail = 0;
		if ( function_exists( 'imagecreatetruecolor' ) && wp_image_editor_supports( array( 'mime_type' => 'image/jpeg' ) ) ) {
			$before = quokka_setup_test_tools_upload( 'jpeg' );
			quokka_setup_test_tools_check( is_int( $before ) && 320 === wp_get_attachment_metadata( $before )['width'], 'uploads retain their dimensions before enabling the module' );
			$attachments[] = $before;
			( new ImageUploadLimit() )->register_hooks( $settings );
			$thumbnail = quokka_setup_test_tools_upload( 'jpeg' );
			quokka_setup_test_tools_check( is_int( $thumbnail ), 'native sideload creates the resized attachment' );
			$attachments[] = $thumbnail;
			$dimensions    = wp_get_attachment_metadata( $thumbnail );
			quokka_setup_test_tools_check( 120 === $dimensions['width'] && 60 === $dimensions['height'], 'WordPress generates proportional metadata for the scaled JPEG' );
			$original = wp_get_original_image_path( $thumbnail );
			quokka_setup_test_tools_check( get_attached_file( $thumbnail ) !== $original && 320 === wp_getimagesize( $original )[0], 'original JPEG remains full size at a separate path' );
			quokka_setup_test_tools_check( 320 === wp_getimagesize( get_attached_file( $before ) )[0], 'earlier media file remains unchanged' );

			foreach ( array( array( 'png', false ), array( 'png', true ), array( 'gif', false ) ) as list( $format, $animated ) ) {
				$threshold_calls = did_filter( 'big_image_size_threshold' );
				$test_image      = quokka_setup_test_tools_upload( $format, $animated );
				// Older WordPress versions skip the threshold filter for PNG.
				$expected = 'png' === $format && ! $animated && $threshold_calls < did_filter( 'big_image_size_threshold' ) ? 120 : 320;
				quokka_setup_test_tools_check( is_int( $test_image ) && wp_getimagesize( get_attached_file( $test_image ) )[0] === $expected, 'correct width for ' . ( $animated ? 'APNG' : $format ) );
				$attachments[] = $test_image;
			}
		} else {
			printf( "SKIP image fixtures require GD and a native JPEG editor.\n" );
		}

		$duplicate = new DuplicateContent();
		register_post_meta(
			'post',
			'quokka_tools_test_public',
			array(
				'type'         => 'string',
				'show_in_rest' => true,
				'single'       => true,
			)
		);
		$source = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_title'   => 'Quokka draft source',
					'post_content' => 'A block or classic body with a backslash \\.',
				)
			),
			true
		);
		quokka_setup_test_tools_check( is_int( $source ), 'post source created' );
		$test_posts[] = $source;
		add_post_meta( $source, 'quokka_tools_test_public', wp_slash( 'public \\ value' ) );
		add_post_meta( $source, '_quokka_tools_internal', 'private' );
		wp_set_post_tags( $source, array( 'Quokka Test Tag' ) );
		if ( $thumbnail ) {
			set_post_thumbnail( $source, $thumbnail );
		}

		$draft = $duplicate->duplicate( $source );
		quokka_setup_test_tools_check( is_int( $draft ) && $draft !== $source && 'draft' === get_post_status( $draft ), 'duplicate creates a separate draft' );
		$copies[] = $draft;
		quokka_setup_test_tools_check( get_post_field( 'post_content', $source ) === get_post_field( 'post_content', $draft ), 'post content and backslashes are preserved' );
		quokka_setup_test_tools_check(
			'public \\ value' === get_post_meta( $draft, 'quokka_tools_test_public', true ) && ! metadata_exists( 'post', $draft, '_quokka_tools_internal' ),
			'only allow-listed editable metadata is copied'
		);
		quokka_setup_test_tools_check( wp_get_post_tags( $draft, array( 'fields' => 'ids' ) ) === wp_get_post_tags( $source, array( 'fields' => 'ids' ) ), 'assigned tags copied' );
		quokka_setup_test_tools_check( ! $thumbnail || get_post_thumbnail_id( $draft ) === $thumbnail, 'featured image references the original media' );
		quokka_setup_test_tools_check( ! wp_get_post_revisions( $draft ), 'source revisions are not copied' );
		$page         = wp_insert_post(
			array(
				'post_title' => 'Quokka page source',
				'post_type'  => 'page',
			),
			true
		);
		$test_posts[] = $page;
		$page_copy    = $duplicate->duplicate( $page );
		quokka_setup_test_tools_check( is_int( $page_copy ) && 'page' === get_post_type( $page_copy ) && 'draft' === get_post_status( $page_copy ), 'page duplicates as a page draft' );
		$copies[] = $page_copy;

		$general = new GeneralSettings();
		$input   = array(
			'blogname'        => 'Quokka test site',
			'blogdescription' => 'Disposable site tagline',
			'timezone_string' => 'UTC+5.5',
			'date_format'     => 'Y-m-d',
			'time_format'     => 'H:i',
			'WPLANG'          => '',
		);
		$invalid = array_replace( $input, array( 'WPLANG' => 'invalid_test' ) );
		quokka_setup_test_tools_check( is_wp_error( $general->save( $invalid ) ) && get_option( 'blogname' ) === $options['blogname'], 'uninstalled language rejected before any setting changes' );
		quokka_setup_test_tools_check( true === $general->save( $input ) && 'Quokka test site' === get_option( 'blogname' ) && 'H:i' === get_option( 'time_format' ), 'save writes native site options' );
		quokka_setup_test_tools_check( '' === get_option( 'timezone_string' ) && 5.5 === (float) get_option( 'gmt_offset' ), 'WordPress manual timezone offset normalized' );
		// Older PHP builds ship a tzdata release that still uses Europe/Kiev.
		$timezone                 = in_array( 'Europe/Kyiv', timezone_identifiers_list(), true ) ? 'Europe/Kyiv' : 'Europe/Kiev';
		$input['timezone_string'] = $timezone;
		quokka_setup_test_tools_check( true === $general->save( $input ) && get_option( 'timezone_string' ) === $timezone, 'native IANA timezone saved' );
		if ( in_array( 'uk', get_available_languages(), true ) ) {
			quokka_setup_test_tools_check( true === $general->save( array_replace( $input, array( 'WPLANG' => 'uk' ) ) ) && 'uk' === get_option( 'WPLANG' ), 'installed Ukrainian language package accepted' );
			$general->save( $input );
		}

		$test_user = wp_insert_user(
			array(
				'user_login' => 'quokka-' . wp_generate_password( 9, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'subscriber',
			)
		);
		quokka_setup_test_tools_check( is_int( $test_user ), 'subscriber fixture created' );
		wp_set_current_user( $test_user );
		quokka_setup_test_tools_check( is_wp_error( $duplicate->duplicate( $source ) ) && is_wp_error( $general->save( $input ) ), 'subscriber denied duplicate and site option writes' );
		wp_set_current_user( $admin_id );

		$cleanup    = new DemoContentCleanup();
		$candidates = $cleanup->candidates();
		$stock_post = get_page_by_path( 'hello-world', OBJECT, array( 'post' ) );
		$stock_page = get_page_by_path( 'sample-page', OBJECT, array( 'page' ) );
		quokka_setup_test_tools_check( $stock_post instanceof WP_Post && $stock_page instanceof WP_Post, 'fresh installation still contains the WordPress examples' );
		$comment_keys = array_keys( array_filter( $candidates, static fn( $item ): bool => $item instanceof WP_Comment ) );
		quokka_setup_test_tools_check( isset( $candidates[ 'post-' . $stock_post->ID ], $candidates[ 'post-' . $stock_page->ID ] ) && 1 === count( $comment_keys ), 'preview identifies stock post, page and comment using their contents' );
		$spoof        = wp_insert_post(
			array(
				'post_title'   => 'Hello world!',
				'post_content' => 'This is user content.',
				'post_status'  => 'publish',
			),
			true
		);
		$test_posts[] = $spoof;
		quokka_setup_test_tools_check( is_int( $spoof ) && ! isset( $cleanup->candidates()[ 'post-' . $spoof ] ), 'a matching title does not identify user content as demo content' );
		quokka_setup_test_tools_check( is_wp_error( $cleanup->trash_selected( array_keys( $candidates ), false ) ) && 'publish' === get_post_status( $stock_post->ID ), 'explicit confirmation required' );
		$user_comment = wp_insert_comment(
			array(
				'comment_post_ID'  => $stock_post->ID,
				'comment_content'  => 'A real user comment.',
				'comment_approved' => 1,
			)
		);
		quokka_setup_test_tools_check( ! isset( $cleanup->candidates()[ 'post-' . $stock_post->ID ] ), 'user discussion protects the demo post from cleanup' );
		wp_delete_comment( $user_comment, true );
		$only_post = $cleanup->trash_selected( array( 'post-' . $stock_post->ID ), true );
		quokka_setup_test_tools_check( 0 === $only_post['trashed'] && 'publish' === get_post_status( $stock_post->ID ), 'selecting only the post leaves its unselected demo comment untouched' );
		$result = $cleanup->trash_selected( array_merge( array_keys( $candidates ), array( 'post-' . $spoof ) ), true );
		quokka_setup_test_tools_check( 3 === $result['trashed'] && 1 === $result['skipped'] && 'publish' === get_post_status( $spoof ), 'confirmed cleanup trashes only verified selections' );
		quokka_setup_test_tools_check( 'trash' === get_post_status( $stock_post->ID ) && 'trash' === get_post_status( $stock_page->ID ), 'stock post and page remain in the WordPress Trash' );
	} finally {
		wp_set_current_user( $admin_id );
		foreach ( array_merge( $copies, array_filter( $test_posts, 'is_int' ) ) as $test_post_id ) {
			wp_delete_post( $test_post_id, true );
		}
		foreach ( $attachments as $attachment_id ) {
			wp_delete_attachment( $attachment_id, true );
		}
		foreach ( $options as $key => $value ) {
			if ( null === $value ) {
				delete_option( $key );
			} else {
				update_option( $key, $value );
			}
		}
		if ( is_int( $test_user ) && $test_user > 0 ) {
			wp_delete_user( $test_user );
		}
		if ( null === $backup ) {
			delete_option( SettingsRepository::OPTION );
		} else {
			update_option( SettingsRepository::OPTION, $backup );
		}
	}
}

quokka_setup_test_tools( $GLOBALS['quokka_test_tools_repository'] );
