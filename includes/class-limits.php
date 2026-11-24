<?php
/**
 * Abuse and cost limits.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Per-session and per-IP message limits, plus a site-wide daily cap on OpenAI requests.
 *
 * Counters live in transients prefixed "sellaisvc_" (not "sellai_"), so other
 * Sell.AI plugins' cleanups never touch them; losing one only resets a counter.
 * The daily cap is an option, so it cannot be bypassed by flushing transients.
 */
class SellAI_Svc_Limits {

	const DAILY_OPTION = 'sellai_svc_daily_usage';

	/**
	 * Check and count one visitor message.
	 *
	 * @param string $session_id Session.
	 * @return string|null Error for the visitor, or null when allowed.
	 */
	public static function check_visitor( string $session_id ): ?string {
		$limit_session = (int) SellAI_Svc_Settings::get( 'msg_limit_session', 0 );
		$limit_hour    = (int) SellAI_Svc_Settings::get( 'msg_limit_hour', 0 );

		if ( $limit_session > 0 ) {
			$key   = 'sellaisvc_sess_' . md5( $session_id );
			$count = (int) get_transient( $key );
			if ( $count >= $limit_session ) {
				return __( 'This conversation has reached its message limit. Please start a new one or contact us directly.', 'sell-ai-services' );
			}
			set_transient( $key, $count + 1, DAY_IN_SECONDS );
		}

		if ( $limit_hour > 0 ) {
			$key   = 'sellaisvc_ip_' . md5( self::client_ip() );
			$count = (int) get_transient( $key );
			if ( $count >= $limit_hour ) {
				return __( 'Too many messages. Please try again in a while.', 'sell-ai-services' );
			}
			set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		}

		return null;
	}

	/**
	 * Whether today's cap on OpenAI requests is reached (replies without AI do not count).
	 */
	public static function daily_limit_reached(): bool {
		$limit = (int) SellAI_Svc_Settings::get( 'daily_api_limit', 0 );
		if ( $limit <= 0 ) {
			return false;
		}
		$usage = self::daily_usage();
		return $usage['count'] >= $limit;
	}

	/**
	 * Count one OpenAI request.
	 */
	public static function count_api_request(): void {
		$usage = self::daily_usage();
		++$usage['count'];
		update_option( self::DAILY_OPTION, $usage, false );
	}

	/**
	 * Today's usage.
	 *
	 * @return array{date:string,count:int}
	 */
	public static function daily_usage(): array {
		$today = current_time( 'Y-m-d' );
		$usage = get_option( self::DAILY_OPTION, array() );
		if ( ! is_array( $usage ) || ( $usage['date'] ?? '' ) !== $today ) {
			return array( 'date' => $today, 'count' => 0 );
		}
		return array( 'date' => $today, 'count' => (int) $usage['count'] );
	}

	/**
	 * Client IP for rate limiting. Only REMOTE_ADDR is trusted; sites behind a
	 * trusted proxy or CDN can override it with the 'sellai_svc_client_ip' filter.
	 */
	public static function client_ip(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- IP addresses contain no slashes.
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip     = filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';

		/**
		 * Filters the client IP used for rate limiting.
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'sellai_svc_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}
}
