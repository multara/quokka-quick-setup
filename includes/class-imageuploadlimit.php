<?php
/**
 * Image Upload Limit module.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Adjusts native WordPress scaling for eligible new uploads. */
final class ImageUploadLimit implements ModuleInterface {

	private const WIDTH = 'image_upload_max_width';

	/**
	 * New uploads handled in this request.
	 *
	 * @var array<string, true>
	 */
	private array $uploads = array();

	/** Return the module ID. */
	public function id(): string {
		return 'image_upload_limit';
	}

	/** Return localized settings metadata. */
	public function admin(): array {
		return array(
			'section'     => 'utilities',
			'label'       => __( 'Image Upload Limit', 'quokka-setup' ),
			'description' => __( 'Apply a maximum width to the full-size copy of new JPEG, static PNG and static WebP uploads when WordPress supports scaling the format. WordPress keeps the original file.', 'quokka-setup' ),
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
		add_filter( 'wp_handle_upload', array( $this, 'track_upload' ) );
		add_filter(
			'big_image_size_threshold',
			fn( int|false $threshold, array $size, string $file ): int|false => $this->scaling_threshold( $threshold, $size, $file, $width ),
			10,
			3
		);
	}

	/**
	 * Track new uploads and sideloads without changing the native upload result.
	 *
	 * @param array $upload Native upload result.
	 * @return array
	 */
	public function track_upload( array $upload ): array {
		if (
			empty( $upload['error'] ) && ! empty( $upload['file'] )
			&& in_array( $upload['type'] ?? '', array( 'image/jpeg', 'image/png', 'image/webp' ), true )
			&& current_user_can( 'upload_files' )
		) {
			$this->uploads[ $upload['file'] ] = true;
		}

		return $upload;
	}

	/**
	 * Convert the configured width to the longest-side threshold used by core.
	 *
	 * @param int|false $threshold Current WordPress threshold.
	 * @param array     $size      Original image dimensions and MIME type.
	 * @param string    $file      Original image path.
	 * @param int       $width     Maximum displayed width.
	 * @return int|false
	 */
	private function scaling_threshold( int|false $threshold, array $size, string $file, int $width ): int|false {
		if ( ! isset( $this->uploads[ $file ] ) ) {
			return $threshold;
		}

		unset( $this->uploads[ $file ] );

		$mime = $size['mime'];
		if ( ! $this->is_static( $file, $mime ) ) {
			return $threshold;
		}

		$display_width = $size[0];
		$longest_side  = max( $size[0], $size[1] );

		if ( 'image/jpeg' === $mime && $longest_side > $width && $size[0] !== $size[1] ) {
			$metadata = wp_read_image_metadata( $file );
			if ( in_array( (int) ( $metadata['orientation'] ?? 1 ), array( 5, 6, 7, 8 ), true ) ) {
				$display_width = $size[1];
			}
		}

		if ( $display_width <= $width ) {
			return $threshold;
		}

		$width_threshold = (int) floor( $longest_side * $width / $display_width );

		return $threshold > 0 ? min( $threshold, $width_threshold ) : $width_threshold;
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
