<?php
/**
 * Transliteration of automatically generated post and term slugs.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Changes generated slugs before WordPress persists new URLs. */
final class SlugTransliteration implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'slug_transliteration';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'urls',
			'label'       => __( 'Slug Transliteration', 'quokka-setup' ),
			'description' => __( 'Convert automatically generated Cyrillic slugs to Latin characters for posts, pages, compatible post types, categories and tags.', 'quokka-setup' ),
			'warning'     => __( 'Existing URLs and manually entered slugs are preserved.', 'quokka-setup' ),
		);
	}

	/**
	 * Register the post and term creation filters.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		add_filter( 'wp_insert_post_data', array( $this, 'post_data' ), 9, 4 );
		add_filter( 'wp_insert_term_data', array( $this, 'term_data' ), 9, 3 );
		add_filter( 'get_sample_permalink', array( $this, 'sample_permalink' ), 9, 5 );
	}

	/**
	 * Generate a Latin slug when the request leaves it to WordPress.
	 *
	 * @param array $data     Processed, slashed data.
	 * @param array $postarr  Sanitized post input.
	 * @param array $original Original, slashed post input.
	 * @param bool  $update   Whether WordPress is updating an existing post.
	 * @return array
	 */
	public function post_data( array $data, array $postarr, array $original, bool $update ): array {
		if ( ! empty( $original['post_name'] ) || empty( $data['post_name'] ) || ! $this->supported( $data['post_type'] ) ) {
			return $data;
		}

		$id = (int) ( $postarr['ID'] ?? 0 );

		if ( $update && get_post_field( 'post_name', $id, 'raw' ) ) {
			return $data;
		}

		$title = wp_unslash( $data['post_title'] );
		$latin = Transliterator::convert( $title, 'slug' );

		if ( $title !== $latin ) {
			$slug = sanitize_title( $latin, (string) $id );

			if ( '' !== $slug ) {
				$data['post_name'] = wp_unique_post_slug( $slug, $id, $data['post_status'], $data['post_type'], (int) $data['post_parent'] );
			}
		}

		return $data;
	}

	/**
	 * Replace the generated slug for a new standard taxonomy term.
	 *
	 * @param array  $data     Processed term data.
	 * @param string $taxonomy Taxonomy name.
	 * @param array  $args     Term arguments.
	 * @return array
	 */
	public function term_data( array $data, string $taxonomy, array $args ): array {
		if ( ! empty( $args['slug'] ) || ! in_array( $taxonomy, array( 'category', 'post_tag' ), true ) ) {
			return $data;
		}

		$latin = Transliterator::convert( $data['name'], 'slug' );

		if ( $data['name'] !== $latin ) {
			$slug = sanitize_title( $latin );

			if ( '' !== $slug ) {
				$data['slug'] = wp_unique_term_slug( $slug, (object) $args );
			}
		}

		return $data;
	}

	/**
	 * Align the editor's sample URL with the generated slug for an unnamed draft.
	 *
	 * @param array    $permalink Sample URL and slug.
	 * @param int      $id        Post ID.
	 * @param string   $title     Proposed title.
	 * @param string   $name      Explicit slug.
	 * @param \WP_Post $post      Original post.
	 * @return array
	 */
	public function sample_permalink( array $permalink, int $id, ?string $title, ?string $name, \WP_Post $post ): array {
		if ( ! $name && ! $post->post_name && $this->supported( $post->post_type ) ) {
			$title = $title ? $title : $post->post_title;
			$latin = Transliterator::convert( $title, 'slug' );

			if ( $title !== $latin ) {
				$slug = sanitize_title( $latin );

				if ( '' !== $slug ) {
					$permalink[1] = wp_unique_post_slug( $slug, $id, 'publish', $post->post_type, (int) $post->post_parent );
				}
			}
		}

		return $permalink;
	}

	/**
	 * Decide whether a post type uses public, generated URL slugs.
	 *
	 * @param string $post_type Post type name.
	 * @return bool
	 */
	private function supported( string $post_type ): bool {
		$type = get_post_type_object( $post_type );

		return $type && 'attachment' !== $post_type && is_post_type_viewable( $type ) && ( $type->_builtin || false !== $type->rewrite );
	}
}
