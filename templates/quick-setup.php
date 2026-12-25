<?php
/**
 * The three Quick Setup steps.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template runs in its calling render method's local scope.

$steps = array(
	1 => __( 'Select website type', 'quokka-setup' ),
	__( 'Review configuration', 'quokka-setup' ),
	__( 'Apply settings', 'quokka-setup' ),
);
?>
<ol class="quokka-setup__steps" aria-label="<?php esc_attr_e( 'Quick Setup progress', 'quokka-setup' ); ?>">
	<?php foreach ( $steps as $number => $label ) : ?>
		<li<?php echo $step === $number ? ' aria-current="step"' : ''; ?>><?php echo esc_html( $label ); ?></li>
	<?php endforeach; ?>
</ol>

<?php if ( $error ) : ?>
	<p class="quokka-setup__notice" role="alert"><?php echo esc_html( $error ); ?></p>
<?php endif; ?>

<?php if ( 1 === $step ) : ?>
	<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="quokka-setup__form">
		<input type="hidden" name="page" value="<?php echo esc_attr( AdminPage::SLUG ); ?>">
		<input type="hidden" name="section" value="quick-setup">
		<fieldset class="quokka-setup__panel quokka-setup__website-types">
			<legend><?php esc_html_e( 'Select website type', 'quokka-setup' ); ?></legend>
			<?php foreach ( $presets as $option ) : ?>
				<label><input type="radio" name="type" value="<?php echo esc_attr( $option->id() ); ?>" required> <?php echo esc_html( $option->label() ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<div class="quokka-setup__actions">
			<button type="submit" class="quokka-setup__button"><?php esc_html_e( 'Continue', 'quokka-setup' ); ?></button>
		</div>
	</form>
<?php elseif ( 2 === $step ) : ?>
	<p>
	<?php
	printf(
			/* translators: %s: Localized website type. */
		esc_html__( 'Website type: %s', 'quokka-setup' ),
		esc_html( $preset->label() )
	);
	?>
			</p>
	<p><?php esc_html_e( 'Choose which settings to apply and edit their values. Unselected settings keep their current values.', 'quokka-setup' ); ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="quokka-setup__form">
		<input type="hidden" name="action" value="<?php echo esc_attr( self::REVIEW ); ?>">
		<input type="hidden" name="type" value="<?php echo esc_attr( $preset->id() ); ?>">
		<?php wp_nonce_field( self::REVIEW ); ?>
		<?php foreach ( $groups as $group ) : ?>
			<section class="quokka-setup__panel quokka-setup__card">
				<h3><?php echo esc_html( $group['label'] ); ?></h3>
				<?php
				$safe  = array_filter( $group['fields'], static fn( $field ) => empty( $field['warning'] ) );
				$risky = array_diff_key( $group['fields'], $safe );
				?>
				<p class="quokka-setup__risk-label"><?php esc_html_e( 'Safe settings', 'quokka-setup' ); ?></p>
				<?php foreach ( $safe as $key => $field ) : ?>
					<?php
					if ( isset( $field['parent'] ) ) {
						continue;
					}

					require __DIR__ . '/quick-setup-field.php';

					$children = array_filter( $safe, static fn( $child ) => ( $child['parent'] ?? null ) === $key );
					?>
					<?php if ( $children ) : ?>
						<fieldset class="quokka-setup__widget-settings" data-quokka-wizard-parent="<?php echo esc_attr( 'quokka-wizard-' . $key ); ?>" data-quokka-wizard-current="<?php echo esc_attr( $current ? '1' : '0' ); ?>">
							<legend><?php esc_html_e( 'Dashboard widgets', 'quokka-setup' ); ?></legend>
							<p><?php esc_html_e( 'Choose which widgets to hide when Dashboard Cleanup is enabled.', 'quokka-setup' ); ?></p>
							<?php foreach ( $children as $key => $field ) : ?>
								<?php require __DIR__ . '/quick-setup-field.php'; ?>
							<?php endforeach; ?>
						</fieldset>
					<?php endif; ?>
				<?php endforeach; ?>
				<?php if ( $risky ) : ?>
					<details class="quokka-setup__notice"<?php echo array_intersect_key( $choices, $risky ) ? ' open' : ''; ?>>
						<summary><?php esc_html_e( 'Potentially disruptive settings', 'quokka-setup' ); ?></summary>
						<?php foreach ( $risky as $key => $field ) : ?>
							<?php require __DIR__ . '/quick-setup-field.php'; ?>
						<?php endforeach; ?>
					</details>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
		<div class="quokka-setup__actions">
			<button type="submit" class="quokka-setup__button"><?php esc_html_e( 'Review selected changes', 'quokka-setup' ); ?></button>
			<a href="<?php echo esc_url( AdminPage::url( 'quick-setup' ) ); ?>"><?php esc_html_e( 'Change website type', 'quokka-setup' ); ?></a>
		</div>
	</form>
<?php elseif ( isset( $state['results'] ) ) : ?>
	<div class="quokka-setup__panel">
		<?php require __DIR__ . '/quick-setup-results.php'; ?>
	</div>
	<p><a class="quokka-setup__button" href="<?php echo esc_url( AdminPage::url( 'quick-setup' ) ); ?>"><?php esc_html_e( 'Run Quick Setup again', 'quokka-setup' ); ?></a></p>
<?php else : ?>
	<section class="quokka-setup__panel">
		<h3><?php esc_html_e( 'Confirm settings', 'quokka-setup' ); ?></h3>
		<?php if ( ! $state['plan'] ) : ?>
			<p><?php esc_html_e( 'No settings selected.', 'quokka-setup' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Setting', 'quokka-setup' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Current value', 'quokka-setup' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Selected value', 'quokka-setup' ); ?></th>
				</tr></thead>
				<tbody>
					<?php foreach ( $state['plan'] as $key => $change ) : ?>
						<tr>
							<th scope="row">
								<strong><?php echo esc_html( $fields[ $key ]['label'] ); ?></strong>
								<?php if ( ! empty( $fields[ $key ]['warning'] ) && $change['before'] !== $change['after'] ) : ?>
									<p class="quokka-setup__notice"><?php echo esc_html( $fields[ $key ]['warning'] ); ?></p>
								<?php endif; ?>
							</th>
							<?php foreach ( array( 'before', 'after' ) as $column ) : ?>
								<td><?php echo esc_html( self::display_value( $change[ $column ] ) ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::APPLY ); ?>">
				<input type="hidden" name="run" value="<?php echo esc_attr( $id ); ?>">
				<?php wp_nonce_field( self::APPLY . '_' . $id ); ?>
				<p><label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e( 'I confirm the listed settings.', 'quokka-setup' ); ?></label></p>
				<button type="submit" class="quokka-setup__button"><?php esc_html_e( 'Apply selected settings', 'quokka-setup' ); ?></button>
			</form>
		<?php endif; ?>
		<?php
		$edit_url = add_query_arg(
			array(
				'run'  => $id,
				'edit' => '1',
			),
			AdminPage::url( 'quick-setup' )
		);
		?>
		<p><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Back to configuration', 'quokka-setup' ); ?></a></p>
	</section>
<?php endif; ?>
