<?php
/**
 * Typed control rendered with native inputs.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.

$field_id   = 'quokka-setup-field-' . $field_key;
$field_name = SettingsRepository::OPTION . '[values][' . $field_key . ']';
?>
<?php if ( 'boolean' === $field['type'] ) : ?>
	<input type="hidden" name="<?php echo esc_attr( $field_name ); ?>" value="0">
	<label class="quokka-setup__switch">
		<input type="checkbox" role="switch" id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $field_name ); ?>" value="1"
			aria-labelledby="<?php echo esc_attr( $field_label_id ); ?>"
			<?php if ( $field_description ) : ?>
				aria-describedby="<?php echo esc_attr( implode( ' ', $field_description ) ); ?>"
			<?php endif; ?>
			<?php checked( $values[ $field_key ] ); ?>>
		<span aria-hidden="true"></span>
	</label>
<?php else : ?>
	<input id="<?php echo esc_attr( $field_id ); ?>" name="<?php echo esc_attr( $field_name ); ?>" value="<?php echo esc_attr( (string) $values[ $field_key ] ); ?>"
		<?php if ( 'string' === $field['type'] ) : ?>
			type="text"
		<?php else : ?>
			type="number" step="<?php echo 'integer' === $field['type'] ? '1' : 'any'; ?>" required
			<?php if ( isset( $field['minimum'] ) ) : ?>
				min="<?php echo esc_attr( (string) $field['minimum'] ); ?>"
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( $field_description ) : ?>
			aria-describedby="<?php echo esc_attr( implode( ' ', $field_description ) ); ?>"
		<?php endif; ?>
	>
<?php endif; ?>
