<?php
/**
 * AI provider: the WordPress AI Client (WordPress 7.0+) or OpenAI with the site owner's key.
 *
 * @package SellAI_Services
 */

defined( 'ABSPATH' ) || exit;

use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;

/**
 * One entry point for every AI request of the plugin.
 *
 * "wordpress": the AI Client that ships with WordPress 7.0+. The site owner picks and
 * configures the provider once (Settings → Connectors); the plugin stores no key.
 * "openai": the plugin's own OpenAI connection (works on WordPress 6.2+ and streams
 * replies word by word).
 */
class SellAI_Svc_AI {

	const READY_TRANSIENT = 'sellaisvc_wp_ai_ready';

	/**
	 * Whether this WordPress has the AI Client and AI is not disabled.
	 */
	public static function wp_client_available(): bool {
		return function_exists( 'wp_ai_client_prompt' ) && function_exists( 'wp_supports_ai' ) && wp_supports_ai() && class_exists( UserMessage::class );
	}

	/**
	 * Whether a provider for text generation is configured in WordPress (cached for 10 minutes).
	 *
	 * @param bool $fresh Skip the cache.
	 */
	public static function wp_client_ready( bool $fresh = false ): bool {
		if ( ! self::wp_client_available() ) {
			return false;
		}
		$cached = $fresh ? false : get_transient( self::READY_TRANSIENT );
		if ( false !== $cached ) {
			return 'yes' === $cached;
		}
		try {
			$ready = true === wp_ai_client_prompt( 'Hello' )->is_supported_for_text_generation();
		} catch ( Throwable $e ) {
			$ready = false;
		}
		set_transient( self::READY_TRANSIENT, $ready ? 'yes' : 'no', 10 * MINUTE_IN_SECONDS );
		return $ready;
	}

	/**
	 * Provider in use: "wordpress" or "openai".
	 *
	 * "auto" (default) uses the plugin's OpenAI key when one is saved, otherwise the
	 * WordPress AI Client when a provider is configured there.
	 */
	public static function provider(): string {
		$choice = (string) SellAI_Svc_Settings::get( 'ai_provider', 'auto' );
		if ( 'wordpress' === $choice || 'openai' === $choice ) {
			return $choice;
		}
		if ( SellAI_Svc_Settings::has_api_key() ) {
			return 'openai';
		}
		return self::wp_client_ready() ? 'wordpress' : 'openai';
	}

	/**
	 * Whether the chosen provider can answer.
	 */
	public static function ready(): bool {
		return 'wordpress' === self::provider() ? self::wp_client_ready() : SellAI_Svc_Settings::has_api_key();
	}

	/**
	 * Whether replies stream word by word.
	 */
	public static function streams(): bool {
		return 'openai' === self::provider();
	}

	/**
	 * One reply (no streaming).
	 *
	 * @param array  $messages [ [ role, content ], ... ].
	 * @param string $system   System prompt.
	 * @param array  $args     Optional: max_tokens, temperature, timeout, response_format (json), api_key/model (OpenAI only).
	 * @return array{content:string,tokens:int,error:?string,status:int}
	 */
	public static function chat( array $messages, string $system = '', array $args = array() ): array {
		if ( 'wordpress' === self::provider() && empty( $args['api_key'] ) ) {
			return self::wp_chat( $messages, $system, $args );
		}
		return SellAI_Svc_OpenAI::chat( $messages, $system, $args );
	}

	/**
	 * One reply with retries on temporary errors.
	 *
	 * @param array  $messages    Messages.
	 * @param string $system      System prompt.
	 * @param array  $args        See chat().
	 * @param int    $max_retries Retries.
	 */
	public static function chat_with_retry( array $messages, string $system = '', array $args = array(), int $max_retries = 2 ): array {
		if ( 'wordpress' === self::provider() ) {
			return self::wp_chat( $messages, $system, $args );
		}
		return SellAI_Svc_OpenAI::chat_with_retry( $messages, $system, $args, $max_retries );
	}

