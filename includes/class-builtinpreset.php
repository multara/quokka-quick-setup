<?php
/**
 * A fixed Lite preset.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Stores a fixed, immutable preset definition. */
final class BuiltInPreset implements PresetInterface {

	/**
	 * Set the immutable preset values.
	 *
	 * @param string $id Stable preset ID.
	 * @param string $label Display name.
	 * @param array  $values Suggested settings keyed by ID.
	 */
	public function __construct( private string $id, private string $label, private array $values ) {}

	/** Return the preset ID. */
	public function id(): string {
		return $this->id;
	}

	/** Return the localized label. */
	public function label(): string {
		return $this->label;
	}

	/** Return the typed recommendations. */
	public function values(): array {
		return $this->values;
	}
}
