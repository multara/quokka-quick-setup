<?php
/**
 * General Settings form.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.

$inputs = array(
	'blogname'        => __( 'Site title', 'quokka-setup' ),
	'blogdescription' => __( 'Tagline', 'quokka-setup' ),
	'date_format'     => __( 'Date format', 'quokka-setup' ),
	'time_format'     => __( 'Time format', 'quokka-setup' ),
);
?>
<section class="quokka-setup__panel quokka-setup__tool-panel" id="quokka-setup-general" aria-labelledby="quokka-setup-general-title">
	<h3 id="quokka-setup-general-title"><?php esc_html_e( 'Site settings', 'quokka-setup' ); ?></h3>
	<?php if ( 'saved' === $status ) : ?>
		<p role="status"><?php esc_html_e( 'Site settings saved.', 'quokka-setup' ); ?></p>
	<?php elseif ( 'invalid' === $status ) : ?>
		<p class="quokka-setup__notice" role="alert"><?php esc_html_e( 'Use a valid timezone, date and time formats, and an installed language. The submitted settings were not saved.', 'quokka-setup' ); ?></p>
	<?php elseif ( 'error' === $status ) : ?>
		<p class="quokka-setup__notice" role="alert"><?php esc_html_e( 'Some settings could not be saved. Review the current values before trying again.', 'quokka-setup' ); ?></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( GeneralSettings::ACTION ); ?>">
		<?php wp_nonce_field( GeneralSettings::ACTION ); ?>
		<?php foreach ( $inputs as $key => $label ) : ?>
			<p class="quokka-setup__field">
				<label for="<?php echo esc_attr( 'quokka-setup-general-' . $key ); ?>"><?php echo esc_html( $label ); ?></label>
				<input type="text" id="<?php echo esc_attr( 'quokka-setup-general-' . $key ); ?>" name="<?php echo esc_attr( 'quokka_setup_' . $key ); ?>"
					value="<?php echo esc_attr( get_option( $key ) ); ?>">
			</p>
		<?php endforeach; ?>
		<p class="quokka-setup__field">
			<label for="quokka-setup-general-timezone"><?php esc_html_e( 'Timezone', 'quokka-setup' ); ?></label>
			<select id="quokka-setup-general-timezone" name="quokka_setup_timezone_string">
				<?php echo wp_timezone_choice( $timezone, get_user_locale() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native WordPress timezone options. ?>
			</select>
		</p>
		<p class="quokka-setup__field">
			<label for="quokka-setup-general-language"><?php esc_html_e( 'Site language', 'quokka-setup' ); ?></label>
			<?php
			wp_dropdown_languages(
				array(
					'id'                          => 'quokka-setup-general-language',
					'name'                        => 'quokka_setup_WPLANG',
					'selected'                    => get_locale(),
					'languages'                   => $languages,
					'translations'                => array_fill_keys( $languages, null ) + array( 'en_US' => null ),
					'show_available_translations' => false,
				)
			);
			?>
		</p>
		<button type="submit" class="quokka-setup__button"><?php esc_html_e( 'Save site settings', 'quokka-setup' ); ?></button>
	</form>
</section>
