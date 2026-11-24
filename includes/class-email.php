<?php
/**
 * Simple HTML e-mails (with a plain-text alternative).
 *
 * @package SellAI_Services
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds and sends the plugin's e-mails in one light, table-based layout that
 * works in common mail clients. The plain-text version is attached as AltBody.
 */
class SellAI_Svc_Email {

	/**
	 * Plain-text body for the next message (picked up in phpmailer_init).
	 *
	 * @var string
	 */
	private static $alt = '';

	/**
	 * Send an e-mail.
	 *
	 * @param string|string[] $to      Recipient(s).
	 * @param string          $subject Subject.
	 * @param array           $args    {
	 *     @type string $title   Heading.
	 *     @type string $intro   Paragraph under the heading (plain text, new lines kept).
	 *     @type array  $rows    Label => value pairs (plain text).
	 *     @type array  $blocks  List of array{title:string,text:string} (plain text).
	 *     @type array  $button  array{label:string,url:string}.
	 *     @type string $note    Small text under the button.
	 *     @type string $footer  Footer line.
	 * }
	 * @param string          $text    Plain-text version.
	 * @param string[]        $headers Extra headers (no Content-Type).
	 */
	public static function send( $to, string $subject, array $args, string $text, array $headers = array() ): bool {
		/**
		 * Filters whether the plugin sends HTML e-mails (false = plain text only).
		 *
		 * @param bool  $html Send HTML.
		 * @param array $args Message parts.
		 */
		if ( ! apply_filters( 'sellai_svc_email_html', true, $args ) ) {
			$headers[] = 'Content-Type: text/plain; charset=UTF-8';
			return wp_mail( $to, $subject, $text, $headers );
		}
		$headers[]  = 'Content-Type: text/html; charset=UTF-8';
		self::$alt  = $text;
		add_action( 'phpmailer_init', array( __CLASS__, 'set_alt_body' ) );
		try {
			$sent = wp_mail( $to, $subject, self::render( $args ), $headers );
		} finally {
			remove_action( 'phpmailer_init', array( __CLASS__, 'set_alt_body' ) );
			self::$alt = '';
			self::clear_alt_body();
		}
		return $sent;
	}

	/**
	 * Clear the plain-text version from the shared PHPMailer instance, so a later
	 * e-mail in the same request (from any plugin) does not reuse it.
	 */
	private static function clear_alt_body(): void {
		global $phpmailer;
		if ( is_object( $phpmailer ) && property_exists( $phpmailer, 'AltBody' ) ) {
			$phpmailer->AltBody = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
	}

	/**
	 * Attach the plain-text version.
	 *
	 * @param object $phpmailer PHPMailer instance.
	 */
	public static function set_alt_body( $phpmailer ): void {
		if ( '' !== self::$alt && is_object( $phpmailer ) && property_exists( $phpmailer, 'AltBody' ) ) {
			$phpmailer->AltBody = self::$alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}
	}

	/**
	 * Text with line breaks kept.
	 *
	 * @param string $text Plain text.
	 */
	private static function para( string $text ): string {
		return nl2br( esc_html( trim( $text ) ), false );
	}

	/**
	 * HTML body.
	 *
	 * @param array $args See send().
	 */
	public static function render( array $args ): string {
		$accent = sanitize_hex_color( (string) SellAI_Svc_Settings::get( 'accent_color', '#7C5CC4' ) );
		$accent = $accent ? $accent : '#7C5CC4';
		$font   = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
		$site   = trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) );
		$site   = '' !== $site ? $site : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		$html  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( (string) ( $args['title'] ?? '' ) ) . '</title></head>';
		$html .= '<body style="margin:0;padding:0;background:#f4f4f5;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f4f4f5;"><tr><td align="center" style="padding:24px 12px;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#ffffff;border-radius:10px;overflow:hidden;border-top:4px solid ' . esc_attr( $accent ) . ';font-family:' . esc_attr( $font ) . ';color:#1f2937;font-size:15px;line-height:1.55;">';
		$html .= '<tr><td style="padding:26px 28px 8px;">';
		$html .= '<div style="font-size:13px;color:#6b7280;margin-bottom:6px;">' . esc_html( $site ) . '</div>';
		if ( ! empty( $args['title'] ) ) {
			$html .= '<h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;color:#111827;">' . esc_html( (string) $args['title'] ) . '</h1>';
		}
		if ( ! empty( $args['intro'] ) ) {
			$html .= '<p style="margin:0 0 16px;">' . self::para( (string) $args['intro'] ) . '</p>';
		}
		$html .= '</td></tr>';

