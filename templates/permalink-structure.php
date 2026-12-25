<?php
/**
 * Confirmed permalink structure editor.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.
?>
<section class="quokka-setup__panel quokka-setup__tool-panel" aria-labelledby="quokka-setup-permalink-title" id="quokka-setup-permalink-form">
	<h3 id="quokka-setup-permalink-title"><?php esc_html_e( 'Preview and apply permalinks', 'quokka-setup' ); ?></h3>
	<?php if ( 'saved' === $status ) : ?>
		<p role="status"><?php esc_html_e( 'The selected permalink structure is active.', 'quokka-setup' ); ?></p>
	<?php elseif ( 'error' === $status || 'confirm' === $status ) : ?>
		<p class="quokka-setup__notice" role="alert"><?php esc_html_e( 'The change was not applied. Select a structure and confirm the change before trying again.', 'quokka-setup' ); ?></p>
	<?php endif; ?>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="<?php echo esc_attr( PermalinkStructure::ACTION ); ?>">
		<?php wp_nonce_field( PermalinkStructure::ACTION ); ?>
		<div class="quokka-setup__field">
			<label for="quokka-setup-permalink-choice"><?php esc_html_e( 'Permalink structure', 'quokka-setup' ); ?></label>
			<select id="quokka-setup-permalink-choice" name="quokka_setup_structure" required>
				<option value=""><?php esc_html_e( 'Choose a structure', 'quokka-setup' ); ?></option>
				<?php foreach ( $structures as $key => list( $label, $structure ) ) : ?>
					<?php $example = '' === $structure ? home_url( '/?p=123' ) : home_url( strtr( $structure, $examples ) ); ?>
					<option value="<?php echo esc_attr( $key ); ?>" data-quokka-setup-preview="<?php echo esc_attr( $example ); ?>">
						<?php
						echo esc_html(
							$structure === $current
								? sprintf(
									/* translators: %s: Name of the current permalink structure. */
									__( '%s (current)', 'quokka-setup' ),
									$label
								)
								: $label
						);
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<p><code role="status" id="quokka-setup-permalink-preview"></code></p>
		<details>
			<summary><?php esc_html_e( 'See sample URLs', 'quokka-setup' ); ?></summary>
			<ul class="quokka-setup__feature-list">
				<?php foreach ( $structures as list( $label, $structure ) ) : ?>
					<li><?php echo esc_html( $label ); ?> <code><?php echo esc_html( '' === $structure ? home_url( '/?p=123' ) : home_url( strtr( $structure, $examples ) ) ); ?></code></li>
				<?php endforeach; ?>
			</ul>
		</details>
		<p>
			<label><input type="checkbox" name="quokka_setup_confirm" value="1" required>
				<?php esc_html_e( 'I understand that existing URLs and search indexing may be affected.', 'quokka-setup' ); ?>
			</label>
		</p>
		<button class="quokka-setup__button" type="submit"><?php esc_html_e( 'Apply permalink structure', 'quokka-setup' ); ?></button>
	</form>
</section>
