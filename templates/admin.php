<?php
/**
 * Quokka settings layout.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.
?>
<div class="wrap quokka-setup">
	<h1 class="quokka-setup__title"><?php esc_html_e( 'Quokka Setup', 'quokka-setup' ); ?></h1>
	<nav class="quokka-setup__nav" aria-label="<?php esc_attr_e( 'Quokka settings sections', 'quokka-setup' ); ?>">
		<?php foreach ( $sections as $section_id => $section_label ) : ?>
			<a href="<?php echo esc_url( AdminPage::url( $section_id ) ); ?>"<?php echo $section_id === $section ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( $section_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<h2 class="quokka-setup__heading"><?php echo esc_html( $sections[ $section ] ); ?></h2>

	<?php if ( 'quick-setup' === $section ) : ?>
		<?php $this->wizard->render(); ?>
	<?php endif; ?>
	<?php if ( 'overview' === $section ) : ?>
		<?php require __DIR__ . '/overview.php'; ?>
	<?php elseif ( empty( $cards[ $section ] ) ) : ?>
		<?php if ( 'quick-setup' !== $section ) : ?>
			<p class="quokka-setup__panel quokka-setup__empty"><?php esc_html_e( 'No settings are available in this section yet.', 'quokka-setup' ); ?></p>
		<?php endif; ?>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>" class="quokka-setup__form">
			<?php settings_fields( AdminPage::GROUP ); ?>
			<input type="hidden" name="<?php echo esc_attr( SettingsRepository::OPTION ); ?>[section]" value="<?php echo esc_attr( $section ); ?>">
			<?php $shown_fields = array(); ?>
			<?php foreach ( $cards[ $section ] as $card_id => $card ) : ?>
				<?php
				// Each setting appears once even if two modules declare it in the same section.
				$card_fields   = array_diff_key( $card['fields'], $shown_fields );
				$shown_fields += $card_fields;
				require __DIR__ . '/card.php';
				?>
			<?php endforeach; ?>
			<div class="quokka-setup__actions">
				<button type="submit" class="quokka-setup__button"><?php esc_html_e( 'Save changes', 'quokka-setup' ); ?></button>
				<span role="status" data-quokka-setup-status data-message="<?php esc_attr_e( 'Unsaved changes', 'quokka-setup' ); ?>"></span>
			</div>
		</form>
		<?php foreach ( $cards[ $section ] as $card ) : ?>
			<?php if ( is_callable( $card['panel'] ?? null ) && true === $values[ array_key_first( $card['fields'] ) ] ) : ?>
				<?php ( $card['panel'] )(); ?>
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
