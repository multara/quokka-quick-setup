<?php
/**
 * Per-setting Quick Setup results.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.

$results = $state['results'];
$failed  = array_filter( $results, 'is_wp_error' );
$applied = in_array( 'applied', $results, true );
?>
<h3><?php esc_html_e( 'Setup results', 'quokka-setup' ); ?></h3>
<?php if ( $failed ) : ?>
	<p class="quokka-setup__notice" role="alert">
		<?php if ( $applied ) : ?>
			<?php esc_html_e( 'Some settings could not be applied.', 'quokka-setup' ); ?>
		<?php else : ?>
			<?php esc_html_e( 'No changes were applied. Review the errors below.', 'quokka-setup' ); ?>
		<?php endif; ?>
	</p>
<?php elseif ( ! $applied ) : ?>
	<p><?php esc_html_e( 'No changes were needed.', 'quokka-setup' ); ?></p>
<?php endif; ?>
<ul class="quokka-setup__feature-list">
	<?php foreach ( $results as $key => $result ) : ?>
		<li>
			<strong><?php echo esc_html( $fields[ $key ]['label'] ?? $key ); ?></strong>
			<?php if ( is_wp_error( $result ) ) : ?>
				—
				<?php
				printf(
					/* translators: %s: Reason a setting could not be applied. */
					esc_html__( 'Failed: %s', 'quokka-setup' ),
					esc_html( $result->get_error_message() )
				);
				?>
			<?php elseif ( 'applied' === $result ) : ?>
				— <?php esc_html_e( 'Applied', 'quokka-setup' ); ?>
			<?php else : ?>
				— <?php esc_html_e( 'Already set', 'quokka-setup' ); ?>
			<?php endif; ?>
		</li>
	<?php endforeach; ?>
</ul>
