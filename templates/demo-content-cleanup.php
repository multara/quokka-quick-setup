<?php
/**
 * Demo content review and confirmation form.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.
?>
<section class="quokka-setup__panel quokka-setup__tool-panel" id="quokka-setup-demo" aria-labelledby="quokka-setup-demo-title">
	<h3 id="quokka-setup-demo-title"><?php esc_html_e( 'Review demo content', 'quokka-setup' ); ?></h3>
	<?php if ( 'done' === $status ) : ?>
		<p role="status"><?php esc_html_e( 'The selected items were moved to the Trash.', 'quokka-setup' ); ?></p>
	<?php elseif ( 'partial' === $status ) : ?>
		<p class="quokka-setup__notice" role="status"><?php esc_html_e( 'Some selected items could not be moved. Review the current candidates. Select the demo comment along with its post if both are still present.', 'quokka-setup' ); ?></p>
	<?php elseif ( 'confirm' === $status || 'invalid' === $status ) : ?>
		<p class="quokka-setup__notice" role="alert"><?php esc_html_e( 'Select eligible items and confirm the move to Trash.', 'quokka-setup' ); ?></p>
	<?php endif; ?>
	<?php if ( ! EMPTY_TRASH_DAYS ) : ?>
		<p class="quokka-setup__notice"><?php esc_html_e( 'The WordPress Trash is disabled. Demo cleanup is unavailable.', 'quokka-setup' ); ?></p>
	<?php elseif ( ! $candidates ) : ?>
		<p><?php esc_html_e( 'No matching demo content was found.', 'quokka-setup' ); ?></p>
	<?php else : ?>
		<p><?php esc_html_e( 'Preview each item before selecting it. A demo post with an approved demo comment can be trashed only when its comment has also been selected and moved.', 'quokka-setup' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( DemoContentCleanup::ACTION ); ?>">
			<?php wp_nonce_field( DemoContentCleanup::ACTION ); ?>
			<ul class="quokka-setup__fields">
				<?php foreach ( $candidates as $key => $item ) : ?>
					<?php
					$is_post   = $item instanceof \WP_Post;
					$label     = $is_post ? get_the_title( $item ) : $item->comment_author;
					$kind      = $is_post ? get_post_type_object( $item->post_type )->labels->singular_name : __( 'Comment', 'quokka-setup' );
					$contents  = $is_post ? $item->post_content : $item->comment_content;
					$item_link = $is_post ? get_edit_post_link( $item, 'raw' ) : get_edit_comment_link( $item );
					?>
					<li>
						<label>
							<input type="checkbox" name="quokka_setup_demo_items[]" value="<?php echo esc_attr( $key ); ?>">
							<strong><?php echo esc_html( $label ); ?></strong> <span>(<?php echo esc_html( $kind ); ?>)</span>
						</label>
						<p><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $contents ), 28 ) ); ?></p>
						<?php if ( $item_link ) : ?>
							<a href="<?php echo esc_url( $item_link ); ?>"><?php esc_html_e( 'Open item', 'quokka-setup' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><label>
				<input type="checkbox" name="quokka_setup_demo_confirm" value="1" required>
				<?php esc_html_e( 'I have reviewed the selected items and want to move them to the Trash.', 'quokka-setup' ); ?>
			</label></p>
			<button type="submit" class="quokka-setup__button"><?php esc_html_e( 'Move selected items to Trash', 'quokka-setup' ); ?></button>
		</form>
	<?php endif; ?>
</section>
