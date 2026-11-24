<?php
/**
 * Chat endpoints (admin-ajax): streaming (SSE) and a plain JSON fallback.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles visitor messages.
 */
class SellAI_Svc_Chat {

	const NONCE      = 'sellai_svc_chat';
	const MAX_LENGTH = 1000;

	/**
	 * Register AJAX actions.
	 */
	public static function init(): void {
		foreach ( array( 'sellai_svc_chat_stream' => 'handle_stream', 'sellai_svc_chat' => 'handle_json', 'sellai_svc_nonce' => 'handle_nonce', 'sellai_svc_reset' => 'handle_reset', 'sellai_svc_history' => 'handle_history' ) as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}
	}

	/**
	 * Fresh nonce for pages served from a page cache (an old nonce fails the check).
	 */
	public static function handle_nonce(): void {
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
	}

	/**
	 * Start a new conversation.
	 */
	public static function handle_reset(): void {
		if ( ! self::verify_nonce() ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		SellAI_Svc_Session::reset();
		wp_send_json_success();
	}

	/**
	 * Messages of the visitor's current conversation (restores the widget after a page change).
	 */
	public static function handle_history(): void {
		if ( ! self::verify_nonce() ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$out = array();
		$sid = SellAI_Svc_Session::cookie_id();
		$row = '' !== $sid ? SellAI_Svc_Conversations::find_by_session( $sid ) : null;
		if ( $row ) {
			foreach ( SellAI_Svc_Conversations::messages( (int) $row['id'], 40 ) as $m ) {
				$out[] = array( 'role' => $m['role'], 'text' => $m['content'] );
			}
		}
		wp_send_json_success( array( 'messages' => $out ) );
	}

	/**
	 * Streaming reply (Server-Sent Events).
	 */
	public static function handle_stream(): void {
		if ( ! self::verify_nonce() ) {
			self::sse_headers( 403 );
			self::sse_send( array( 'error' => 'nonce', 'code' => 'nonce' ) );
			exit;
		}

		// Session cookie must be resolved before any output.
		$session_id = SellAI_Svc_Session::get_id();
		$prepared   = self::prepare( $session_id );

		self::sse_headers();
		if ( isset( $prepared['reply'] ) ) {
			self::sse_send( array( 'text' => $prepared['reply'] ) );
			self::sse_send( array( 'done' => true ) );
			exit;
		}

		// Heartbeat: unblocks the browser's fetch reader and keeps proxies from timing out.
		echo ": heartbeat\n\n";
		self::flush();

		$result = SellAI_Svc_AI::chat_stream(
			$prepared['messages'],
			$prepared['system'],
			function ( string $delta ) {
				self::sse_send( array( 'text' => $delta ) );
			}
		);

		$final = self::finish( $prepared, $result );
		if ( null !== $final['error'] ) {
			self::sse_send( array( 'error' => $final['error'] ) );
		} else {
			self::sse_send( array( 'done' => true, 'final' => $final['text'], 'form' => $final['form'] ) );
		}
		exit;
	}

	/**
	 * Non-streaming reply (fallback when streaming fails or is blocked by the host).
	 */
	public static function handle_json(): void {
		if ( ! self::verify_nonce() ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$session_id = SellAI_Svc_Session::get_id();
		$prepared   = self::prepare( $session_id );
		if ( isset( $prepared['reply'] ) ) {
			wp_send_json_success( array( 'text' => $prepared['reply'] ) );
		}
		$result = SellAI_Svc_AI::chat_with_retry( $prepared['messages'], $prepared['system'], array(), 1 );
		$final  = self::finish( $prepared, $result );
		if ( null !== $final['error'] ) {
			wp_send_json_error( array( 'message' => $final['error'] ) );
		}
		wp_send_json_success( array( 'text' => $final['text'], 'form' => $final['form'] ) );
	}

	/**
	 * Validate the message, apply limits, store it and build the OpenAI request.
	 *
	 * @param string $session_id Session.
	 * @return array Either [ 'reply' => string ] for an immediate reply, or
	 *               [ 'conversation_id', 'messages', 'system' ].
	 */
	private static function prepare( string $session_id ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in verify_nonce().
		$message  = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$page_url = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ), array( 'http', 'https' ) ) : '';
		// phpcs:enable
		$message = trim( $message );

		if ( ! SellAI_Svc_Settings::get( 'enabled', 1 ) ) {
			return array( 'reply' => __( 'The chat is currently unavailable.', 'sell-ai-services' ) );
		}
		if ( '' === $message ) {
			return array( 'reply' => __( 'Please type a message.', 'sell-ai-services' ) );
		}
		if ( mb_strlen( $message ) > self::MAX_LENGTH ) {
			/* translators: %d: maximum number of characters */
			return array( 'reply' => sprintf( __( 'The message is too long (max. %d characters).', 'sell-ai-services' ), self::MAX_LENGTH ) );
		}
		$limit = SellAI_Svc_Limits::check_visitor( $session_id );
		if ( null !== $limit ) {
			return array( 'reply' => $limit );
		}

		$conv_id = SellAI_Svc_Conversations::ensure( $session_id, $page_url, $message );
		$history = SellAI_Svc_Conversations::history( $conv_id );

		/**
		 * Lets an add-on answer a message itself, before OpenAI (e.g. a guided booking step).
		 *
		 * @param array|null $reply   null to continue, or [ 'message' => string, 'log_message'? => string ].
		 * @param string     $message Visitor message.
		 * @param array      $context session_id, conversation_id, history.
		 */
		$direct = apply_filters( 'sellai_svc_pre_chat_reply', null, $message, array( 'session_id' => $session_id, 'conversation_id' => $conv_id, 'history' => $history ) );
		if ( is_array( $direct ) && isset( $direct['message'] ) && '' !== $direct['message'] ) {
			// The add-on may log a masked version of the message (e.g. without an e-mail address).
			$logged = isset( $direct['log_message'] ) ? (string) $direct['log_message'] : $message;
			SellAI_Svc_Conversations::add_message( $conv_id, 'user', $logged, 'system' );
			SellAI_Svc_Conversations::add_message( $conv_id, 'assistant', (string) $direct['message'], 'system' );
			return array( 'reply' => (string) $direct['message'] );
		}

		if ( ! SellAI_Svc_AI::ready() ) {
			SellAI_Svc_OpenAI::log_api_error( 'openai' === SellAI_Svc_AI::provider() ? 'OpenAI API key is not configured.' : 'No AI provider is configured in WordPress.' );
			return array( 'reply' => self::generic_error() );
		}
		if ( SellAI_Svc_Limits::daily_limit_reached() ) {
			return array( 'reply' => __( 'The assistant is not available right now. Please contact us directly.', 'sell-ai-services' ) );
		}

		SellAI_Svc_Conversations::add_message( $conv_id, 'user', $message, 'ai' );
		SellAI_Svc_Limits::count_api_request();

		$history[] = array( 'role' => 'user', 'content' => $message );

		// Recent visitor messages pick the relevant knowledge base entries.
		$recent = array();
		foreach ( array_reverse( $history ) as $h ) {
			if ( 'user' === $h['role'] ) {
				$recent[] = $h['content'];
			}
			if ( count( $recent ) >= 3 ) {
				break;
			}
		}
		SellAI_Svc_Knowledge::set_query( implode( "\n", $recent ) );

		return array(
			'conversation_id' => $conv_id,
			'messages'        => $history,
			'system'          => SellAI_Svc_Prompt::build(),
		);
	}

	/**
	 * Store the AI reply (or the error) and return what the visitor sees.
	 *
	 * @param array $prepared From prepare().
	 * @param array $result   From the OpenAI client.
	 * @return array{text:string,error:?string,form:bool}
	 */
	private static function finish( array $prepared, array $result ): array {
		$conv_id = (int) $prepared['conversation_id'];
		$form    = false;
		$text    = SellAI_Svc_Enquiries::strip_marker( (string) $result['content'], $form );
		if ( null !== $result['error'] || '' === $text ) {
			SellAI_Svc_OpenAI::log_api_error( null !== $result['error'] ? (string) $result['error'] : 'Empty reply from the AI provider.', (int) $result['status'] );
			SellAI_Svc_Conversations::add_message( $conv_id, 'assistant', self::generic_error(), 'error' );
			return array( 'text' => '', 'error' => self::generic_error(), 'form' => false );
		}
		SellAI_Svc_Conversations::add_message( $conv_id, 'assistant', $text, 'ai', (int) $result['tokens'] );
		if ( SellAI_Svc_Enquiries::enabled() ) {
			// The model sometimes invites the visitor to the form but forgets the marker:
			// show the button anyway, unless an enquiry was already sent.
			if ( ! $form && SellAI_Svc_Enquiries::mentions_form( $text ) && ! SellAI_Svc_Conversations::has_enquiry( $conv_id ) ) {
				$form = true;
			}
			if ( $form ) {
				SellAI_Svc_Conversations::mark_lead( $conv_id, 1 );
			}
		} else {
			$form = false;
		}
		return array( 'text' => $text, 'error' => null, 'form' => $form );
	}

	/**
	 * Generic error for visitors (details go to the admin only).
	 */
	public static function generic_error(): string {
		return __( 'Sorry, something went wrong. Please try again in a moment.', 'sell-ai-services' );
	}

	/**
	 * Nonce check.
	 */
	private static function verify_nonce(): bool {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		return (bool) wp_verify_nonce( $nonce, self::NONCE );
	}

	/**
	 * SSE headers.
	 *
	 * @param int $status HTTP status.
	 */
	private static function sse_headers( int $status = 200 ): void {
		if ( headers_sent() ) {
			return;
		}
		status_header( $status );
		header( 'Content-Type: text/event-stream; charset=utf-8' );
		header( 'Cache-Control: no-cache, no-store' );
		header( 'X-Accel-Buffering: no' );
		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}
	}

	/**
	 * Send one SSE event.
	 *
	 * @param array $data Payload.
	 */
	private static function sse_send( array $data ): void {
		echo 'data: ' . wp_json_encode( $data ) . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON event stream, not HTML.
		self::flush();
	}

	/**
	 * Flush output buffers.
	 */
	private static function flush(): void {
		if ( ob_get_level() > 0 ) {
			ob_flush();
		}
		flush();
	}
}
