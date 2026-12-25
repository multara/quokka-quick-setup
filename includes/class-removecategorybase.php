<?php
/**
 * Root-level category URLs with a conservative fallback to native routes.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Resolves unambiguous category paths without replacing WordPress rewrite rules. */
final class RemoveCategoryBase implements ModuleInterface {

	private const KEY = 'module_remove_category_base_enabled';

	/**
	 * Results of collision checks for this request.
	 *
	 * @var array<string, bool>
	 */
	private array $availability = array();

	/** Return the module ID. */
	public function id(): string {
		return 'remove_category_base';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'urls',
			'label'       => __( 'Remove Category Base', 'quokka-setup' ),
			'description' => __( 'Shorten category archive URLs while keeping their hierarchy and pagination.', 'quokka-setup' ),
			'warning'     => __( 'Requires pretty permalinks. Categories that overlap with a page, post or reserved route keep their original URLs.', 'quokka-setup' ),
			'details'     => array( $this, 'admin_details' ),
		);
	}

	/**
	 * Invalidate SEO caches when the enable switch changes.
	 *
	 * @param mixed $previous Previous option value.
	 * @param mixed $current  New option value.
	 */
	public static function settings_changed( mixed $previous, mixed $current ): void {
		$previous = SchemaMigrator::upgrade( $previous );
		$current  = SchemaMigrator::upgrade( $current );

		if ( ( $previous['values'][ self::KEY ] ?? false ) !== ( $current['values'][ self::KEY ] ?? false ) ) {
			self::clear_seo_cache();
		}
	}

	/**
	 * Attach URL filters and the legacy redirect when this module is enabled.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		if ( did_action( 'init' ) ) {
			$this->register_routes();
		} else {
			add_action( 'init', array( $this, 'register_routes' ), 20 );
		}
	}

	/** Register routes after supported SEO plugins initialize their settings. */
	public function register_routes(): void {
		if ( $this->seo_owner() ) {
			return;
		}

		if ( function_exists( 'YoastSEO' ) ) {
			add_filter( 'wpseo_canonical', array( $this, 'yoast_url' ), 15, 2 );
			add_filter( 'wpseo_opengraph_url', array( $this, 'yoast_url' ), 15, 2 );
		}

		add_filter( 'term_link', array( $this, 'term_link' ), 15, 3 );
		add_filter( 'request', array( $this, 'request' ), 15 );
		add_action( 'template_redirect', array( $this, 'redirect_legacy' ), 8 );
		add_action( 'clean_post_cache', array( $this, 'clear_availability' ), 10, 0 );
	}

	/** Recheck routes if a post changes within the current request. */
	public function clear_availability(): void {
		$this->availability = array();
	}

	/**
	 * Clear SEO permalink and sitemap caches when category routing changes.
	 */
	public static function clear_seo_cache(): void {
		if ( function_exists( 'YoastSEO' ) ) {
			$helper = YoastSEO()->helpers->indexable;

			if ( is_callable( array( $helper, 'reset_permalink_indexables' ) ) ) {
				$helper->reset_permalink_indexables( 'term', 'category' );
			}
		}

		if ( is_callable( array( '\WPSEO_Sitemaps_Cache', 'clear' ) ) ) {
			\WPSEO_Sitemaps_Cache::clear( array( 'category', 'index' ) );
		}

		if ( is_callable( array( '\RankMath\Sitemap\Cache', 'invalidate_storage' ) ) ) {
			\RankMath\Sitemap\Cache::invalidate_storage( 'category' );
		}
	}

	/**
	 * Honor a supported SEO plugin that already owns category URLs.
	 *
	 * @return string
	 */
	private function seo_owner(): string {
		if ( is_callable( array( '\WPSEO_Options', 'get' ) ) && true === \WPSEO_Options::get( 'stripcategorybase' ) ) {
			return 'Yoast SEO';
		}

		$rank_math = function_exists( 'rank_math' ) ? rank_math() : null;
		$rewrite   = is_object( $rank_math ) ? $rank_math->rewrite : null;

		// A saved Rank Math option can outlive its actual runtime handler.
		if ( is_object( $rewrite ) && false !== has_filter( 'term_link', array( $rewrite, 'no_category_base' ) ) ) {
			return 'Rank Math';
		}

		return '';
	}

	/**
	 * Align Yoast's generated category URL with routing, leaving custom canonicals alone.
	 *
	 * @param mixed $url          URL supplied by Yoast.
	 * @param mixed $presentation Yoast presentation.
	 * @return mixed
	 */
	public function yoast_url( mixed $url, mixed $presentation = null ): mixed {
		global $wp_rewrite;

		if ( ! is_string( $url ) || ! is_category() || ! empty( $presentation->model->canonical ) ) {
			return $url;
		}

		$term   = get_queried_object();
		$native = $this->native_path( $term );
		$short  = $this->short_path( $term );
		$paged  = (int) get_query_var( 'paged' );
		$suffix = $paged > 1 ? '/' . $wp_rewrite->pagination_base . '/' . $paged : '';
		$path   = $this->local_path( $url );

		if ( '' === $native || ! in_array( $path, array( $native . $suffix, $short . $suffix ), true ) ) {
			return $url;
		}

		return $this->available( $short ) && $this->available( $short . $suffix )
			? $this->url( $short . $suffix )
			: $this->url( $native . $suffix );
	}

	/**
	 * Shorten the native URL only when the shortened path is available.
	 *
	 * @param string   $url      Term URL.
	 * @param \WP_Term $term     Term object.
	 * @param string   $taxonomy Taxonomy name.
	 * @return string
	 */
	public function term_link( string $url, \WP_Term $term, string $taxonomy ): string {
		if ( 'category' !== $taxonomy || $this->native_path( $term ) !== $this->local_path( $url ) ) {
			return $url;
		}

		$path = $this->short_path( $term );

		return '' !== $path && $this->available( $path ) ? $this->url( $path ) : $url;
	}

	/**
	 * Recognize an otherwise unclaimed category path or archive endpoint.
	 *
	 * @param array $vars Native query variables.
	 * @return array
	 */
	public function request( array $vars ): array {
		global $wp_rewrite;

		if ( is_admin() || isset( $vars['rest_route'] ) || ! $wp_rewrite->using_permalinks() || array_intersect_key( $_GET, array_flip( array( 's', 'p', 'page_id', 'pagename', 'name', 'cat', 'category_name', 'post_type', 'preview', 'rest_route' ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query routing.
			return $vars;
		}

		$path = $this->request_path();

		if ( '' === $path || preg_match( '/%2f|%5c/i', $path ) ) {
			return $vars;
		}

		$prefix = $this->short_prefix();

		if ( null === $prefix || ! str_starts_with( $path, $prefix ) ) {
			return $vars;
		}

		$slug = substr( $path, strlen( $prefix ) );
		$term = $this->find_term( $slug );
		$args = array();

		if ( ! $term && preg_match( $this->endpoint_pattern(), $slug, $matches ) ) {
			$term = $this->find_term( $matches['category'] );
			$args = ! empty( $matches['page'] ) ? array( 'paged' => (int) $matches['page'] ) : array( 'feed' => 'feed' === $matches['feed'] ? get_default_feed() : $matches['feed'] );
		}

		if ( ! $term || '' === $this->native_path( $term ) || ! $this->available( $this->short_path( $term ) ) || ! $this->available( $path ) ) {
			return $vars;
		}

		// Keep explicit archive parameters, excluding values from unrelated rewrite rules.
		$archive_vars = array_intersect_key(
			$vars,
			array(
				'feed'  => true,
				'paged' => true,
			),
			$_GET + $_POST // phpcs:ignore WordPress.Security.NonceVerification -- Read-only query routing.
		);

		return array( 'cat' => $term->term_id ) + $archive_vars + $args;
	}

	/** Redirect a native category archive only when the shortened URL is unambiguous. */
	public function redirect_legacy(): void {
		global $wp_rewrite;

		if ( ! is_category() || is_404() || is_feed() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		$term   = get_queried_object();
		$native = $this->native_path( $term );
		$short  = $this->short_path( $term );
		$paged  = (int) get_query_var( 'paged' );
		$suffix = $paged > 1 ? '/' . $wp_rewrite->pagination_base . '/' . $paged : '';
		$target = $suffix ? $this->find_term( $this->hierarchy( $term ) . $suffix ) : null;

		if ( $target || '' === $native || $native . $suffix !== $this->request_path() || ! $this->available( $short ) || ! $this->available( $short . $suffix ) ) {
			return;
		}

		// Preserve non-routing query parameters such as attribution tags.
		$query = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed as a URL and sanitized by wp_safe_redirect().
		wp_safe_redirect( $this->url( $short . $suffix ) . ( is_string( $query ) && '' !== $query ? '?' . $query : '' ), 301, 'Quokka Setup' );
		exit;
	}

	/**
	 * Show detected overlaps among the first 50 category paths in the admin.
	 *
	 * @return string
	 */
	public function admin_details(): string {
		global $wp_rewrite;

		$owner = $this->seo_owner();

		if ( '' !== $owner ) {
			return sprintf(
				/* translators: %s: Active SEO plugin managing category URLs. */
				__( '%s is already removing the category base. Quokka leaves category routing to that plugin.', 'quokka-setup' ),
				$owner
			);
		}

		if ( ! $wp_rewrite->using_permalinks() ) {
			return __( 'Switch to a non-Plain permalink structure before enabling shortened category URLs.', 'quokka-setup' );
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'number'     => 50,
			)
		);
		$busy  = array();

		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$path = $this->short_path( $term );
				if ( '' !== $path && ! $this->available( $path ) ) {
					$busy[] = '/' . $path . '/';
				}
			}
		}

		if ( ! $busy ) {
			return '';
		}

		return sprintf(
			/* translators: %s: Sample category paths conflicting with existing routes. */
			__( 'Detected occupied paths: %s. These categories keep their base.', 'quokka-setup' ),
			implode( ', ', $busy )
		);
	}

	/**
	 * Check for ownership by a native singular or reserved route.
	 *
	 * @param string $path Site-relative URL path.
	 * @return bool
	 */
	private function available( string $path ): bool {
		global $wp_rewrite;

		if ( isset( $this->availability[ $path ] ) ) {
			return $this->availability[ $path ];
		}

		$this->availability[ $path ] = false;

		$page = get_page_by_path( $path );

		if ( $page && ! in_array( $page->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return false;
		}

		foreach ( (array) $wp_rewrite->wp_rewrite_rules() as $pattern => $query ) {
			if ( ! preg_match( '#^' . $pattern . '#', $path, $matches ) && ! preg_match( '#^' . $pattern . '#', urldecode( $path ), $matches ) ) {
				continue;
			}

			// The native matcher skips verbose page rules for nonexistent pages.
			if ( $wp_rewrite->use_verbose_page_rules && preg_match( '/pagename=\$matches\[([0-9]+)\]/', $query, $page_match ) && ! get_page_by_path( $matches[ $page_match[1] ] ) ) {
				continue;
			}

			parse_str( \WP_MatchesMapRegex::apply( substr( $query, strpos( $query, '?' ) + 1 ), $matches ), $matched );

			if ( ! isset( $matched['name'] ) && ! isset( $matched['pagename'] ) && ! isset( $matched['attachment'] ) ) {
				return false;
			}

			$this->availability[ $path ] = ! url_to_postid( $this->url( $path ) );
			return $this->availability[ $path ];
		}

		$this->availability[ $path ] = true;
		return true;
	}

	/**
	 * Resolve a category by its full hierarchy.
	 *
	 * @param string $path Full hierarchy, without the category base.
	 * @return \WP_Term|null
	 */
	private function find_term( string $path ): ?\WP_Term {
		$term = '' !== $path ? get_category_by_path( $path, true ) : null;

		return $term instanceof \WP_Term && 0 === strcasecmp( rawurldecode( $path ), rawurldecode( $this->hierarchy( $term ) ) ) ? $term : null;
	}

	/** Return the pattern for native archive endpoints. */
	private function endpoint_pattern(): string {
		global $wp_rewrite;

		return '#^(?<category>.+?)/(?:' . preg_quote( $wp_rewrite->pagination_base, '#' ) . '/(?<page>[1-9][0-9]*)|(?:feed/)?(?<feed>feed|' . implode( '|', array_map( static fn( $feed ) => preg_quote( $feed, '#' ), $wp_rewrite->feeds ) ) . '))$#';
	}

	/**
	 * Build the category hierarchy.
	 *
	 * @param \WP_Term $term Category.
	 * @return string
	 */
	private function hierarchy( \WP_Term $term ): string {
		$parents = get_term_parents_list(
			$term->term_id,
			'category',
			array(
				'format'    => 'slug',
				'link'      => false,
				'separator' => '/',
			)
		);

		return is_wp_error( $parents ) ? $term->slug : trim( $parents, '/' );
	}

	/**
	 * Return the shortened category path.
	 *
	 * @param \WP_Term $term Category.
	 * @return string
	 */
	private function short_path( \WP_Term $term ): string {
		$prefix = $this->short_prefix();

		return null === $prefix ? '' : $prefix . $this->hierarchy( $term );
	}

	/**
	 * Keep WordPress's path prefix while removing only the registered taxonomy base.
	 *
	 * @return string|null
	 */
	private function short_prefix(): ?string {
		global $wp_rewrite;

		$structure = $wp_rewrite->get_category_permastruct();
		$taxonomy  = get_taxonomy( 'category' );
		$base      = trim( $taxonomy->rewrite['slug'] ?? '', '/' );
		$suffix    = $base . '/%category%';

		if ( ! $structure || '' === $base || ! str_ends_with( $structure, $suffix ) ) {
			return null;
		}

		$prefix = ltrim( substr( $structure, 0, -strlen( $suffix ) ), '/' );

		return '' === $prefix || str_ends_with( $prefix, '/' ) ? $prefix : null;
	}

	/**
	 * Return the native path when an actual category base is in use.
	 *
	 * @param \WP_Term $term Category.
	 * @return string
	 */
	private function native_path( \WP_Term $term ): string {
		global $wp_rewrite;

		$structure = $wp_rewrite->get_category_permastruct();

		if ( ! $structure || null === $this->short_prefix() ) {
			return '';
		}

		$path = trim( str_replace( '%category%', $this->hierarchy( $term ), $structure ), '/' );
		return $path === $this->short_path( $term ) ? '' : $path;
	}

	/**
	 * Build a category URL with the site's trailing slash preference.
	 *
	 * @param string $path Site-relative path.
	 * @return string
	 */
	private function url( string $path ): string {
		return home_url( user_trailingslashit( '/' . $path, 'category' ) );
	}

	/** Read the public path for index permalinks, since WordPress may keep only PATH_INFO. */
	private function request_path(): string {
		global $wp, $wp_rewrite;

		if ( ! $wp_rewrite->using_index_permalinks() ) {
			return $wp->request;
		}

		$path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared as a path only.
		$base = wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		return is_string( $path ) && is_string( $base ) && str_starts_with( $path, $base )
			? trim( substr( $path, strlen( $base ) ), '/' )
			: '';
	}

	/**
	 * Extract the site-relative path from a term URL.
	 *
	 * @param string $url Term URL.
	 * @return string
	 */
	private function local_path( string $url ): string {
		$prefix = home_url( '/' );

		return str_starts_with( $url, $prefix ) ? trim( substr( $url, strlen( $prefix ) ), '/' ) : '';
	}
}
