<?php
/**
 * Integration tests for the Quokka URL modules on a disposable WordPress site.
 *
 * @package QuokkaSetup
 */

use Quokka\Setup\MediaFilenameTransliteration;
use Quokka\Setup\RemoveCategoryBase;
use Quokka\Setup\SettingsRepository;
use Quokka\Setup\SlugTransliteration;
use Quokka\Setup\Transliterator;

if ( 'cli' !== PHP_SAPI || '1' !== getenv( 'QUOKKA_DISPOSABLE_SITE' ) || ! is_file( $argv[1] ?? '' ) ) {
	exit( "Run with QUOKKA_DISPOSABLE_SITE=1 and the path to a disposable site's wp-load.php.\n" );
}

require $argv[1];

if ( ! class_exists( SettingsRepository::class ) || ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
	throw new RuntimeException( 'Activate Quokka on a disposable local or development WordPress installation.' );
}

require_once ABSPATH . 'wp-admin/includes/post.php';

/**
 * Assert a WordPress integration result.
 *
 * @param bool   $condition Expected condition.
 * @param string $message   Scenario.
 * @throws RuntimeException When a check fails.
 */
function quokka_setup_test_check( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain CLI test failure.
	}

	printf( "PASS %s\n", $message ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain CLI output.
}

/**
 * Run WordPress request parsing for a site-relative path.
 *
 * @param string $path Route.
 * @return array
 */
