<?php
/**
 * Plugin settings (one option, grouped by admin tab section).
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves the plugin settings.
 *
 * Saving one section never touches the keys of other sections, and a key
 * missing from the submitted form keeps its stored value (checkboxes send a
 * hidden "0" so that unticking still works).
 */
class SellAI_Svc_Settings {

	const OPTION = 'sellai_svc_settings';

	/** @var array|null Request cache. */
	private static $cache = null;

	/**
	 * Field schema: section => key => [ type, default ].
	 *
	 * Types: bool, int, float, text, textarea, url, color, key, select:<a|b|c>, secret.
	 */
	public static function schema(): array {
		$schema = array(
			'general'   => array(
				'enabled'        => array( 'bool', 1 ),
				'ai_provider'    => array( 'select:auto|wordpress|openai', 'auto' ),
				'openai_api_key' => array( 'secret', '' ),
				'openai_model'   => array( 'model', 'gpt-5-mini' ),
				'max_tokens'     => array( 'int', 600 ),
				'temperature'    => array( 'float', 0.5 ),
			),
			'assistant' => array(
				'business_name' => array( 'text', '' ),
				'assistant_name' => array( 'text', '' ),
				'tone'          => array( 'select:friendly|professional|casual', 'friendly' ),
				'business_info' => array( 'textarea', '' ),
				'instructions'  => array( 'textarea', '' ),
			),
			'company'   => array(
				'address'        => array( 'textarea', '' ),
				'service_area'   => array( 'text', '' ),
				'phone'          => array( 'text', '' ),
				'email'          => array( 'email', '' ),
				'hours'          => array( 'hours', array() ),
				'hours_note'     => array( 'text', '' ),
				'booking_url'    => array( 'url', '' ),
				'contact_url'    => array( 'url', '' ),
				'policies'       => array( 'textarea', '' ),
			),
			'enquiries' => array(
				'enquiries_enabled' => array( 'bool', 1 ),
				'enquiry_open'      => array( 'select:button|auto', 'button' ),
				'notify_email'      => array( 'email', '' ),
				'confirm_message'   => array( 'textarea', '' ),
				'privacy_url'       => array( 'url', '' ),
				'customer_email'    => array( 'bool', 0 ),
				'customer_subject'  => array( 'text', '' ),
				'customer_body'     => array( 'textarea', '' ),
			),
			'widget'    => array(
				'title'         => array( 'text', '' ),
				'welcome'       => array( 'textarea', '' ),
				'quick_replies' => array( 'textarea', '' ),
				'style'         => array( 'select:soft|minimal|bold', 'soft' ),
				'accent_color'  => array( 'color', '#7C5CC4' ),
				'position'      => array( 'select:right|left', 'right' ),
				'show_on'       => array( 'select:all|none', 'all' ),
			),
			'limits'    => array(
				'msg_limit_session' => array( 'int', 40 ),
				'msg_limit_hour'    => array( 'int', 60 ),
				'daily_api_limit'   => array( 'int', 1000 ),
				'history_turns'     => array( 'int', 8 ),
				'log_retention_days' => array( 'int', 90 ),
			),
		);

		/**
		 * Filters the settings schema (the Pro add-on adds its own sections).
		 *
		 * @param array $schema Section => key => [ type, default ].
		 */
		return (array) apply_filters( 'sellai_svc_settings_schema', $schema );
	}

	/**
	 * All settings merged with defaults.
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( self::schema() as $fields ) {
			foreach ( $fields as $key => $def ) {
				$out[ $key ] = array_key_exists( $key, $stored ) ? $stored[ $key ] : $def[1];
			}
		}
		self::$cache = $out;
		return $out;
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Used when the key is unknown.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Save the submitted fields of one section.
	 *
	 * @param string $section Section slug.
	 * @param array  $input   Raw (unslashed) $_POST data.
	 */
	public static function save_section( string $section, array $input ): void {
		$schema = self::schema();
		if ( ! isset( $schema[ $section ] ) ) {
			return;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		foreach ( $schema[ $section ] as $key => $def ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue; // Not in this form: keep the stored value.
			}
			$value = self::sanitize( $def[0], $input[ $key ], $def[1] );
			if ( 'secret' === $def[0] && '' === $value ) {
				continue; // Empty password field = keep the saved key.
			}
			$stored[ $key ] = $value;
		}
		update_option( self::OPTION, $stored, false );
		self::$cache = null;
	}

	/**
	 * Remove one stored key (e.g. "forget the API key").
	 *
	 * @param string $key Key.
	 */
	public static function delete( string $key ): void {
		$stored = get_option( self::OPTION, array() );
		if ( is_array( $stored ) && array_key_exists( $key, $stored ) ) {
			unset( $stored[ $key ] );
			update_option( self::OPTION, $stored, false );
		}
		self::$cache = null;
	}

