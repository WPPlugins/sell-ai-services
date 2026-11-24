<?php
/**
 * Privacy policy text suggestion.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a suggested section to Settings > Privacy.
 */
class SellAI_Svc_Privacy {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<p>' . esc_html__( 'This website uses an AI chat assistant. Messages you type in the chat are sent to the AI provider chosen by the site owner (for example OpenAI) to generate replies and are stored on this website for the period set by the site owner, so that the conversation can continue and the site owner can review it.', 'sell-ai-services' ) . '</p>';
		$text .= '<p>' . esc_html__( 'The chat sets a cookie with a random identifier of your conversation (sellaisvc_session, valid for 7 days). Please do not share sensitive personal data in the chat.', 'sell-ai-services' ) . '</p>';
		wp_add_privacy_policy_content( 'Sell.AI Assistant for Services', wp_kses_post( wpautop( $text, false ) ) );
	}
}
