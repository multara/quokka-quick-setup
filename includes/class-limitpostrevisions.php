<?php
/**
 * Limit Post Revisions module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Caps future WordPress revisions while preserving earlier history. */
final class LimitPostRevisions implements ModuleInterface {

	private const ENABLE_KEY = 'module_limit_post_revisions_enabled';
	private const LIMIT_KEY  = 'post_revision_limit';
	private const CUTOFF_KEY = 'revision_cutoff';

	/** Return the module ID. */
	public function id(): string {
		return 'limit_post_revisions';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'performance',
			'label'       => __( 'Limit Post Revisions', 'quokka-setup' ),
			'description' => __( 'Keep a set number of new revisions per post or page.', 'quokka-setup' ),
			'warning'     => __( 'The limit applies to revisions created after you enable this option or change the number. Set it to 0 to stop saving regular revisions. WordPress may hide revision history in the editor while the limit is 0.', 'quokka-setup' ),
			'fields'      => array(
				self::LIMIT_KEY => array(
					'label' => __( 'New revisions to keep per post', 'quokka-setup' ),
				),
			),
		);
	}

	/** Return the revision limit schema. */
	public static function schema(): array {
		return array(
			self::LIMIT_KEY => array(
				'type'    => 'integer',
				'default' => 5,
				'minimum' => 0,
			),
		);
	}

	/**
	 * Record the latest existing revision when the policy starts or changes.
	 *
	 * @param array $record   Validated new settings record.
	 * @param array $previous Previous versioned record.
	 * @return array
	 */
	public static function protect_history( array $record, array $previous ): array {
		$enabled     = $record['values'][ self::ENABLE_KEY ] ?? false;
		$was_enabled = $previous['values'][ self::ENABLE_KEY ] ?? false;
		$limit       = $record['values'][ self::LIMIT_KEY ] ?? 5;
		$old_limit   = $previous['values'][ self::LIMIT_KEY ] ?? 5;

		if ( true === $enabled && ( true !== $was_enabled || $limit !== $old_limit || ! isset( $record[ self::CUTOFF_KEY ] ) ) ) {
			$revisions = get_posts(
				array(
					'post_type'      => 'revision',
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
					'orderby'        => 'ID',
					'order'          => 'DESC',
					'fields'         => 'ids',
				)
			);

			$record[ self::CUTOFF_KEY ] = (int) ( $revisions[0] ?? 0 );
		}

		return $record;
	}

	/**
	 * Register the enabled revision policy for supported post types.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		$limit = $settings->all()[ self::LIMIT_KEY ];

		add_filter(
			'wp_revisions_to_keep',
			static function ( int $existing, \WP_Post $post ) use ( $limit ): int {
				if ( ! post_type_supports( $post->post_type, 'revisions' ) ) {
					return $existing;
				}

				return $existing < 0 ? $limit : min( $existing, $limit );
			},
			10,
			2
		);

		add_filter( 'wp_save_post_revision_revisions_before_deletion', array( $this, 'new_revisions_only' ), PHP_INT_MAX );
	}

	/**
	 * Allow core to prune new regular revisions only.
	 *
	 * @param \WP_Post[] $revisions Revisions selected by WordPress.
	 * @return array
	 */
	public function new_revisions_only( array $revisions ): array {
		$record = get_option( SettingsRepository::OPTION );
		$cutoff = $record[ self::CUTOFF_KEY ] ?? null;

		if ( ! is_int( $cutoff ) || $cutoff < 0 ) {
			return array();
		}

		return array_filter(
			$revisions,
			static fn( \WP_Post $revision ): bool => $revision->ID > $cutoff && ! wp_is_post_autosave( $revision )
		);
	}
}
