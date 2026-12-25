<?php
/**
 * Settings and notices for one module or core preference.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.

$primary_key = array_key_first( $card['fields'] );
$card_title  = 'quokka-setup-card-' . $card_id;
?>
<section class="quokka-setup__panel quokka-setup__card" aria-labelledby="<?php echo esc_attr( $card_title ); ?>">
	<div class="quokka-setup__card-header">
		<div>
			<h3 id="<?php echo esc_attr( $card_title ); ?>"><?php echo esc_html( $card['label'] ); ?></h3>
			<?php if ( '' !== $card['description'] ) : ?>
				<p id="<?php echo esc_attr( $card_title . '-description' ); ?>"><?php echo esc_html( $card['description'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
		$field_key         = $primary_key;
		$field             = $card_fields[ $field_key ];
		$field_label_id    = $card_title;
		$field_description = array();
		if ( '' !== $card['description'] ) {
			$field_description[] = $card_title . '-description';
		}
		if ( '' !== $card['warning'] ) {
			$field_description[] = $card_title . '-warning';
		}
		require __DIR__ . '/field.php';
		?>
	</div>

	<?php if ( '' !== $card['warning'] ) : ?>
		<p class="quokka-setup__notice" id="<?php echo esc_attr( $card_title . '-warning' ); ?>"><?php echo esc_html( $card['warning'] ); ?></p>
	<?php endif; ?>

	<?php foreach ( $card['conflicts'] as $plugin_file => $message ) : ?>
		<?php if ( is_string( $plugin_file ) && is_string( $message ) && '' !== trim( $message ) && is_plugin_active( $plugin_file ) ) : ?>
			<p class="quokka-setup__notice"><strong><?php esc_html_e( 'Plugin conflict', 'quokka-setup' ); ?></strong> <?php echo esc_html( $message ); ?></p>
		<?php endif; ?>
	<?php endforeach; ?>

	<?php if ( is_callable( $card['details'] ?? null ) ) : ?>
		<?php $detail = ( $card['details'] )(); ?>
		<?php if ( '' !== $detail ) : ?>
			<p class="quokka-setup__notice"><?php echo esc_html( $detail ); ?></p>
		<?php endif; ?>
	<?php endif; ?>

	<?php unset( $card_fields[ $primary_key ] ); ?>
	<?php if ( $card_fields ) : ?>
		<fieldset class="quokka-setup__fields" aria-labelledby="<?php echo esc_attr( $card_title ); ?>"
			data-quokka-setup-parent="<?php echo esc_attr( 'quokka-setup-field-' . $primary_key ); ?>"
			<?php disabled( ! $values[ $primary_key ] ); ?>>
			<?php foreach ( $card_fields as $field_key => $field ) : ?>
				<?php
				$field_label_id    = 'quokka-setup-label-' . $field_key;
				$field_description = '' !== $field['description'] ? array( 'quokka-setup-description-' . $field_key ) : array();
				?>
				<div class="quokka-setup__field">
					<label id="<?php echo esc_attr( $field_label_id ); ?>" for="<?php echo esc_attr( 'quokka-setup-field-' . $field_key ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
					<?php require __DIR__ . '/field.php'; ?>
					<?php if ( $field_description ) : ?>
						<p id="<?php echo esc_attr( $field_description[0] ); ?>"><?php echo esc_html( $field['description'] ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</fieldset>
	<?php endif; ?>
</section>
