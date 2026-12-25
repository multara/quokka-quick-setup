<?php
/**
 * Central registry for Lite and add-on modules.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Collects modules and boots the enabled subset. */
final class ModuleRegistry {

	/**
	 * Registered modules keyed by ID.
	 *
	 * @var array<string, ModuleInterface>
	 */
	private array $modules = array();

	/**
	 * Deferred configuration for the admin interface.
	 *
	 * @var array<string, callable>
	 */
	private array $admin_metadata = array();

	/**
	 * Whether registration has closed.
	 *
	 * @var bool
	 */
	private bool $closed = false;

	/**
	 * Register a module once.
	 *
	 * @param ModuleInterface $module         Module instance.
	 * @param callable|null   $admin_metadata Optional callback returning admin metadata.
	 * @return bool Whether registration succeeded.
	 */
	public function register( ModuleInterface $module, ?callable $admin_metadata = null ): bool {
		$id = $module->id();

		if ( $this->closed || ! preg_match( '/^[a-z][a-z0-9_]*$/D', $id ) || isset( $this->modules[ $id ] ) ) {
			return false;
		}

		$this->modules[ $id ] = $module;

		if ( null !== $admin_metadata ) {
			$this->admin_metadata[ $id ] = $admin_metadata;
		}

		return true;
	}

	/**
	 * Return the IDs of registered modules.
	 *
	 * @return string[]
	 */
	public function ids(): array {
		return array_keys( $this->modules );
	}

	/**
	 * Resolve metadata after WordPress has initialized the admin locale.
	 *
	 * @return array
	 */
	public function admin_metadata(): array {
		$metadata = array();

		foreach ( $this->admin_metadata as $id => $callback ) {
			$metadata[ $id ] = (array) $callback();
		}

		return $metadata;
	}

	/**
	 * Lock the registry and return the schema for its enable switches.
	 *
	 * @return array
	 */
	public function enablement_schema(): array {
		$this->closed = true;
		$schema       = array();

		foreach ( array_keys( $this->modules ) as $id ) {
			$schema[ 'module_' . $id . '_enabled' ] = array(
				'type'    => 'boolean',
				'default' => false,
			);
		}

		return $schema;
	}

	/**
	 * Register hooks only for enabled modules.
	 *
	 * @param SettingsRepository $settings Settings for the current site.
	 */
	public function register_enabled_hooks( SettingsRepository $settings ): void {
		if ( ! $this->modules ) {
			return;
		}

		$values = $settings->all();

		foreach ( $this->modules as $id => $module ) {
			if ( true === $values[ 'module_' . $id . '_enabled' ] ) {
				$module->register_hooks( $settings );
			}
		}
	}
}
