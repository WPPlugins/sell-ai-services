<?php
/**
 * Visitor chat session (cookie with a random UUID).
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the visitor's chat session ID.
 */
class SellAI_Svc_Session {

	const COOKIE      = 'sellaisvc_session';
	const COOKIE_DAYS = 7;

	/** @var string|null */
	private static $session_id = null;

	/**
	 * Session ID for this request. Must be called before any output, so a new
	 * cookie can still be sent.
	 */
	public static function get_id(): string {
		if ( null !== self::$session_id ) {
			return self::$session_id;
		}
		$id = self::cookie_id();
		if ( '' === $id ) {
			$id = wp_generate_uuid4();
			if ( ! headers_sent() ) {
				setcookie( self::COOKIE, $id, time() + DAY_IN_SECONDS * self::COOKIE_DAYS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
		}
		self::$session_id = $id;
		return $id;
	}

	/**
	 * Session ID from the cookie, or '' when absent or not a UUID.
	 */
	public static function cookie_id(): string {
		if ( ! isset( $_COOKIE[ self::COOKIE ] ) ) {
			return '';
		}
		$raw = sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) );
		return ( strlen( $raw ) <= 64 && wp_is_uuid( $raw ) ) ? $raw : '';
	}

	/**
	 * Start a new conversation: forget the current session ID.
	 */
	public static function reset(): string {
		self::$session_id = wp_generate_uuid4();
		if ( ! headers_sent() ) {
			setcookie( self::COOKIE, self::$session_id, time() + DAY_IN_SECONDS * self::COOKIE_DAYS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
		}
		return self::$session_id;
	}
}
