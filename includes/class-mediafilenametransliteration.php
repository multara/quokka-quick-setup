<?php
/**
 * Transliteration of new media upload names.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Transliterates filenames before core sanitization and collision handling. */
final class MediaFilenameTransliteration implements ModuleInterface {

	/** Return the module ID. */
	public function id(): string {
		return 'media_filename_transliteration';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'urls',
			'label'       => __( 'Media Filename Transliteration', 'quokka-setup' ),
			'description' => __( 'Convert Cyrillic filenames to Latin characters on new media uploads. The file extension and existing media URLs are preserved.', 'quokka-setup' ),
		);
	}

	/**
	 * Register media upload filters.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'upload' ) );
	}

	/**
	 * Transliterate the base name of the incoming file.
	 *
	 * @param array $file Upload details.
	 * @return array
	 */
	public function upload( array $file ): array {
		if ( empty( $file['name'] ) || ! is_string( $file['name'] ) ) {
			return $file;
		}

		$name  = $file['name'];
		$dot   = strrpos( $name, '.' );
		$stem  = false === $dot ? $name : substr( $name, 0, $dot );
		$latin = Transliterator::convert( $stem, 'filename' );

		if ( $stem !== $latin ) {
			$file['name'] = ( '' === trim( $latin ) ? 'file' : $latin ) . ( false === $dot ? '' : substr( $name, $dot ) );
		}

		return $file;
	}
}
