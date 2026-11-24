<?php
/**
 * Chat widget on the front end.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the widget script and styles.
 */
class SellAI_Svc_Frontend {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Whether the widget is shown on this request.
	 */
	public static function should_show(): bool {
		$show = SellAI_Svc_Settings::get( 'enabled', 1 )
			&& 'none' !== SellAI_Svc_Settings::get( 'show_on', 'all' )
			&& SellAI_Svc_AI::ready()
			&& ! is_admin();

		/**
		 * Filters whether the chat widget is shown on the current page.
		 *
		 * @param bool $show Show.
		 */
		return (bool) apply_filters( 'sellai_svc_show_widget', $show );
	}

	/**
	 * Enqueue assets and pass the configuration.
	 */
	public static function enqueue(): void {
		if ( ! self::should_show() ) {
			return;
		}
		wp_enqueue_style( 'sellai-svc-widget', SELLAI_SVC_URL . 'assets/css/widget.css', array(), SELLAI_SVC_VERSION );
		$accent = (string) SellAI_Svc_Settings::get( 'accent_color', '#7C5CC4' );
		wp_add_inline_style( 'sellai-svc-widget', '#sellai-svc-root{--sellai-svc-accent:' . esc_attr( $accent ) . ';}' );

		wp_enqueue_script( 'sellai-svc-widget', SELLAI_SVC_URL . 'assets/js/widget.js', array(), SELLAI_SVC_VERSION, true );
		wp_localize_script(
			'sellai-svc-widget',
			'sellaiSvc',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( SellAI_Svc_Chat::NONCE ),
				'title'        => SellAI_Svc_Settings::widget_title(),
				'welcome'      => SellAI_Svc_Settings::welcome(),
				'quickReplies' => SellAI_Svc_Settings::quick_replies(),
				'position'     => SellAI_Svc_Settings::get( 'position', 'right' ),
				'style'        => SellAI_Svc_Settings::get( 'style', 'soft' ),
				'maxLength'    => SellAI_Svc_Chat::MAX_LENGTH,
				'enquiry'      => SellAI_Svc_Enquiries::enabled() ? array(
					'services' => SellAI_Svc_Business::service_names(),
					'consent'  => SellAI_Svc_Enquiries::consent_text( true ),
					'fields'   => SellAI_Svc_Enquiries::fields(),
					'open'     => SellAI_Svc_Settings::get( 'enquiry_open', 'button' ),
				) : null,
				'i18n'         => array(
					'open'        => __( 'Open chat', 'sell-ai-services' ),
					'close'       => __( 'Close chat', 'sell-ai-services' ),
					'newChat'     => __( 'New conversation', 'sell-ai-services' ),
					'placeholder' => __( 'Type your message…', 'sell-ai-services' ),
					'send'        => __( 'Send', 'sell-ai-services' ),
					'typing'      => __( 'Typing…', 'sell-ai-services' ),
					'subtitle'    => __( 'AI assistant · replies instantly', 'sell-ai-services' ),
					'launcherLabel' => __( 'Ask us', 'sell-ai-services' ),
					'error'       => SellAI_Svc_Chat::generic_error(),
					'aiNotice'    => __( 'AI assistant. Answers may contain mistakes.', 'sell-ai-services' ),
					'enquiryLink' => __( 'Send an enquiry', 'sell-ai-services' ),
					'formTitle'   => __( 'Your enquiry', 'sell-ai-services' ),
					'formCta'     => __( 'Leave your contact details', 'sell-ai-services' ),
					'formIntro'   => __( 'Leave your details and we will get back to you.', 'sell-ai-services' ),
					'fService'    => __( 'Service', 'sell-ai-services' ),
					'fDetails'    => __( 'What do you need?', 'sell-ai-services' ),
					'fName'       => __( 'Name', 'sell-ai-services' ),
					'fPhone'      => __( 'Phone', 'sell-ai-services' ),
					'fEmail'      => __( 'E-mail', 'sell-ai-services' ),
					'fContact'    => __( 'Preferred contact', 'sell-ai-services' ),
					'cPhone'      => __( 'Phone', 'sell-ai-services' ),
					'cEmail'      => __( 'E-mail', 'sell-ai-services' ),
					'cAny'        => __( 'Either', 'sell-ai-services' ),
					'phoneOrMail' => __( 'Give a phone number or an e-mail address.', 'sell-ai-services' ),
					'submit'      => __( 'Send enquiry', 'sell-ai-services' ),
					'sending'     => __( 'Sending…', 'sell-ai-services' ),
					'cancel'      => __( 'Cancel', 'sell-ai-services' ),
					'preparing'   => __( 'Preparing the form…', 'sell-ai-services' ),
					'barCta'      => __( 'Leave your contact details', 'sell-ai-services' ),
					'quickTitle'  => __( 'Shall we get back to you?', 'sell-ai-services' ),
					/* translators: %s: phone number or e-mail address typed by the visitor */
					'quickIntro'  => __( 'We will contact you at %s. Just add your name and confirm.', 'sell-ai-services' ),
					'quickMore'   => __( 'Add more details', 'sell-ai-services' ),
					'quickNote'   => __( 'Your contact details stay on this website and are not sent to the AI.', 'sell-ai-services' ),
				),
			)
		);
	}
}
