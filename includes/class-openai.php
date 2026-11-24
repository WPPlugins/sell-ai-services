<?php
/**
 * OpenAI Chat Completions client (ported from Sell.AI Chatbot 1.5.3).
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the OpenAI API through the WordPress HTTP layer.
 */
class SellAI_Svc_OpenAI {

	const API_ENDPOINT = 'https://api.openai.com/v1/chat/completions';

	/** Max characters of conversation history sent with each request. */
	const HISTORY_CHAR_BUDGET = 30000;

	/** Option holding the last API error, shown to admins only. */
	const LAST_ERROR_OPTION = 'sellai_svc_last_api_error';

	/**
	 * Non-streaming chat.
	 *
	 * @param array  $messages [ [ role, content ], ... ].
	 * @param string $system   System prompt.
	 * @param array  $args     Optional: api_key, model, max_tokens, temperature, timeout.
	 * @return array{content:string,tokens:int,error:?string,status:int}
	 */
	public static function chat( array $messages, string $system = '', array $args = array() ): array {
		$api_key = isset( $args['api_key'] ) && '' !== $args['api_key'] ? (string) $args['api_key'] : (string) SellAI_Svc_Settings::get( 'openai_api_key', '' );
		if ( '' === $api_key ) {
			return array( 'content' => '', 'tokens' => 0, 'error' => 'OpenAI API key is not configured.', 'status' => 0 );
		}

		$response = wp_remote_post(
			self::API_ENDPOINT,
			array(
				'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 45,
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( self::build_payload( $messages, $system, false, $args ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 'content' => '', 'tokens' => 0, 'error' => $response->get_error_message(), 'status' => 0 );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $status ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : 'Unknown API error (HTTP ' . $status . ')';
			return array( 'content' => '', 'tokens' => 0, 'error' => $msg, 'status' => $status );
		}

		return array(
			'content' => (string) ( $data['choices'][0]['message']['content'] ?? '' ),
			'tokens'  => (int) ( $data['usage']['total_tokens'] ?? 0 ),
			'error'   => null,
			'status'  => 200,
		);
	}

	/**
	 * Non-streaming chat with retries on 429 and 5xx (never on 400/401).
	 *
	 * @param array  $messages    Messages.
	 * @param string $system      System prompt.
	 * @param array  $args        See chat().
	 * @param int    $max_retries Retries after the first attempt.
	 */
	public static function chat_with_retry( array $messages, string $system = '', array $args = array(), int $max_retries = 2 ): array {
		$result = array();
		for ( $attempt = 0; $attempt <= $max_retries; $attempt++ ) {
			if ( $attempt > 0 ) {
				sleep( (int) pow( 2, $attempt ) );
			}
			$result = self::chat( $messages, $system, $args );
			if ( null === $result['error'] ) {
				return $result;
			}
			$status = (int) $result['status'];
			if ( 0 !== $status && 429 !== $status && $status < 500 ) {
				break;
			}
			if ( 0 === $status && false !== strpos( $result['error'], 'API key' ) ) {
				break;
			}
		}
		return $result;
	}

	/**
	 * Streaming chat. Each text delta is passed to $on_delta as it arrives.
	 *
	 * The caller sends the SSE headers and forwards the deltas to the browser.
	 *
	 * @param array    $messages Messages.
	 * @param string   $system   System prompt.
	 * @param callable $on_delta function( string $delta ): void.
	 * @return array{content:string,tokens:int,error:?string,status:int}
	 */
	public static function chat_stream( array $messages, string $system, callable $on_delta ): array {
		$api_key = (string) SellAI_Svc_Settings::get( 'openai_api_key', '' );
		if ( '' === $api_key ) {
			return array( 'content' => '', 'tokens' => 0, 'error' => 'OpenAI API key is not configured.', 'status' => 0 );
		}

		$accumulated  = '';
		$line_buf     = '';
		$usage_tokens = 0;
		$error_body   = '';

		// The WP HTTP API does not expose CURLOPT_WRITEFUNCTION, so the cURL handle is
		// customised through the 'http_api_curl' action and we stay in the WP HTTP layer.
		$write_cb = function ( $curl, $chunk ) use ( &$accumulated, &$line_buf, &$usage_tokens, &$error_body, $on_delta ) {
			// Non-200 responses carry a JSON error body, not SSE: keep it, never forward it.
			if ( 200 !== (int) curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_getinfo
				if ( strlen( $error_body ) < 8192 ) {
					$error_body .= $chunk;
				}
				return strlen( $chunk );
			}

			$line_buf .= $chunk;
			$lines     = explode( "\n", $line_buf );
			$line_buf  = array_pop( $lines );

			foreach ( $lines as $line ) {
				$line = trim( $line );
				if ( '' === $line || 'data: [DONE]' === $line || 0 !== strpos( $line, 'data: ' ) ) {
					continue;
				}
				$obj = json_decode( substr( $line, 6 ), true );
				if ( ! is_array( $obj ) ) {
					continue;
				}
				if ( isset( $obj['usage']['total_tokens'] ) ) {
					$usage_tokens = (int) $obj['usage']['total_tokens'];
				}
				$delta = $obj['choices'][0]['delta']['content'] ?? null;
				if ( null === $delta || '' === $delta ) {
					continue;
				}
				$accumulated .= $delta;
				$on_delta( (string) $delta );
			}
			return strlen( $chunk );
		};

		$curl_setup = function ( $handle ) use ( $write_cb ) {
			curl_setopt( $handle, CURLOPT_RETURNTRANSFER, false ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
			curl_setopt( $handle, CURLOPT_WRITEFUNCTION, $write_cb ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
		};
		add_action( 'http_api_curl', $curl_setup );

		$response = wp_remote_post(
			self::API_ENDPOINT,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type'  => 'application/json',
					'Accept'        => 'text/event-stream',
				),
				'body'    => wp_json_encode( self::build_payload( $messages, $system, true ) ),
				'timeout' => 90,
			)
		);

		remove_action( 'http_api_curl', $curl_setup );

		if ( is_wp_error( $response ) ) {
			// A transfer cut after some text still returns what arrived.
			if ( '' !== $accumulated ) {
				return array( 'content' => $accumulated, 'tokens' => (int) ( mb_strlen( $accumulated ) / 4 ), 'error' => null, 'status' => 200 );
			}
			return array( 'content' => '', 'tokens' => 0, 'error' => $response->get_error_message(), 'status' => 0 );
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$data = json_decode( $error_body, true );
			$err  = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : 'Unknown API error (HTTP ' . $status . ')';
			return array( 'content' => '', 'tokens' => 0, 'error' => $err, 'status' => $status );
		}

		return array(
			'content' => $accumulated,
			'tokens'  => $usage_tokens ? $usage_tokens : (int) ( mb_strlen( $accumulated ) / 4 ),
			'error'   => null,
			'status'  => 200,
		);
	}

	/**
	 * Record an API failure for the admin (visitors only see a generic message).
	 *
	 * @param string $message Error.
	 * @param int    $status  HTTP status.
	 */
	public static function log_api_error( string $message, int $status = 0 ): void {
		update_option(
			self::LAST_ERROR_OPTION,
			array(
				'message' => mb_substr( sanitize_text_field( $message ), 0, 500 ),
				'status'  => $status,
				'time'    => time(),
			),
			false
		);
	}

	/**
	 * GPT-5 and o-series "reasoning" models: max_completion_tokens instead of
	 * max_tokens, default temperature only, reasoning_effort hint. Without this the
	 * reasoning tokens eat the answer budget and the reply comes back empty.
	 *
	 * @param string $model Model ID.
	 */
	public static function is_reasoning_model( string $model ): bool {
		return 0 === strpos( $model, 'gpt-5' ) || (bool) preg_match( '/^o[0-9]/', $model );
	}

	/**
	 * Build the request body.
	 *
	 * @param array  $messages Messages.
	 * @param string $system   System prompt.
	 * @param bool   $stream   Streaming.
	 * @param array  $args     Optional overrides: model, max_tokens, temperature.
	 */
	public static function build_payload( array $messages, string $system, bool $stream, array $args = array() ): array {
		$model       = isset( $args['model'] ) ? (string) $args['model'] : (string) SellAI_Svc_Settings::get( 'openai_model', 'gpt-5-mini' );
		$max_tokens  = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : (int) SellAI_Svc_Settings::get( 'max_tokens', 600 );
		$temperature = isset( $args['temperature'] ) ? (float) $args['temperature'] : (float) SellAI_Svc_Settings::get( 'temperature', 0.5 );
		$max_tokens  = max( 50, $max_tokens );

		// Keep only the most recent messages that fit in the history budget.
		$used    = 0;
		$trimmed = array();
		foreach ( array_reverse( $messages ) as $m ) {
			$len = mb_strlen( (string) $m['content'] );
			if ( $used + $len > self::HISTORY_CHAR_BUDGET ) {
				break;
			}
			$used += $len;
			array_unshift( $trimmed, $m );
		}
		if ( empty( $trimmed ) && ! empty( $messages ) ) {
			$last            = end( $messages );
			$last['content'] = mb_substr( (string) $last['content'], 0, self::HISTORY_CHAR_BUDGET );
			$trimmed         = array( $last );
		}

		$payload_messages = array();
		if ( '' !== $system ) {
			$payload_messages[] = array( 'role' => 'system', 'content' => $system );
		}
		foreach ( $trimmed as $m ) {
			$role               = in_array( $m['role'], array( 'user', 'assistant', 'system' ), true ) ? $m['role'] : 'user';
			$payload_messages[] = array( 'role' => $role, 'content' => wp_strip_all_tags( (string) $m['content'] ) );
		}

		$payload = array(
			'model'    => $model,
			'messages' => $payload_messages,
		);
		if ( self::is_reasoning_model( $model ) ) {
			$payload['max_completion_tokens'] = $max_tokens;
			$payload['reasoning_effort']      = 'minimal';
		} else {
			$payload['max_tokens']  = $max_tokens;
			$payload['temperature'] = $temperature;
		}
		if ( isset( $args['response_format'] ) && is_array( $args['response_format'] ) ) {
			$payload['response_format'] = $args['response_format'];
		}
		if ( $stream ) {
			$payload['stream']         = true;
			$payload['stream_options'] = array( 'include_usage' => true );
		}
		return $payload;
	}

	/**
	 * Test a key (or the saved key).
	 *
	 * @param string $api_key Key; '' = saved key.
	 * @return true|WP_Error
	 */
	public static function test_connection( string $api_key = '' ) {
		$result = self::chat(
			array( array( 'role' => 'user', 'content' => 'Reply with the single word: OK' ) ),
			'You are a connection test.',
			array( 'api_key' => $api_key, 'max_tokens' => 50, 'timeout' => 20 )
		);
		if ( null !== $result['error'] ) {
			return new WP_Error( 'sellai_svc_openai', $result['error'] );
		}
		return true;
	}
}
