<?php
/**
 * Contract for Quick Setup modules.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** A module attaches its WordPress hooks when enabled for the current site. */
interface ModuleInterface {

	/**
	 * Return a stable, unique ID using lowercase letters, digits and underscores.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Register hooks for the current request.
	 *
	 * @param SettingsRepository $settings The shared settings repository.
	 */
	public function register_hooks( SettingsRepository $settings ): void;
}
