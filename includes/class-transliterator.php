<?php
/**
 * Shared Cyrillic transliteration tables.
 *
 * @package QuokkaSetup
 */

namespace Quokka\Setup;

defined( 'ABSPATH' ) || exit;

/** Transliterates Cyrillic while leaving unrelated characters to WordPress. */
final class Transliterator {

	private const COMMON = array(
		'а' => 'a',
		'б' => 'b',
		'в' => 'v',
		'г' => 'g',
		'д' => 'd',
		'е' => 'e',
		'ё' => 'yo',
		'ж' => 'zh',
		'з' => 'z',
		'и' => 'i',
		'й' => 'y',
		'к' => 'k',
		'л' => 'l',
		'м' => 'm',
		'н' => 'n',
		'о' => 'o',
		'п' => 'p',
		'р' => 'r',
		'с' => 's',
		'т' => 't',
		'у' => 'u',
		'ф' => 'f',
		'х' => 'kh',
		'ц' => 'ts',
		'ч' => 'ch',
		'ш' => 'sh',
		'щ' => 'shch',
		'ъ' => '',
		'ы' => 'y',
		'ь' => '',
		'э' => 'e',
		'ю' => 'yu',
		'я' => 'ya',
		'ґ' => 'g',
		'є' => 'ye',
		'і' => 'i',
		'ї' => 'yi',
		'ў' => 'u',
		'ђ' => 'dj',
		'ј' => 'j',
		'љ' => 'lj',
		'њ' => 'nj',
		'ћ' => 'c',
		'џ' => 'dz',
		'ѓ' => 'gj',
		'ќ' => 'kj',
		'ѕ' => 'dz',
		'ә' => 'a',
		'ғ' => 'gh',
		'қ' => 'q',
		'ң' => 'ng',
		'ө' => 'o',
		'ұ' => 'u',
		'ү' => 'u',
		'һ' => 'h',
		'ҷ' => 'j',
		'ҳ' => 'h',
		'ӣ' => 'i',
		'ӯ' => 'u',
	);

	private const UKRAINIAN = array(
		'г'  => 'h',
		'ґ'  => 'g',
		'є'  => 'ie',
		'и'  => 'y',
		'і'  => 'i',
		'ї'  => 'i',
		'й'  => 'i',
		'ю'  => 'iu',
		'я'  => 'ia',
		'зг' => 'zgh',
	);

	private const UKRAINIAN_INITIAL = array(
		'є' => 'ye',
		'ї' => 'yi',
		'й' => 'y',
		'ю' => 'yu',
		'я' => 'ya',
	);

	/**
	 * Transliterate input using the site language and language-specific letters.
	 *
	 * @param string $text    Original text.
	 * @param string $context Usage context, slug or filename.
	 * @return string
	 */
	public static function convert( string $text, string $context ): string {
		if ( ! preg_match( '/\p{Cyrillic}/u', $text ) ) {
			return $text;
		}

		$locale    = get_locale();
		$language  = strtolower( strtok( $locale, '_-' ) );
		$ukrainian = 'uk' === $language || ( preg_match( '/[ґєії]/iu', $text ) && ! preg_match( '/[ёъыэ]/iu', $text ) );
		$tables    = array(
			'common'    => self::COMMON,
			'ukrainian' => array_replace( self::COMMON, self::UKRAINIAN ),
			'initial'   => self::UKRAINIAN_INITIAL,
			'bg'        => array_replace(
				self::COMMON,
				array(
					'ъ' => 'a',
					'щ' => 'sht',
					'х' => 'h',
				)
			),
			'be'        => array_replace(
				self::COMMON,
				array(
					'г' => 'h',
					'ў' => 'u',
				)
			),
		);

		/**
		 * Extend or override transliteration tables.
		 *
		 * @param array  $tables  Maps keyed by language or table name.
		 * @param string $locale  Site locale.
		 * @param string $context Usage context.
		 */
		$tables = apply_filters( 'quokka_setup_transliteration_tables', $tables, $locale, $context );
		$map    = self::with_uppercase( $tables[ $ukrainian ? 'ukrainian' : $language ] ?? $tables['common'] );

		if ( $ukrainian ) {
			$initial = self::with_uppercase( $tables['initial'] );
			// An apostrophe within a word does not start a new word.
			$text = preg_replace_callback(
				'/\p{Cyrillic}+(?:[’ʼ\x27]\p{Cyrillic}+)*/u',
				static function ( array $parts ) use ( $initial, $map ): string {
					$word  = str_replace( array( '’', 'ʼ', "'" ), '', $parts[0] );
					$first = mb_substr( $word, 0, 1, 'UTF-8' );

					return isset( $initial[ $first ] ) ? $initial[ $first ] . strtr( mb_substr( $word, 1, null, 'UTF-8' ), $map ) : strtr( $word, $map );
				},
				$text
			);
		}

		return strtr( $text, $map );
	}

	/**
	 * Add title-case forms for uppercase Cyrillic letters.
	 *
	 * @param array $map Transliteration map.
	 * @return array
	 */
	private static function with_uppercase( array $map ): array {
		$upper = array_combine(
			preg_split( '//u', 'абвгдеёжзийклмнопрстуфхцчшщъыьэюяґєіїўђјљњћџѓќѕәғқңөұүһҷҳӣӯ', -1, PREG_SPLIT_NO_EMPTY ),
			preg_split( '//u', 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯҐЄІЇЎЂЈЉЊЋЏЃЌЅӘҒҚҢӨҰҮҺҶҲӢӮ', -1, PREG_SPLIT_NO_EMPTY )
		);

		foreach ( $map as $letter => $latin ) {
			$uppercase         = strtr( $letter, $upper );
			$map[ $uppercase ] = $map[ $uppercase ] ?? ucfirst( $latin );

			if ( mb_strlen( $letter, 'UTF-8' ) > 1 ) {
				$titlecase         = strtr( mb_substr( $letter, 0, 1, 'UTF-8' ), $upper ) . mb_substr( $letter, 1, null, 'UTF-8' );
				$map[ $titlecase ] = $map[ $titlecase ] ?? ucfirst( $latin );
			}
		}

		return $map;
	}
}
