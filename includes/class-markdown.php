<?php
/**
 * Markdown helpers for text the widget renders.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * The widget renders a small Markdown subset (links, bold, lists). Data from the
 * site (names, prices, page text) that is put into a reply directly must be
 * escaped, so it cannot inject a link (same approach as Sell.AI Chatbot Pro).
 */
class SellAI_Svc_Markdown {

	/**
	 * Escape Markdown control characters.
	 *
	 * @param string $text Text.
	 */
	public static function escape( string $text ): string {
		return (string) preg_replace( '/([\\\\\[\]\*_#`])/', '\\\\$1', $text );
	}

	/**
	 * A safe link target: http(s) only, no characters that break the Markdown link.
	 *
	 * @param string $url URL.
	 */
	public static function url( string $url ): string {
		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		return str_replace( array( '(', ')', ' ' ), array( '%28', '%29', '%20' ), $url );
	}

	/**
	 * Markdown link, or the escaped label when the URL is not allowed.
	 *
	 * @param string $label Label.
	 * @param string $url   URL.
	 */
	public static function link( string $label, string $url ): string {
		$safe = self::url( $url );
		return '' === $safe ? self::escape( $label ) : '[' . self::escape( $label ) . '](' . $safe . ')';
	}
}