function quokka_setup_test_route( string $path ): array {
	$previous               = $GLOBALS['wp'];
	$previous_get           = $_GET;
	$GLOBALS['wp']          = clone $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Temporary request isolation for the integration test.
	$url                    = home_url( '/' . $path );
	$query                  = wp_parse_url( $url, PHP_URL_QUERY );
	parse_str( $query ?? '', $_GET );
	$_SERVER['REQUEST_URI'] = wp_parse_url( $url, PHP_URL_PATH ) . ( null === $query ? '' : '?' . $query );
	$_SERVER['PHP_SELF']    = wp_parse_url( home_url( '/index.php' ), PHP_URL_PATH );

	try {
		$GLOBALS['wp']->parse_request();
		return $GLOBALS['wp']->query_vars;
	} finally {
		$GLOBALS['wp'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original WordPress request.
		$_GET          = $previous_get;
	}
}

// The test runner loads after bootstrap, so mirror the three settings used here.
$store = new SettingsRepository(
	array_fill_keys(
		array( 'module_slug_transliteration_enabled', 'module_media_filename_transliteration_enabled', 'module_remove_category_base_enabled' ),
		array(
			'type'    => 'boolean',
			'default' => false,
		)
	)
);
foreach ( $store->all() as $test_key => $test_value ) {
	if ( str_starts_with( $test_key, 'module_' ) && true === $test_value ) {
		throw new RuntimeException( 'Disable the slug, media and category modules before running this test.' );
	}
}

$saved_settings = get_option( SettingsRepository::OPTION, null );
$saved_scheme   = get_option( 'permalink_structure' );
$saved_base     = get_option( 'category_base' );
$test_posts     = array();
$test_terms     = array();
$stamp          = substr( md5( uniqid() ), 0, 8 );
$prefix         = 'quokka-test-' . $stamp;
$locale_filter  = static fn() => 'uk';
$category       = new RemoveCategoryBase();
$slugger        = new SlugTransliteration();
$media          = new MediaFilenameTransliteration();
$temp_dir       = null;

try {
	$wp_rewrite->set_permalink_structure( '/%postname%/' );
	$wp_rewrite->set_category_base( 'category' );
	foreach ( get_taxonomies( array(), 'objects' ) as $test_taxonomy ) {
		$test_taxonomy->add_rewrite_rules();
	}
	foreach ( get_post_types( array(), 'objects' ) as $test_type ) {
		if ( false !== $test_type->rewrite && isset( $test_type->rewrite['pages'] ) ) {
			$test_type->add_rewrite_rules();
		}
	}
	flush_rewrite_rules( false );

	add_filter( 'locale', $locale_filter );
	quokka_setup_test_check( 'Yizhak Halych Gendzyk Yevhen Illia Zghoda' === Transliterator::convert( 'Їжак Галич Ґендзик Євген Ілля Згода', 'slug' ), 'Ukrainian initials, ґ, є, і, ї and зг' );
	quokka_setup_test_check( 'Mariia Piat Yuliia' === Transliterator::convert( 'Марія П’ять Юлія', 'filename' ), 'Ukrainian medial letters and apostrophe' );
	add_filter(
		'quokka_setup_transliteration_tables',
		static function ( array $tables ): array {
			$tables['ukrainian']['ґ'] = 'gh';
			return $tables;
		}
	);
	quokka_setup_test_check( 'Ghanok' === Transliterator::convert( 'Ґанок', 'slug' ), 'transliteration filter overrides the table' );
	remove_all_filters( 'quokka_setup_transliteration_tables' );
	remove_filter( 'locale', $locale_filter );
	quokka_setup_test_check( 'Ljubav Djak Dzam' === Transliterator::convert( 'Љубав Ђак Џам', 'slug' ), 'common Cyrillic table supports Serbian letters' );
	add_filter( 'locale', $locale_filter );

	$slugger->register_hooks( $store );
	$first = wp_insert_post(
		array(
			'post_title'  => "$prefix Їжак",
			'post_status' => 'publish',
		),
		true
	);
	quokka_setup_test_check( is_int( $first ) && "$prefix-yizhak" === get_post_field( 'post_name', $first ), 'automatic post slug' );
	$test_posts[] = $first;
	$second       = wp_insert_post(
		array(
			'post_title'  => "$prefix Їжак",
			'post_status' => 'publish',
		),
		true
	);
	$test_posts[] = $second;
	quokka_setup_test_check( is_int( $second ) && "$prefix-yizhak-2" === get_post_field( 'post_name', $second ), 'native post slug uniqueness after transliteration' );
	$manual       = wp_insert_post(
		array(
			'post_title'  => 'Їжак',
			'post_name'   => "$prefix-їжак",
			'post_type'   => 'page',
			'post_status' => 'publish',
		),
		true
	);
	$test_posts[] = $manual;
	quokka_setup_test_check( is_int( $manual ) && sanitize_title( "$prefix-їжак" ) === get_post_field( 'post_name', $manual ), 'explicit Cyrillic slug is preserved' );
	wp_update_post(
		array(
			'ID'         => $first,
			'post_title' => 'Інша назва',
		)
	);
	quokka_setup_test_check( "$prefix-yizhak" === get_post_field( 'post_name', $first ), 'title update preserves an existing URL' );
	$draft        = wp_insert_post(
		array(
			'post_title'  => "$prefix Єнот",
			'post_status' => 'draft',
		),
		true
	);
	$test_posts[] = $draft;
	quokka_setup_test_check( "$prefix-yenot" === get_sample_permalink( $draft )[1], 'Classic Editor sample permalink' );

	$admins = get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	);
	wp_set_current_user( (int) reset( $admins ) );
	$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
	$request->set_body_params(
		array(
			'title'  => "$prefix Ґанок",
			'status' => 'publish',
		)
	);
	$response = rest_do_request( $request );
	quokka_setup_test_check( 201 === $response->get_status() && "$prefix-ganok" === $response->get_data()['slug'], 'Gutenberg REST publish generates the Latin slug' );
	$test_posts[] = $response->get_data()['id'];
	$request      = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $response->get_data()['id'] );
	$request->set_body_params( array( 'slug' => "$prefix-ручний" ) );
	$response = rest_do_request( $request );
	quokka_setup_test_check( 200 === $response->get_status() && sanitize_title( "$prefix-ручний" ) === $response->get_data()['slug'], 'Gutenberg REST preserves an explicit Cyrillic slug' );

	$root = wp_insert_term( "$prefix root", 'category', array( 'slug' => $prefix ) );
	quokka_setup_test_check( ! is_wp_error( $root ), 'create root category' );
	$test_terms[ $root['term_id'] ] = 'category';
	$child                          = wp_insert_term( 'Їжак', 'category', array( 'parent' => $root['term_id'] ) );
	quokka_setup_test_check( ! is_wp_error( $child ) && 'yizhak' === get_term( $child['term_id'] )->slug, 'category slug transliteration' );
	$test_terms[ $child['term_id'] ] = 'category';
	$duplicate                       = wp_insert_term( 'Yizhak', 'category', array( 'parent' => $root['term_id'] ) );
	quokka_setup_test_check( ! is_wp_error( $duplicate ) && $duplicate['term_id'] !== $child['term_id'] && 'yizhak' !== get_term( $duplicate['term_id'] )->slug, 'native term slugs stay unique after transliteration' );
	$test_terms[ $duplicate['term_id'] ] = 'category';
	$test_tag                            = wp_insert_term( "$prefix Єнот", 'post_tag' );
	quokka_setup_test_check( ! is_wp_error( $test_tag ) && "$prefix-yenot" === get_term( $test_tag['term_id'] )->slug, 'tag slug transliteration' );
	$test_terms[ $test_tag['term_id'] ] = 'post_tag';
	$tag_manual                         = wp_insert_term( "$prefix manual", 'post_tag', array( 'slug' => "$prefix-їжак" ) );
	quokka_setup_test_check( ! is_wp_error( $tag_manual ) && sanitize_title( "$prefix-їжак" ) === get_term( $tag_manual['term_id'] )->slug, 'explicit term slug is preserved' );
	$test_terms[ $tag_manual['term_id'] ] = 'post_tag';

	$media->register_hooks( $store );
	$file = apply_filters( 'wp_handle_sideload_prefilter', array( 'name' => 'Їжак.JPG' ) );
	quokka_setup_test_check( 'Yizhak.JPG' === $file['name'], 'media prefilter preserves extension' );
	$temp_dir = get_temp_dir() . $prefix;
	wp_mkdir_p( $temp_dir );
	file_put_contents( $temp_dir . '/Yizhak.jpg', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Disposable test fixture.
	quokka_setup_test_check( 'Yizhak-1.jpg' === wp_unique_filename( $temp_dir, $file['name'] ), 'WordPress resolves media filename collisions' );

	$rules  = get_option( 'rewrite_rules' );
	$legacy = get_category_link( $child['term_id'] );
	quokka_setup_test_check( str_ends_with( $legacy, "/category/$prefix/yizhak/" ), 'standard nested category URL before enabling' );
	quokka_setup_test_check( true === $store->save( array( 'module_remove_category_base_enabled' => true ) ) && get_option( 'rewrite_rules' ) === $rules, 'enabling retains cached core rewrite rules' );
	$category->register_hooks( $store );
	quokka_setup_test_check( str_ends_with( get_category_link( $child['term_id'] ), "/$prefix/yizhak/" ), 'nested category link omits only the base' );
	$route = quokka_setup_test_route( "$prefix/yizhak/" );
	quokka_setup_test_check( ( $route['cat'] ?? 0 ) === $child['term_id'], 'nested category path resolves to its term' );
	$route = quokka_setup_test_route( "$prefix/yizhak/page/2/" );
	quokka_setup_test_check( ( $route['cat'] ?? 0 ) === $child['term_id'] && 2 === ( $route['paged'] ?? 0 ), 'nested category pagination' );
	$route = quokka_setup_test_route( "$prefix/yizhak/?feed=rss2" );
	quokka_setup_test_check( ( $route['cat'] ?? 0 ) === $child['term_id'] && 'rss2' === ( $route['feed'] ?? '' ), 'category route preserves the feed query parameter' );
	$route = quokka_setup_test_route( "$prefix/yizhak/?paged=2" );
	quokka_setup_test_check( ( $route['cat'] ?? 0 ) === $child['term_id'] && 2 === (int) ( $route['paged'] ?? 0 ), 'category route preserves the paged query parameter' );
	$collision                           = wp_insert_term( "$prefix collision", 'category', array( 'slug' => "$prefix-yizhak" ) );
	$test_terms[ $collision['term_id'] ] = 'category';
	quokka_setup_test_check( str_ends_with( get_category_link( $collision['term_id'] ), "/category/$prefix-yizhak/" ), 'published post has priority over a matching category slug' );
	$page_term                           = wp_insert_term( "$prefix page conflict", 'category', array( 'slug' => "$prefix-page" ) );
	$test_terms[ $page_term['term_id'] ] = 'category';
	$test_posts[]                        = wp_insert_post(
		array(
			'post_title'  => "$prefix page",
			'post_name'   => "$prefix-page",
			'post_type'   => 'page',
			'post_status' => 'publish',
		),
		true
	);
	quokka_setup_test_check( str_ends_with( get_category_link( $page_term['term_id'] ), "/category/$prefix-page/" ), 'published page has priority over a matching category slug' );
	$wp_rewrite->wp_rewrite_rules();
	quokka_setup_test_check( true === $store->save( array( 'module_remove_category_base_enabled' => false ) ) && get_option( 'rewrite_rules' ) === $rules, 'disabling retains cached core rewrite rules' );
	remove_filter( 'term_link', array( $category, 'term_link' ), 15 );
	remove_filter( 'request', array( $category, 'request' ), 15 );
	remove_action( 'template_redirect', array( $category, 'redirect_legacy' ), 8 );
	remove_action( 'clean_post_cache', array( $category, 'clear_availability' ), 10 );
	remove_filter( 'wpseo_canonical', array( $category, 'yoast_url' ), 15 );
	remove_filter( 'wpseo_opengraph_url', array( $category, 'yoast_url' ), 15 );
	quokka_setup_test_check( get_category_link( $child['term_id'] ) === $legacy, 'disabling restores the exact native category URL' );

	if ( class_exists( 'WooCommerce' ) ) {
		$product      = wp_insert_post(
			array(
				'post_title'  => "$prefix Ґанок",
				'post_type'   => 'product',
				'post_status' => 'publish',
			),
			true
		);
		$test_posts[] = $product;
		quokka_setup_test_check( is_int( $product ) && "$prefix-ganok" === get_post_field( 'post_name', $product ), 'WooCommerce product slug transliteration' );
		$product_category = wp_insert_term( 'Їжак', 'product_cat' );
		quokka_setup_test_check( ! is_wp_error( $product_category ), 'WooCommerce category fixture' );
		$test_terms[ $product_category['term_id'] ] = 'product_cat';
		quokka_setup_test_check( 'yizhak' !== get_term( $product_category['term_id'] )->slug && str_contains( get_term_link( $product_category['term_id'] ), '/product-category/' ), 'WooCommerce product category namespace preserved' );
	}

	$wp_rewrite->set_permalink_structure( '/index.php/%postname%/' );
	create_initial_taxonomies();
	flush_rewrite_rules( false );
	$category->register_hooks( $store );

	$_SERVER['PATH_INFO'] = "/$prefix/yizhak/";
	try {
		$route = quokka_setup_test_route( "index.php/$prefix/yizhak/" );
		quokka_setup_test_check( ( $route['cat'] ?? 0 ) === $child['term_id'], 'index-based category path resolves when WordPress receives PATH_INFO' );
	} finally {
		unset( $_SERVER['PATH_INFO'] );
	}
} finally {
	foreach ( array_filter( $test_posts, 'is_int' ) as $test_id ) {
		wp_delete_post( $test_id, true );
	}
	foreach ( array_reverse( $test_terms, true ) as $test_id => $test_taxonomy ) {
		wp_delete_term( $test_id, $test_taxonomy );
	}
	if ( $temp_dir ) {
		wp_delete_file( $temp_dir . '/Yizhak.jpg' );
		rmdir( $temp_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Disposable test fixture.
	}
	if ( null === $saved_settings ) {
		delete_option( SettingsRepository::OPTION );
	} else {
		update_option( SettingsRepository::OPTION, $saved_settings );
	}
	$wp_rewrite->set_permalink_structure( $saved_scheme );
	$wp_rewrite->set_category_base( $saved_base );
	flush_rewrite_rules( false );
}