	/**
	 * Sanitize one value by type.
	 *
	 * @param string $type    Field type.
	 * @param mixed  $value   Raw value.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function sanitize( string $type, $value, $default ) {
		if ( 'hours' === $type ) {
			return self::sanitize_hours( is_array( $value ) ? $value : array() );
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		switch ( true ) {
			case 'email' === $type:
				return sanitize_email( $value );
			case 'bool' === $type:
				return '1' === $value ? 1 : 0;
			case 'int' === $type:
				return max( 0, (int) $value );
			case 'float' === $type:
				return min( 2.0, max( 0.0, (float) str_replace( ',', '.', $value ) ) );
			case 'textarea' === $type:
				return sanitize_textarea_field( $value );
			case 'url' === $type:
				return esc_url_raw( $value, array( 'http', 'https' ) );
			case 'color' === $type:
				$hex = sanitize_hex_color( $value );
				return $hex ? $hex : $default;
			case 'secret' === $type:
				return trim( sanitize_text_field( $value ) );
			case 'model' === $type:
				$model = sanitize_text_field( $value );
				return preg_match( '/^[a-z0-9][a-z0-9.\-_:]{1,63}$/i', $model ) ? $model : $default;
			case 0 === strpos( $type, 'select:' ):
				$choices = explode( '|', substr( $type, 7 ) );
				return in_array( $value, $choices, true ) ? $value : $default;
			default:
				return sanitize_text_field( $value );
		}
	}

	/**
	 * Opening hours: day (1 = Monday … 7 = Sunday) => [ open => 0|1, from => HH:MM, to => HH:MM ].
	 *
	 * @param array $raw Raw input.
	 */
	public static function sanitize_hours( array $raw ): array {
		$out = array();
		for ( $d = 1; $d <= 7; $d++ ) {
			$day  = isset( $raw[ $d ] ) && is_array( $raw[ $d ] ) ? $raw[ $d ] : array();
			$from = isset( $day['from'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $day['from'] ) ? (string) $day['from'] : '';
			$to   = isset( $day['to'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', (string) $day['to'] ) ? (string) $day['to'] : '';
			$open = ! empty( $day['open'] ) && '' !== $from && '' !== $to ? 1 : 0;
			$out[ $d ] = array( 'open' => $open, 'from' => $from, 'to' => $to );
		}
		return $out;
	}

	/**
	 * Address that receives enquiry notifications.
	 */
	public static function notify_email(): string {
		$email = (string) self::get( 'notify_email', '' );
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * Privacy policy URL for the consent checkbox.
	 */
	public static function privacy_url(): string {
		$url = (string) self::get( 'privacy_url', '' );
		return '' !== $url ? $url : (string) get_privacy_policy_url();
	}

	/**
	 * Chat models offered in the settings (any other ID can be typed in).
	 */
	public static function models(): array {
		return (array) apply_filters(
			'sellai_svc_models',
			array(
				'gpt-5-mini'   => 'GPT-5 mini',
				'gpt-5'        => 'GPT-5',
				'gpt-5-nano'   => 'GPT-5 nano',
				'gpt-4.1-mini' => 'GPT-4.1 mini',
				'gpt-4o-mini'  => 'GPT-4o mini',
			)
		);
	}

	/**
	 * Widget title with a translated fallback.
	 */
	public static function widget_title(): string {
		$title = (string) self::get( 'title', '' );
		if ( '' !== $title ) {
			return $title;
		}
		$name = (string) self::get( 'business_name', '' );
		return '' !== $name ? $name : __( 'Chat with us', 'sell-ai-services' );
	}

	/**
	 * Welcome message with a translated fallback.
	 */
	public static function welcome(): string {
		$welcome = (string) self::get( 'welcome', '' );
		return '' !== $welcome ? $welcome : __( 'Hi! How can I help you? Ask me about our services, prices or opening hours.', 'sell-ai-services' );
	}

	/**
	 * Quick replies (one per line, at most 4).
	 */
	public static function quick_replies(): array {
		$raw = (string) self::get( 'quick_replies', '' );
		if ( '' === trim( $raw ) ) {
			return array(
				__( 'What services do you offer?', 'sell-ai-services' ),
				__( 'How much does it cost?', 'sell-ai-services' ),
				__( 'What are your opening hours?', 'sell-ai-services' ),
			);
		}
		$lines = array_filter( array_map( 'trim', explode( "\n", $raw ) ) );
		return array_slice( array_values( $lines ), 0, 4 );
	}

	/**
	 * Whether the OpenAI key is set.
	 */
	public static function has_api_key(): bool {
		return '' !== (string) self::get( 'openai_api_key', '' );
	}
}
