<?php
/**
 * An editable setting in Quick Setup.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.

$current     = $this->setup->current( $key, $field );
$recommended = $preset->values()[ $key ] ?? null;
$selected    = isset( $choices[ $key ] ) || array_key_exists( $key, $defaults );
$value       = $choices[ $key ]['after'] ?? $defaults[ $key ] ?? $current;
?>
<div class="quokka-setup__wizard-field">
	<label for="quokka-wizard-<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $field['label'] ); ?></strong></label>
	<?php if ( ! empty( $field['description'] ) ) : ?>
		<p><?php echo esc_html( $field['description'] ); ?></p>
	<?php endif; ?>
	<?php if ( ! empty( $field['warning'] ) ) : ?>
		<p><?php echo esc_html( $field['warning'] ); ?></p>
	<?php endif; ?>
	<p class="quokka-setup__wizard-values">
		<span class="quokka-setup__wizard-value">
			<?php
			printf(
				/* translators: %s: Current setting value. */
				esc_html__( 'Current: %s', 'quokka-setup' ),
				esc_html( self::display_value( $current ) )
			);
			?>
		</span>
		<?php if ( null !== $recommended ) : ?>
			<span class="quokka-setup__wizard-value quokka-setup__wizard-value--recommended">
				<?php
				printf(
					/* translators: %s: Recommended setting value. */
					esc_html__( 'Recommended: %s', 'quokka-setup' ),
					esc_html( self::display_value( $recommended ) )
				);
				?>
			</span>
		<?php endif; ?>
	</p>
	<div class="quokka-setup__actions">
		<?php if ( 'boolean' === $field['type'] ) : ?>
			<select id="quokka-wizard-<?php echo esc_attr( $key ); ?>" name="toggles[<?php echo esc_attr( $key ); ?>]">
				<option value="keep" <?php selected( $selected, false ); ?>><?php esc_html_e( 'Keep current setting', 'quokka-setup' ); ?></option>
				<option value="1" <?php selected( $selected && true === $value ); ?>><?php esc_html_e( 'Enable', 'quokka-setup' ); ?></option>
				<option value="0" <?php selected( $selected && false === $value ); ?>><?php esc_html_e( 'Disable', 'quokka-setup' ); ?></option>
			</select>
		<?php else : ?>
			<input type="text" class="regular-text" id="quokka-wizard-<?php echo esc_attr( $key ); ?>" name="values[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>">
			<label>
				<input type="checkbox" name="selected[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $selected ); ?>>
				<?php
				printf(
					/* translators: %s: Name of the setting to apply. */
					esc_html__( 'Apply %s', 'quokka-setup' ),
					esc_html( $field['label'] )
				);
				?>
			</label>
		<?php endif; ?>
	</div>
</div>
