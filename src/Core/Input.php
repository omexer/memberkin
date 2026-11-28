<?php
/**
 * Sanitised access to request data.
 *
 * @package Memberkin
 */

namespace Memberkin\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Reads values from $_POST / $_GET and returns them sanitised for their type, so raw request data is never passed on.
 *
 * Nonces and capabilities are checked by the callers before they read anything that changes data.
 */
final class Input {

	public const TEXT     = 'text';
	public const TEXTAREA = 'textarea';
	public const HTML     = 'html';
	public const URL      = 'url';
	public const KEY      = 'key';
	public const INT      = 'int';
	public const EMAIL    = 'email';
	public const BOOL     = 'bool';
	/**
	 * Passwords are read as typed: any character is valid in a password (as in WordPress core). Never stored or output.
	 */
	public const PASSWORD = 'password';

	/**
	 * A sanitised value from $_POST.
	 *
	 * @param string|string[] $path    Field name, or path into a nested field (e.g. array( 'meta', 'roles' )).
	 * @param string          $type    One of the class constants.
	 * @param mixed           $fallback Returned when the field was not submitted.
	 */
	public static function post( string|array $path, string $type = self::TEXT, mixed $fallback = null ): mixed {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce.
		return self::read( $_POST, (array) $path, $type, $fallback );
	}

	/**
	 * A sanitised value from $_GET.
	 *
	 * @param string|string[] $path    Field name or path.
	 * @param string          $type    One of the class constants.
	 * @param mixed           $fallback Returned when the field is missing.
	 */
	public static function get( string|array $path, string $type = self::TEXT, mixed $fallback = null ): mixed {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, or the caller verifies the nonce.
		return self::read( $_GET, (array) $path, $type, $fallback );
	}

	/**
	 * Whether a $_POST field was submitted.
	 *
	 * @param string|string[] $path Field name or path.
	 */
	public static function has_post( string|array $path ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only.
		return null !== self::dig( $_POST, (array) $path );
	}

	/**
	 * Every submitted $_POST field, sanitised as plain text (line breaks kept), for code that reads keys it does not
	 * know in advance (add-on fields). Fields listed in $passwords are kept as typed; everything else is sanitised.
	 *
	 * @param string[] $passwords Top-level field names that hold passwords.
	 * @param string[] $exclude   Top-level field names to leave out (nonces, internal fields).
	 * @return array<string, mixed>
	 */
	public static function all_post( array $passwords = array(), array $exclude = array( '_wpnonce', '_wp_http_referer', '_memberkin_nonce', 'action' ) ): array {
		$out = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- callers verify the nonce.
		foreach ( array_keys( $_POST ) as $key ) {
			$key = (string) $key;
			if ( in_array( $key, $exclude, true ) || sanitize_text_field( $key ) !== $key ) {
				continue;
			}
			$out[ $key ] = self::post( $key, in_array( $key, $passwords, true ) ? self::PASSWORD : self::TEXTAREA );
		}
		return $out;
	}

	/**
	 * Sanitises an already unslashed value by type (arrays are sanitised deeply).
	 *
	 * @param mixed  $value Value.
	 * @param string $type  One of the class constants.
	 */
	public static function sanitize( mixed $value, string $type ): mixed {
		if ( is_object( $value ) ) {
			return null;
		}
		switch ( $type ) {
			case self::PASSWORD:
				return is_scalar( $value ) ? (string) $value : '';
			case self::BOOL:
				return is_array( $value ) ? array_map( 'rest_sanitize_boolean', $value ) : rest_sanitize_boolean( $value );
			case self::INT:
				return map_deep( $value, static fn( $v ) => (int) $v );
			case self::KEY:
				return map_deep( $value, 'sanitize_key' );
			case self::EMAIL:
				return map_deep( $value, 'sanitize_email' );
			case self::URL:
				return map_deep( $value, 'esc_url_raw' );
			case self::HTML:
				return map_deep( $value, 'wp_kses_post' );
			case self::TEXTAREA:
				return map_deep( $value, 'sanitize_textarea_field' );
			default:
				return map_deep( $value, 'sanitize_text_field' );
		}
	}

	/**
	 * Reads, unslashes and sanitises a value from a request array.
	 *
	 * @param array  $source   $_POST or $_GET.
	 * @param array  $path     Path.
	 * @param string $type     Type.
	 * @param mixed  $fallback Fallback.
	 */
	private static function read( array $source, array $path, string $type, mixed $fallback ): mixed {
		$value = self::dig( $source, $path );
		if ( null === $value ) {
			return $fallback;
		}
		return self::sanitize( wp_unslash( $value ), $type );
	}

	/**
	 * Value at a path, or null.
	 *
	 * @param array $source Source.
	 * @param array $path   Path.
	 */
	private static function dig( array $source, array $path ): mixed {
		$value = $source;
		foreach ( $path as $segment ) {
			if ( ! is_array( $value ) || ! array_key_exists( (string) $segment, $value ) ) {
				return null;
			}
			$value = $value[ (string) $segment ];
		}
		return $value;
	}
}