		if ( ! empty( $args['rows'] ) ) {
			$html .= '<tr><td style="padding:0 28px 8px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;">';
			foreach ( (array) $args['rows'] as $label => $value ) {
				if ( '' === trim( (string) $value ) ) {
					continue;
				}
				$html .= '<tr><td valign="top" style="padding:7px 12px 7px 0;border-bottom:1px solid #f0f0f1;color:#6b7280;font-size:13px;width:38%;">' . esc_html( (string) $label ) . '</td>';
				$html .= '<td valign="top" style="padding:7px 0;border-bottom:1px solid #f0f0f1;font-weight:600;word-break:break-word;">' . self::linkify( (string) $value ) . '</td></tr>';
			}
			$html .= '</table></td></tr>';
		}

		foreach ( (array) ( $args['blocks'] ?? array() ) as $block ) {
			if ( '' === trim( (string) ( $block['text'] ?? '' ) ) ) {
				continue;
			}
			$html .= '<tr><td style="padding:12px 28px 4px;">';
			if ( ! empty( $block['title'] ) ) {
				$html .= '<div style="font-size:13px;color:#6b7280;margin-bottom:6px;">' . esc_html( (string) $block['title'] ) . '</div>';
			}
			$html .= '<div style="background:#f9fafb;border-radius:8px;padding:12px 14px;">' . self::para( (string) $block['text'] ) . '</div>';
			$html .= '</td></tr>';
		}

		if ( ! empty( $args['button']['url'] ) ) {
			$html .= '<tr><td style="padding:20px 28px 4px;"><a href="' . esc_url( (string) $args['button']['url'] ) . '" style="display:inline-block;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;font-weight:600;padding:11px 20px;border-radius:8px;">' . esc_html( (string) $args['button']['label'] ) . '</a></td></tr>';
		}
		if ( ! empty( $args['note'] ) ) {
			$html .= '<tr><td style="padding:10px 28px 0;font-size:13px;color:#6b7280;">' . self::para( (string) $args['note'] ) . '</td></tr>';
		}
		$html .= '<tr><td style="padding:24px 28px 24px;"></td></tr>';
		$html .= '</table>';
		if ( ! empty( $args['footer'] ) ) {
			$html .= '<div style="max-width:560px;font-family:' . esc_attr( $font ) . ';font-size:12px;color:#9ca3af;padding:14px 8px 0;">' . self::para( (string) $args['footer'] ) . '</div>';
		}
		$html .= '</td></tr></table></body></html>';
		return $html;
	}

	/**
	 * E-mail addresses and phone numbers as links, everything else escaped.
	 *
	 * @param string $value Plain text.
	 */
	private static function linkify( string $value ): string {
		$value = trim( $value );
		if ( is_email( $value ) ) {
			return '<a href="mailto:' . esc_attr( $value ) . '" style="color:#1f2937;">' . esc_html( $value ) . '</a>';
		}
		if ( preg_match( '/^\+?[0-9 ()\-.]{6,25}$/', $value ) ) {
			return '<a href="tel:' . esc_attr( (string) preg_replace( '/[^0-9+]/', '', $value ) ) . '" style="color:#1f2937;">' . esc_html( $value ) . '</a>';
		}
		return self::para( $value );
	}
}
