<?php
/**
 * Business data: services with prices and company details.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the services list and turns services and company details into the
 * BUSINESS DATA block of the system prompt.
 */
class SellAI_Svc_Business {

	const SERVICES_OPTION = 'sellai_svc_services';
	const MAX_SERVICES    = 200;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'sellai_svc_business_data', array( __CLASS__, 'prompt_parts' ), 5 );
	}

	/**
	 * All services (in admin order).
	 *
	 * @return array<int,array{id:string,name:string,description:string,price:string,duration:string,url:string,active:int}>
	 */
	public static function services(): array {
		$list = get_option( self::SERVICES_OPTION, array() );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Active services.
	 */
	public static function active_services(): array {
		return array_values(
			array_filter(
				self::services(),
				static function ( $s ) {
					return ! empty( $s['active'] );
				}
			)
		);
	}

	/**
	 * Names of active services (for the enquiry form).
	 */
	public static function service_names(): array {
		return array_values( array_unique( wp_list_pluck( self::active_services(), 'name' ) ) );
	}

	/**
	 * Save the services list from the admin form.
	 *
	 * @param array $rows Raw rows (unslashed).
	 */
	public static function save_services( array $rows ): void {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$id    = sanitize_key( (string) ( $row['id'] ?? '' ) );
			$out[] = array(
				'id'          => '' !== $id ? $id : substr( md5( wp_generate_uuid4() ), 0, 10 ),
				'name'        => mb_substr( $name, 0, 120 ),
				'description' => mb_substr( sanitize_textarea_field( (string) ( $row['description'] ?? '' ) ), 0, 1000 ),
				'price'       => mb_substr( sanitize_text_field( (string) ( $row['price'] ?? '' ) ), 0, 80 ),
				'duration'    => mb_substr( sanitize_text_field( (string) ( $row['duration'] ?? '' ) ), 0, 80 ),
				'url'         => esc_url_raw( (string) ( $row['url'] ?? '' ), array( 'http', 'https' ) ),
				'active'      => empty( $row['active'] ) ? 0 : 1,
			);
			if ( count( $out ) >= self::MAX_SERVICES ) {
				break;
			}
		}
		update_option( self::SERVICES_OPTION, $out, false );
	}

	/**
	 * English day names (the prompt is in English; the model replies in the visitor's language).
	 */
	private static function day_names(): array {
		return array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday' );
	}

	/**
	 * Whether opening hours were entered.
	 *
	 * @param array $hours Hours setting.
	 */
	public static function has_hours( array $hours ): bool {
		foreach ( $hours as $day ) {
			if ( ! empty( $day['open'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the business is open at a given time (site time zone).
	 *
	 * @param array $hours Hours setting.
	 * @param int   $ts    Unix timestamp.
	 */
	public static function is_open( array $hours, int $ts ): bool {
		$day = (int) wp_date( 'N', $ts );
		$now = wp_date( 'H:i', $ts );
		if ( empty( $hours[ $day ]['open'] ) ) {
			return false;
		}
		return $now >= $hours[ $day ]['from'] && $now < $hours[ $day ]['to'];
	}

	/**
	 * Parts of the BUSINESS DATA block.
	 *
	 * @param array $parts Existing parts.
	 */
	public static function prompt_parts( array $parts ): array {
		$company = self::company_block();
		if ( '' !== $company ) {
			$parts = array( 'company' => $company ) + $parts;
		}
		$services = self::services_block();
		if ( '' !== $services ) {
			$parts['services'] = $services;
		}
		return $parts;
	}

	/**
	 * Company details as prompt text.
	 */
	public static function company_block(): string {
		$s     = SellAI_Svc_Settings::all();
		$lines = array();
		$map   = array(
			'address'      => 'Address',
			'service_area' => 'Service area',
			'phone'        => 'Phone',
			'email'        => 'E-mail',
		);
		foreach ( $map as $key => $label ) {
			$val = trim( (string) $s[ $key ] );
			if ( '' !== $val ) {
				$lines[] = $label . ': ' . preg_replace( '/\s*\n\s*/', ', ', $val );
			}
		}

		$hours = is_array( $s['hours'] ) ? $s['hours'] : array();
		if ( self::has_hours( $hours ) ) {
			$lines[] = 'Opening hours:';
			foreach ( self::day_names() as $d => $name ) {
				$day     = $hours[ $d ] ?? array();
				$lines[] = '- ' . $name . ': ' . ( ! empty( $day['open'] ) ? $day['from'] . '-' . $day['to'] : 'closed' );
			}
			$lines[] = 'Open right now: ' . ( self::is_open( $hours, time() ) ? 'yes' : 'no' );
		}
		if ( '' !== trim( (string) $s['hours_note'] ) ) {
			$lines[] = 'Note on opening hours: ' . trim( (string) $s['hours_note'] );
		}
		if ( '' !== (string) $s['booking_url'] ) {
			$lines[] = 'Online booking: ' . $s['booking_url'];
		}
		if ( '' !== (string) $s['contact_url'] ) {
			$lines[] = 'Contact page: ' . $s['contact_url'];
		}
		if ( '' !== trim( (string) $s['policies'] ) ) {
			$lines[] = "Rules (booking, cancellation, deposits, payment):\n" . trim( (string) $s['policies'] );
		}
		return $lines ? "### Company\n" . implode( "\n", $lines ) : '';
	}

	/**
	 * Services as prompt text.
	 */
	public static function services_block(): string {
		$services = self::active_services();
		if ( ! $services ) {
			return '';
		}
		$lines = array( '### Services and prices' );
		foreach ( $services as $svc ) {
			$line = '- ' . $svc['name'];
			$meta = array();
			if ( '' !== $svc['price'] ) {
				$meta[] = 'price: ' . $svc['price'];
			}
			if ( '' !== $svc['duration'] ) {
				$meta[] = 'duration: ' . $svc['duration'];
			}
			if ( $meta ) {
				$line .= ' (' . implode( '; ', $meta ) . ')';
			}
			if ( '' !== $svc['description'] ) {
				$line .= ': ' . preg_replace( '/\s*\n\s*/', ' ', $svc['description'] );
			}
			if ( '' !== $svc['url'] ) {
				$line .= ' More: ' . $svc['url'];
			}
			$lines[] = $line;
		}
		$lines[] = 'Services or prices not listed here are unknown: do not guess them.';
		return implode( "\n", $lines );
	}
}
