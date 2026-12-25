<?php
/**
 * Quick Setup preset contract.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** A named set of recommended settings. */
interface PresetInterface {

	/** Return a stable preset ID. */
	public function id(): string;

	/** Return a display label. */
	public function label(): string;

	/** Return settings keyed by ID, using their native PHP types. */
	public function values(): array;
}
