<?php
/**
 * Sanitization utilities.
 *
 * Thin wrappers around WordPress sanitize functions with strict types.
 *
 * @package Mudrava\AdminTweaks\Core
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Core;

final class Sanitize {

	public static function text( mixed $value ): string {
		return sanitize_text_field( self::stringValue( $value ) );
	}

	public static function textarea( mixed $value ): string {
		return sanitize_textarea_field( self::stringValue( $value ) );
	}

	public static function email( mixed $value ): string {
		return sanitize_email( self::stringValue( $value ) );
	}

	public static function int( mixed $value ): int {
		if ( ! is_scalar( $value ) && ! $value instanceof \Stringable ) {
			return 0;
		}

		return absint( self::stringValue( $value ) );
	}

	public static function bool( mixed $value ): bool {
		if ( ! is_scalar( $value ) && ! $value instanceof \Stringable ) {
			return false;
		}

		return filter_var( self::stringValue( $value ), FILTER_VALIDATE_BOOLEAN );
	}

	public static function slug( mixed $value ): string {
		return sanitize_title( self::stringValue( $value ) );
	}

	public static function url( mixed $value ): string {
		return esc_url_raw( self::stringValue( $value ) );
	}

	public static function html( mixed $value ): string {
		return wp_kses_post( self::stringValue( $value ) );
	}

	public static function key( mixed $value ): string {
		return sanitize_key( self::stringValue( $value ) );
	}

	public static function fileName( mixed $value ): string {
		return sanitize_file_name( self::stringValue( $value ) );
	}

	/**
	 * Sanitize an array of strings.
	 *
	 * Invalid nested values are skipped instead of being converted with a warning.
	 *
	 * @param mixed $value The input value.
	 * @return list<string>
	 */
	public static function stringArray( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}

		$strings = [];
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) && ! $item instanceof \Stringable ) {
				continue;
			}
			$strings[] = self::text( $item );
		}

		return $strings;
	}

	/**
	 * Convert only values that have a meaningful string representation.
	 */
	private static function stringValue( mixed $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		if ( $value instanceof \Stringable ) {
			return (string) $value;
		}

		return '';
	}
}