	/**
	 * Streamed reply. The WordPress AI Client does not stream yet: the whole reply
	 * is passed to $on_delta at once.
	 *
	 * @param array    $messages Messages.
	 * @param string   $system   System prompt.
	 * @param callable $on_delta Receives text chunks.
	 */
	public static function chat_stream( array $messages, string $system, callable $on_delta ): array {
		if ( 'wordpress' === self::provider() ) {
			$result = self::wp_chat( $messages, $system );
			if ( null === $result['error'] && '' !== $result['content'] ) {
				$on_delta( $result['content'] );
			}
			return $result;
		}
		return SellAI_Svc_OpenAI::chat_stream( $messages, $system, $on_delta );
	}

	/**
	 * Test the connection of the chosen provider.
	 *
	 * @param string $api_key OpenAI key typed in the settings ('' = saved key or WordPress AI).
	 * @return true|WP_Error
	 */
	public static function test_connection( string $api_key = '' ) {
		if ( '' !== $api_key || 'openai' === self::provider() ) {
			return SellAI_Svc_OpenAI::test_connection( $api_key );
		}
		if ( ! self::wp_client_ready( true ) ) {
			return new WP_Error( 'sellai_svc_ai', __( 'No AI provider is set up in WordPress. Configure one under Settings → Connectors, or enter an OpenAI key.', 'sell-ai-services' ) );
		}
		$result = self::wp_chat( array( array( 'role' => 'user', 'content' => 'Reply with the single word: OK' ) ), 'You are a connection test.', array( 'max_tokens' => 50, 'timeout' => 20 ) );
		return null === $result['error'] ? true : new WP_Error( 'sellai_svc_ai', $result['error'] );
	}

	/**
	 * Reply through the WordPress AI Client.
	 *
	 * @param array  $messages Messages (the last one is the visitor's).
	 * @param string $system   System prompt.
	 * @param array  $args     max_tokens, temperature, timeout, response_format.
	 * @return array{content:string,tokens:int,error:?string,status:int}
	 */
	private static function wp_chat( array $messages, string $system, array $args = array() ): array {
		$fail = static function ( string $error, int $status = 0 ): array {
			return array( 'content' => '', 'tokens' => 0, 'error' => $error, 'status' => $status );
		};
		if ( ! self::wp_client_available() ) {
			return $fail( 'The WordPress AI Client is not available.' );
		}
		$messages = array_values(
			array_filter(
				$messages,
				static function ( $m ) {
					return isset( $m['content'] ) && '' !== trim( (string) $m['content'] );
				}
			)
		);
		if ( ! $messages ) {
			return $fail( 'Empty prompt.' );
		}
		$last    = array_pop( $messages );
		$history = array();
		foreach ( $messages as $m ) {
			$part      = array( new MessagePart( wp_strip_all_tags( (string) $m['content'] ) ) );
			$history[] = 'assistant' === $m['role'] ? new ModelMessage( $part ) : new UserMessage( $part );
		}

		$max_tokens = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : (int) SellAI_Svc_Settings::get( 'max_tokens', 600 );
		$options    = new RequestOptions();
		$options->setTimeout( (float) ( isset( $args['timeout'] ) ? (int) $args['timeout'] : 45 ) );

		try {
			$builder = wp_ai_client_prompt( wp_strip_all_tags( (string) $last['content'] ) )
				->using_max_tokens( max( 50, $max_tokens ) )
				->using_request_options( $options );
			if ( $history ) {
				$builder = $builder->with_history( ...$history );
			}
			if ( '' !== $system ) {
				$builder = $builder->using_system_instruction( $system );
			}
			if ( isset( $args['response_format'] ) ) {
				$builder = $builder->as_json_response();
			}
			$result = $builder->generate_text_result();
		} catch ( Throwable $e ) {
			return $fail( $e->getMessage() );
		}
		if ( is_wp_error( $result ) ) {
			$data = $result->get_error_data();
			return $fail( $result->get_error_message(), is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0 );
		}
		try {
			$text   = $result->toText();
			$tokens = $result->getTokenUsage()->getTotalTokens();
		} catch ( Throwable $e ) {
			return $fail( $e->getMessage() );
		}
		$text = (string) $text;
		if ( isset( $args['response_format'] ) ) {
			// Some providers wrap JSON in a Markdown code fence.
			$text = (string) preg_replace( '/^\s*```(?:json)?\s*|\s*```\s*$/i', '', $text );
		}
		return array( 'content' => $text, 'tokens' => (int) $tokens, 'error' => null, 'status' => 200 );
	}
}
