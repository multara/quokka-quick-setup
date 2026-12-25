<?php
/**
 * Image Upload Limit module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Resizes eligible images before WordPress creates attachment metadata. */
final class ImageUploadLimit implements ModuleInterface {

	private const WIDTH = 'image_upload_max_width';

	/** Return the module ID. */
	public function id(): string {
		return 'image_upload_limit';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'utilities',
			'label'       => __( 'Image Upload Limit', 'quokka-setup' ),
			'description' => __( 'Resize new JPEG, static PNG and static WebP uploads to a maximum width while keeping their proportions. Existing files, animations and other formats are kept as they are.', 'quokka-setup' ),
			'fields'      => array(
				self::WIDTH => array(
					'label' => __( 'Maximum width in pixels', 'quokka-setup' ),
				),
			),
		);
	}

	/** Return the maximum width schema. */
	public static function schema(): array {
		return array(
			self::WIDTH => array(
				'type'    => 'integer',
				'default' => 1920,
				'minimum' => 1,
			),
		);
	}

	/**
	 * Apply the width limit to native uploads and sideloads.
	 *
	 * @param SettingsRepository $settings Shared settings.
	 */
	public function register_hooks( SettingsRepository $settings ): void {
		$width = $settings->all()[ self::WIDTH ];
		add_filter(
			'wp_handle_upload',
			fn( array $upload ): array => current_user_can( 'upload_files' ) ? $this->resize( $upload, $width ) : $upload
		);
	}

	/**
	 * Resize a newly uploaded file, retaining the pathname chosen by WordPress.
	 *
	 * @param array $upload Native upload result.
	 * @param int   $width  Maximum width.
	 * @return array
	 */
	public function resize( array $upload, int $width ): array {
		$file = $upload['file'] ?? '';
		$mime = $upload['type'] ?? '';

		if ( ! empty( $upload['error'] ) || ! $file || $width < 1 || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return $upload;
		}

		$size = wp_getimagesize( $file );

		if ( ! $size || $size['mime'] !== $mime || ! $this->is_static( $file, $mime ) || ! wp_image_editor_supports( array( 'mime_type' => $mime ) ) ) {
			return $upload;
		}

		$rotate = false;
		if ( 'image/jpeg' === $mime ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$metadata = wp_read_image_metadata( $file );
			$rotate   = (int) ( $metadata['orientation'] ?? 1 ) > 1;
		}

		if ( ( $rotate ? max( $size[0], $size[1] ) : $size[0] ) <= $width ) {
			return $upload;
		}

		$editor = wp_get_image_editor( $file, array( 'mime_type' => $mime ) );

		if ( is_wp_error( $editor ) || ( $rotate && is_wp_error( $editor->maybe_exif_rotate() ) ) ) {
			return $this->upload_error( $file );
		}

		$dimensions = $editor->get_size();
		if ( $dimensions['width'] <= $width ) {
			return $upload;
		}
		if ( is_wp_error( $editor->resize( $width, null ) ) ) {
			return $this->upload_error( $file );
		}

		$temp = wp_tempnam( basename( $file ), dirname( $file ) );
		if ( ! $temp ) {
			return $this->upload_error( $file );
		}

		$saved = $editor->save( $temp, $mime );
		$path  = ! is_wp_error( $saved ) ? $saved['path'] : '';
		$mode  = fileperms( $file );

		if ( $path && $mode ) {
			chmod( $path, $mode & 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Preserve the native upload permissions before atomic replacement.
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Replace the new upload atomically within its local directory.
		$done = $path && $saved['mime-type'] === $mime && $saved['width'] <= $width && rename( $path, $file );

		foreach ( array_unique( array( $temp, $path ) ) as $temporary ) {
			if ( $temporary && $file !== $temporary && is_file( $temporary ) ) {
				wp_delete_file( $temporary );
			}
		}

		return $done ? $upload : $this->upload_error( $file );
	}

	/**
	 * Return a native upload error and discard only the failed new upload.
	 *
	 * @param string $file Newly uploaded pathname.
	 * @return array
	 */
	private function upload_error( string $file ): array {
		wp_delete_file( $file );

		return array( 'error' => __( 'This upload could not be resized to the configured maximum width.', 'quokka-setup' ) );
	}

	/**
	 * Skip animated WebP and APNG files before opening them in an image editor.
	 *
	 * @param string $file Uploaded local file.
	 * @param string $mime Confirmed MIME type.
	 * @return bool
	 */
	private function is_static( string $file, string $mime ): bool {
		if ( 'image/jpeg' === $mime ) {
			return true;
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions -- Native binary readers inspect headers without decoding or loading a whole upload.
		$stream = fopen( $file, 'rb' );
		if ( ! $stream ) {
			return false;
		}

		try {
			if ( 'image/webp' === $mime ) {
				$header = fread( $stream, 21 );
				if ( false === $header ) {
					return false;
				}

				$chunk = substr( $header, 12, 4 );
				return in_array( $chunk, array( 'VP8 ', 'VP8L' ), true )
					|| ( strlen( $header ) === 21 && 'VP8X' === $chunk && 0 === ( ord( $header[20] ) & 2 ) );
			}

			fseek( $stream, 8 );
			while ( ! feof( $stream ) ) {
				$header = fread( $stream, 8 );
				if ( false === $header || strlen( $header ) !== 8 ) {
					break;
				}
				$chunk = substr( $header, 4 );
				if ( 'IDAT' === $chunk ) {
					return true;
				}
				if ( 'acTL' === $chunk || 'IEND' === $chunk || 0 !== fseek( $stream, unpack( 'Nlength', $header )['length'] + 4, SEEK_CUR ) ) {
					break;
				}
			}
			return false;
		} finally {
			fclose( $stream );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
	}
}
