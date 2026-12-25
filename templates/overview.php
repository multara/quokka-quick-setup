<?php
/**
 * Overview stats and active feature list.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.
?>
<dl class="quokka-setup__stats">
	<div class="quokka-setup__panel quokka-setup__stat">
		<dt><?php esc_html_e( 'Active modules', 'quokka-setup' ); ?></dt>
		<dd><?php echo esc_html( number_format_i18n( count( $active ) ) ); ?></dd>
	</div>
	<div class="quokka-setup__panel quokka-setup__stat">
		<dt><?php esc_html_e( 'Version', 'quokka-setup' ); ?></dt>
		<dd><?php echo esc_html( VERSION ); ?></dd>
	</div>
</dl>
<section class="quokka-setup__panel quokka-setup__overview">
	<h3><?php esc_html_e( 'Active features', 'quokka-setup' ); ?></h3>
	<?php if ( $active ) : ?>
		<ul class="quokka-setup__feature-list">
			<?php foreach ( $active as $feature ) : ?>
				<li><?php echo esc_html( $feature ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<p><?php esc_html_e( 'No modules are active.', 'quokka-setup' ); ?></p>
	<?php endif; ?>
	<a class="quokka-setup__button" href="<?php echo esc_url( AdminPage::url( 'quick-setup' ) ); ?>"><?php esc_html_e( 'Go to Quick Setup', 'quokka-setup' ); ?></a>
</section>
