<?php
/**
 * Enquiries: short contact form in the chat, pre-filled from the conversation.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores enquiries, sends the e-mails and handles the form requests.
 *
 * Contact data from the form (name, phone, e-mail) is never sent to OpenAI:
 * the pre-fill and the summary only use the chat messages.
 */
class SellAI_Svc_Enquiries {

	const MARKER   = '[[FORM]]';
	const STATUSES = array( 'new', 'contacted', 'booked', 'closed' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		foreach ( array( 'sellai_svc_enquiry_prefill' => 'handle_prefill', 'sellai_svc_enquiry_submit' => 'handle_submit', 'sellai_svc_contact' => 'handle_contact' ) as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( __CLASS__, $method ) );
		}
		add_filter( 'sellai_svc_system_prompt', array( __CLASS__, 'prompt_rules' ), 20 );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Whether the form is on.
	 */
	public static function enabled(): bool {
		return (bool) SellAI_Svc_Settings::get( 'enquiries_enabled', 1 );
	}

	/**
	 * Status labels.
	 */
	public static function status_labels(): array {
		return array(
			'new'       => __( 'New', 'sell-ai-services' ),
			'contacted' => __( 'Contacted', 'sell-ai-services' ),
			'booked'    => __( 'Booked', 'sell-ai-services' ),
			'closed'    => __( 'Closed', 'sell-ai-services' ),
		);
	}

	/**
	 * Contact preference labels.
	 */
	public static function contact_labels(): array {
		return array(
			'phone' => __( 'Phone', 'sell-ai-services' ),
			'email' => __( 'E-mail', 'sell-ai-services' ),
			'any'   => __( 'Either', 'sell-ai-services' ),
		);
	}

	/**
	 * Extra form fields (the Pro add-on defines them per service).
	 *
	 * @return array<int,array{key:string,label:string,type:string,options:array,services:array,required:bool}>
	 */
	public static function fields(): array {
		/**
		 * Filters the extra fields of the enquiry form.
		 *
		 * @param array $fields Fields: key, label, type (text|textarea|select|date|number), options, services (names; empty = all), required.
		 */
		$raw = (array) apply_filters( 'sellai_svc_enquiry_fields', array() );
		$out = array();
		foreach ( $raw as $f ) {
			$key = isset( $f['key'] ) ? sanitize_key( (string) $f['key'] ) : '';
			if ( '' === $key || empty( $f['label'] ) ) {
				continue;
			}
			$out[] = array(
				'key'      => $key,
				'label'    => (string) $f['label'],
				'type'     => in_array( $f['type'] ?? '', array( 'text', 'textarea', 'select', 'date', 'number' ), true ) ? $f['type'] : 'text',
				'options'  => array_values( array_map( 'strval', (array) ( $f['options'] ?? array() ) ) ),
				'services' => array_values( array_map( 'strval', (array) ( $f['services'] ?? array() ) ) ),
				'required' => ! empty( $f['required'] ),
			);
		}
		return $out;
	}

	/**
	 * Whether a field applies to a service.
	 *
	 * @param array  $field   Field.
	 * @param string $service Chosen service.
	 */
	public static function field_applies( array $field, string $service ): bool {
		if ( ! $field['services'] ) {
			return true;
		}
		$service = mb_strtolower( trim( $service ) );
		foreach ( $field['services'] as $name ) {
			if ( mb_strtolower( trim( $name ) ) === $service ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Decoded extra fields of an enquiry: key => [ label, value ].
	 *
	 * @param array $e Enquiry row.
	 */
	public static function extra( array $e ): array {
		$data = json_decode( (string) ( $e['extra'] ?? '' ), true );
		return is_array( $data ) ? $data : array();
	}

	// ── Prompt ─────────────────────────────────────────────────────────────

	/**
	 * Tell the model when to show the form.
	 *
	 * @param string $prompt System prompt.
	 */
	public static function prompt_rules( string $prompt ): string {
		if ( ! self::enabled() ) {
			return $prompt;
		}
		$p  = "\n## ENQUIRY FORM\n";
		$p .= "- The website can show a short contact form. You offer it by ending a reply with a separate line containing only " . self::MARKER . ". That line shows a button to the visitor.\n";
		$p .= "- First answer the visitor's questions. If the visitor only asks about prices, hours or services, answer and do not offer the form. You may ask whether they would like a quote or an appointment, without the form line.\n";
		$p .= "- Offer the form as soon as the visitor shows they want to go ahead: they want to book, get a quote, check a date or time, be called back or be contacted, or they say yes to your offer. If the service is clear, offer it in that same reply.\n";
		$p .= "- Ask at most ONE short follow-up question before offering the form, and only when the service is unclear. Never ask several questions in one reply. Do not ask for the preferred day or time, how they want to be contacted (phone or e-mail), or other details the business can settle later: the form and the business handle that.\n";
		$p .= "- Whenever you mention the form, leaving contact details or the business getting back to the visitor, you MUST end that reply with the " . self::MARKER . " line. Never refer to a form without it.\n";
		$p .= "- When you offer the form, say in one short sentence that they can tap the button below or simply type their phone number or e-mail address here in the chat, and the business will get back to them.\n";
		$p .= "- Never ask for the visitor's name in the chat. Contact details typed by the visitor are handled by the website and are not shown to you.\n";
		$p .= '- Output ' . self::MARKER . " at most once per reply.\n";
		if ( '' !== (string) SellAI_Svc_Settings::get( 'booking_url', '' ) ) {
			$p .= "- If the visitor wants to book a specific time, you may also give the online booking link from the data.\n";
		}

		$sid  = SellAI_Svc_Session::cookie_id();
		$conv = '' !== $sid ? SellAI_Svc_Conversations::find_by_session( $sid ) : null;
		if ( $conv && self::count( array( 'conversation_id' => (int) $conv['id'] ) ) > 0 ) {
			$p .= "- The visitor has already sent the form in this conversation. Do not output the form line again unless they clearly want to send another enquiry.\n";
		}
		return $prompt . $p;
	}

	/**
	 * Remove the form marker from a reply.
	 *
	 * @param string $text   Reply.
	 * @param bool   $found  Set to true when the marker was present.
	 */
	public static function strip_marker( string $text, ?bool &$found = null ): string {
		$found = false !== strpos( $text, self::MARKER );
		return trim( (string) preg_replace( '/[ \t]*\[\[FORM\]\][ \t]*/', '', $text ) );
	}

	/**
	 * Whether a reply invites the visitor to leave contact details although the model
	 * forgot the marker (then the button is shown anyway).
	 *
	 * @param string $text Reply without the marker.
	 */
	public static function mentions_form( string $text ): bool {
		$pattern = '/\b(formularz\w*|formular\w*|formulaire|contact form|enquiry form|inquiry form|the form|zostaw\w*\s+(?:\w+\s+){0,2}(?:dane|kontakt\w*|numer\w*|e-?mail\w*)|leave\s+(?:\w+\s+){0,2}(?:details|contact|number|e-?mail))\b/iu';
		/**
		 * Filters the pattern that detects an invitation to the contact form in a reply.
		 *
		 * @param string $pattern PCRE pattern.
		 */
		$pattern = (string) apply_filters( 'sellai_svc_form_mention_pattern', $pattern );
		return '' !== $pattern && (bool) preg_match( $pattern, $text );
	}

	// ── Storage ────────────────────────────────────────────────────────────

	/**
	 * Insert an enquiry.
	 *
	 * @param array $data Fields.
	 * @return int ID.
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
		$ok = $wpdb->insert(
			SellAI_Svc_DB::table( 'enquiries' ),
			array(
				'conversation_id' => (int) ( $data['conversation_id'] ?? 0 ),
				'status'          => 'new',
				'service'         => (string) ( $data['service'] ?? '' ),
				'details'         => (string) ( $data['details'] ?? '' ),
				'name'            => (string) ( $data['name'] ?? '' ),
				'phone'           => (string) ( $data['phone'] ?? '' ),
				'email'           => (string) ( $data['email'] ?? '' ),
				'contact_pref'    => (string) ( $data['contact_pref'] ?? '' ),
				'consent_text'    => (string) ( $data['consent_text'] ?? '' ),
				'summary'         => '',
				'notes'           => '',
				'extra'           => isset( $data['extra'] ) && is_array( $data['extra'] ) && $data['extra'] ? (string) wp_json_encode( $data['extra'] ) : '',
				'page_url'        => (string) ( $data['page_url'] ?? '' ),
				'created_at'      => $now,
				'updated_at'      => $now,
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update fields of an enquiry.
	 *
	 * @param int   $id   ID.
	 * @param array $data Fields (status, notes, summary).
	 */
	public static function update( int $id, array $data ): void {
		$allowed = array_intersect_key( $data, array_flip( array( 'status', 'notes', 'summary' ) ) );
		if ( isset( $allowed['status'] ) && ! in_array( $allowed['status'], self::STATUSES, true ) ) {
			unset( $allowed['status'] );
		}
		if ( ! $allowed ) {
			return;
		}
		$allowed['updated_at'] = current_time( 'mysql', true );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
		$wpdb->update( SellAI_Svc_DB::table( 'enquiries' ), $allowed, array( 'id' => $id ) );
	}

	/**
	 * One enquiry.
	 *
	 * @param int $id ID.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'enquiries' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Filter values for the fixed WHERE clause: status, conversation, e-mail, search.
	 *
	 * @param array $args status, search, conversation_id, email.
	 */
	private static function filters( array $args ): array {
		global $wpdb;
		$status = ! empty( $args['status'] ) && in_array( $args['status'], self::STATUSES, true ) ? (string) $args['status'] : '';
		$search = trim( (string) ( $args['search'] ?? '' ) );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		return array( $status, $status, (int) ( $args['conversation_id'] ?? 0 ), (int) ( $args['conversation_id'] ?? 0 ), (string) ( $args['email'] ?? '' ), (string) ( $args['email'] ?? '' ), $search, $like, $like, $like, $like, $like );
	}

	/**
	 * Count enquiries.
	 *
	 * @param array $args Filters.
	 */
	public static function count( array $args = array() ): int {
		global $wpdb;
		$f = self::filters( $args ); // Empty filters match everything.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR conversation_id = %d ) AND ( %s = '' OR email = %s ) AND ( %s = '' OR name LIKE %s OR email LIKE %s OR phone LIKE %s OR service LIKE %s OR details LIKE %s )", SellAI_Svc_DB::table( 'enquiries' ), $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $f[8], $f[9], $f[10], $f[11] ) );
	}

	/**
	 * List enquiries.
	 *
	 * @param array $args Filters plus per_page, page, orderby, order (per_page 0 = all).
	 */
	public static function query( array $args ): array {
		global $wpdb;
		$orderby  = in_array( $args['orderby'] ?? '', array( 'created_at', 'status', 'name' ), true ) ? $args['orderby'] : 'created_at';
		$asc      = 'ASC' === strtoupper( (string) ( $args['order'] ?? '' ) );
		$per_page = (int) ( $args['per_page'] ?? 20 );
		$limit    = $per_page > 0 ? $per_page : PHP_INT_MAX;
		$offset   = $per_page > 0 ? ( max( 1, (int) ( $args['page'] ?? 1 ) ) - 1 ) * $per_page : 0;
		$f        = self::filters( $args );
		$table    = SellAI_Svc_DB::table( 'enquiries' );
		if ( $asc ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR conversation_id = %d ) AND ( %s = '' OR email = %s ) AND ( %s = '' OR name LIKE %s OR email LIKE %s OR phone LIKE %s OR service LIKE %s OR details LIKE %s ) ORDER BY %i ASC, id DESC LIMIT %d OFFSET %d", $table, $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $f[8], $f[9], $f[10], $f[11], $orderby, $limit, $offset ), ARRAY_A );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR conversation_id = %d ) AND ( %s = '' OR email = %s ) AND ( %s = '' OR name LIKE %s OR email LIKE %s OR phone LIKE %s OR service LIKE %s OR details LIKE %s ) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d", $table, $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $f[8], $f[9], $f[10], $f[11], $orderby, $limit, $offset ), ARRAY_A );
	}

	/**
	 * Delete enquiries.
	 *
	 * @param int[] $ids IDs.
	 */
	public static function delete( array $ids ): int {
		global $wpdb;
		$deleted = 0;
		foreach ( array_filter( array_map( 'absint', $ids ) ) as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			$deleted += (int) $wpdb->delete( SellAI_Svc_DB::table( 'enquiries' ), array( 'id' => $id ), array( '%d' ) );
		}
		return $deleted;
	}

	// ── AJAX ───────────────────────────────────────────────────────────────

	/**
	 * Visitor's conversation, if any.
	 */
	private static function current_conversation(): ?array {
		$sid = SellAI_Svc_Session::cookie_id();
		return '' !== $sid ? SellAI_Svc_Conversations::find_by_session( $sid ) : null;
	}

	/**
	 * Nonce check (same nonce as the chat).
	 */
	private static function verify_nonce(): bool {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		return (bool) wp_verify_nonce( $nonce, SellAI_Svc_Chat::NONCE );
	}

	/**
	 * Pre-fill: extract service and details from the chat with AI.
	 */
	public static function handle_prefill(): void {
		if ( ! self::verify_nonce() ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		$empty = array( 'service' => '', 'details' => '' );
		$conv  = self::current_conversation();
		if ( ! self::enabled() || ! $conv || ! SellAI_Svc_AI::ready() || SellAI_Svc_Limits::daily_limit_reached() ) {
			wp_send_json_success( $empty );
		}
		$key   = 'sellaisvc_prefill_' . md5( (string) $conv['session_id'] );
		$count = (int) get_transient( $key );
		if ( $count >= 5 ) {
			wp_send_json_success( $empty );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		$transcript = self::transcript( (int) $conv['id'], 12 );
		if ( '' === $transcript ) {
			wp_send_json_success( $empty );
		}
		$names  = SellAI_Svc_Business::service_names();
		$prompt = "Read the chat between a website visitor and a business assistant. Fill in an enquiry form for the visitor.\n"
			. "Return JSON: {\"service\": string, \"details\": string}.\n"
			. "- service: the service the visitor is interested in" . ( $names ? ', preferably one of: ' . implode( '; ', $names ) : '' ) . ". Empty string if unclear.\n"
			. "- details: 1-3 short sentences with what the visitor wants (scope, size, preferred date or time, location), written from the visitor's perspective, in the language of the visitor's messages. Do not include names, phone numbers or e-mail addresses. Empty string if nothing is known.\n\n"
			. "CHAT:\n" . $transcript;

		SellAI_Svc_Limits::count_api_request();
		$result = SellAI_Svc_AI::chat(
			array( array( 'role' => 'user', 'content' => $prompt ) ),
			'You extract structured data and reply with JSON only.',
			array( 'max_tokens' => 400, 'timeout' => 20, 'response_format' => array( 'type' => 'json_object' ) )
		);
		$data = null === $result['error'] ? json_decode( (string) $result['content'], true ) : null;
		if ( ! is_array( $data ) ) {
			wp_send_json_success( $empty );
		}
		wp_send_json_success(
			array(
				'service' => mb_substr( sanitize_text_field( (string) ( $data['service'] ?? '' ) ), 0, 190 ),
				'details' => mb_substr( sanitize_textarea_field( (string) ( $data['details'] ?? '' ) ), 0, 2000 ),
			)
		);
	}

	/**
	 * Form submission.
	 */
	public static function handle_submit(): void {
		if ( ! self::verify_nonce() ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		if ( ! self::enabled() ) {
			wp_send_json_error( array( 'message' => __( 'The form is currently unavailable.', 'sell-ai-services' ) ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$f = array(
			'service'      => isset( $_POST['service'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['service'] ) ), 0, 190 ) : '',
			'details'      => isset( $_POST['details'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['details'] ) ), 0, 2000 ) : '',
			'name'         => isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 190 ) : '',
			'phone'        => isset( $_POST['phone'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '',
			'email'        => isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '',
			'contact_pref' => isset( $_POST['contact_pref'] ) ? sanitize_key( wp_unslash( $_POST['contact_pref'] ) ) : 'any',
			'consent'      => ! empty( $_POST['consent'] ),
			'website'      => isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '',
			'page_url'     => isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ), array( 'http', 'https' ) ) : '',
		);
		$raw_email = isset( $_POST['email'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['email'] ) ) ) : '';
		// phpcs:enable

		// Honeypot: bots fill every field. Pretend success.
		if ( '' !== $f['website'] ) {
			wp_send_json_success( array( 'message' => self::confirm_message() ) );
		}

		$errors = array();
		if ( '' === $f['name'] ) {
			$errors['name'] = __( 'Please enter your name.', 'sell-ai-services' );
		}
		if ( '' !== $raw_email && ! is_email( $f['email'] ) ) {
			$errors['email'] = __( 'Please enter a valid e-mail address.', 'sell-ai-services' );
		}
		if ( '' !== $f['phone'] && ! self::valid_phone( $f['phone'] ) ) {
			$errors['phone'] = __( 'Please enter a valid phone number.', 'sell-ai-services' );
		}
		if ( '' === $f['phone'] && '' === $raw_email ) {
			$errors['phone'] = __( 'Please enter a phone number or an e-mail address.', 'sell-ai-services' );
		}
		if ( ! $f['consent'] ) {
			$errors['consent'] = __( 'Please accept the processing of your data.', 'sell-ai-services' );
		}

		// Extra fields for the chosen service.
		$f['extra'] = array();
		$raw_extra  = isset( $_POST['extra'] ) && is_array( $_POST['extra'] ) ? wp_unslash( $_POST['extra'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce verified above; sanitized per field below.
		foreach ( self::fields() as $field ) {
			if ( ! self::field_applies( $field, $f['service'] ) ) {
				continue;
			}
			$val = isset( $raw_extra[ $field['key'] ] ) && is_scalar( $raw_extra[ $field['key'] ] ) ? (string) $raw_extra[ $field['key'] ] : '';
			$val = 'textarea' === $field['type'] ? sanitize_textarea_field( $val ) : sanitize_text_field( $val );
			$val = mb_substr( trim( $val ), 0, 1000 );
			if ( 'select' === $field['type'] && '' !== $val && ! in_array( $val, $field['options'], true ) ) {
				$val = '';
			}
			if ( 'date' === $field['type'] && '' !== $val && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $val ) ) {
				$val = '';
			}
			if ( 'number' === $field['type'] && '' !== $val && ! is_numeric( str_replace( ',', '.', $val ) ) ) {
				$val = '';
			}
			if ( $field['required'] && '' === $val ) {
				/* translators: %s: field label */
				$errors[ 'extra_' . $field['key'] ] = sprintf( __( 'Please fill in: %s', 'sell-ai-services' ), $field['label'] );
				continue;
			}
			if ( '' !== $val ) {
				$f['extra'][ $field['key'] ] = array( 'label' => $field['label'], 'value' => $val );
			}
		}
		if ( $errors ) {
			wp_send_json_error( array( 'errors' => $errors ) );
		}

		$ip_key = 'sellaisvc_enq_' . md5( SellAI_Svc_Limits::client_ip() );
		$count  = (int) get_transient( $ip_key );
		if ( $count >= 5 ) {
			wp_send_json_error( array( 'message' => __( 'Too many enquiries were sent from your connection. Please try again later or contact us directly.', 'sell-ai-services' ) ) );
		}
		set_transient( $ip_key, $count + 1, HOUR_IN_SECONDS );

		$conv = self::current_conversation();
		if ( ! in_array( $f['contact_pref'], array( 'phone', 'email', 'any' ), true ) ) {
			$f['contact_pref'] = 'any';
		}
		$f['conversation_id'] = $conv ? (int) $conv['id'] : 0;
		$f['consent_text']    = self::consent_text( false );

		$id = self::insert( $f );
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => SellAI_Svc_Chat::generic_error() ) );
		}

		$summary = $conv ? self::summarize( (int) $conv['id'] ) : '';
		if ( '' !== $summary ) {
			self::update( $id, array( 'summary' => $summary ) );
		}
		if ( $conv ) {
			/* translators: %d: enquiry number */
			SellAI_Svc_Conversations::add_message( (int) $conv['id'], 'assistant', sprintf( __( 'Enquiry #%d sent.', 'sell-ai-services' ), $id ), 'system' );
		}

		$enquiry = self::get( $id );
		self::notify_admin( $enquiry );
		if ( SellAI_Svc_Settings::get( 'customer_email', 0 ) && is_email( $enquiry['email'] ) ) {
			self::notify_customer( $enquiry );
		}

		/**
		 * Fires after an enquiry was saved and the e-mails were sent (Pro: webhooks, CRM, SMS).
		 *
		 * @param array $enquiry Enquiry row.
		 */
		do_action( 'sellai_svc_enquiry_created', $enquiry );

		wp_send_json_success( array( 'message' => self::confirm_message() ) );
	}

	/**
	 * The visitor typed a phone number or e-mail address in the chat. The widget does not
	 * send that message to OpenAI: it is only logged here and the conversation is marked as a lead,
	 * so the business can get back to the visitor even if the enquiry is never sent.
	 */
	public static function handle_contact(): void {
		if ( ! self::verify_nonce() ) {
			wp_send_json_error( array( 'code' => 'nonce' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$message  = isset( $_POST['message'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) ) : '';
		$contact  = isset( $_POST['contact'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['contact'] ) ) ) : '';
		$page_url = isset( $_POST['page_url'] ) ? esc_url_raw( wp_unslash( $_POST['page_url'] ), array( 'http', 'https' ) ) : '';
		// phpcs:enable
		$message = mb_substr( $message, 0, SellAI_Svc_Chat::MAX_LENGTH );
		if ( ! self::enabled() || '' === $message || '' === $contact || ( ! is_email( $contact ) && ! self::valid_phone( $contact ) ) ) {
			wp_send_json_success();
		}
		// Same per-visitor limits as chat messages, so the endpoint cannot be used to fill the log.
		$session_id = SellAI_Svc_Session::get_id();
		if ( null !== SellAI_Svc_Limits::check_visitor( $session_id ) ) {
			wp_send_json_success();
		}
		$conv_id = SellAI_Svc_Conversations::ensure( $session_id, $page_url, $message );
		SellAI_Svc_Conversations::add_message( $conv_id, 'user', $message, 'contact' );
		SellAI_Svc_Conversations::mark_lead( $conv_id, 2, $contact );
		wp_send_json_success();
	}

	// ── Helpers ────────────────────────────────────────────────────────────

	/**
	 * Phone format: digits, spaces, + ( ) - . and 6-15 digits.
	 *
	 * @param string $phone Phone.
	 */
	public static function valid_phone( string $phone ): bool {
		if ( ! preg_match( '/^\+?[0-9 ()\-.\/]{6,25}$/', $phone ) ) {
			return false;
		}
		$digits = strlen( (string) preg_replace( '/\D/', '', $phone ) );
		return $digits >= 6 && $digits <= 15;
	}

	/**
	 * Consent text (with the privacy policy link as HTML for the widget).
	 *
	 * @param bool $html Include the link markup.
	 */
	public static function consent_text( bool $html ): string {
		$business = '' !== trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) ) ? trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) ) : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: business name */
		$text = sprintf( __( 'I agree that %s may process my data to answer this enquiry.', 'sell-ai-services' ), $business );
		$url  = SellAI_Svc_Settings::privacy_url();
		if ( '' === $url ) {
			return $html ? esc_html( $text ) : $text;
		}
		if ( ! $html ) {
			/* translators: %s: privacy policy URL */
			return $text . ' ' . sprintf( __( 'Privacy policy: %s', 'sell-ai-services' ), $url );
		}
		return esc_html( $text ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy policy', 'sell-ai-services' ) . '</a>';
	}

	/**
	 * Confirmation shown in the chat.
	 */
	public static function confirm_message(): string {
		$msg = trim( (string) SellAI_Svc_Settings::get( 'confirm_message', '' ) );
		return '' !== $msg ? $msg : __( 'Thank you! We have received your enquiry and will contact you soon.', 'sell-ai-services' );
	}

	/**
	 * Chat transcript for AI tasks (visitor and assistant messages only).
	 *
	 * @param int $conversation_id Conversation.
	 * @param int $limit           Last N messages.
	 */
	private static function transcript( int $conversation_id, int $limit ): string {
		$lines = array();
		foreach ( SellAI_Svc_Conversations::messages( $conversation_id, $limit ) as $m ) {
			if ( 'user' === $m['role'] && 'contact' !== $m['source'] ) { // Contact details never go to OpenAI.
				$lines[] = 'Visitor: ' . $m['content'];
			} elseif ( 'ai' === $m['source'] ) {
				$lines[] = 'Assistant: ' . mb_substr( (string) $m['content'], 0, 1500 );
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Short AI summary of the conversation for the admin (site language).
	 *
	 * @param int $conversation_id Conversation.
	 */
	private static function summarize( int $conversation_id ): string {
		if ( ! SellAI_Svc_AI::ready() || SellAI_Svc_Limits::daily_limit_reached() ) {
			return '';
		}
		$transcript = self::transcript( $conversation_id, 20 );
		if ( '' === $transcript ) {
			return '';
		}
		SellAI_Svc_Limits::count_api_request();
		$result = SellAI_Svc_AI::chat(
			array(
				array(
					'role'    => 'user',
					'content' => 'Summarize this chat for the business owner in ' . SellAI_Svc_Prompt::site_language() . ". 2-4 short bullet points starting with \"- \": what the visitor needs, key details (scope, dates, budget, location) and open questions. No greeting.\n\nCHAT:\n" . $transcript,
				),
			),
			'You write short, factual summaries.',
			array( 'max_tokens' => 400, 'timeout' => 20 )
		);
		return null === $result['error'] ? mb_substr( sanitize_textarea_field( (string) $result['content'] ), 0, 2000 ) : '';
	}

	/**
	 * Header-safe display name.
	 *
	 * @param string $name Name.
	 */
	private static function header_name( string $name ): string {
		return trim( (string) preg_replace( '/[\r\n<>",;]+/', ' ', $name ) );
	}

	/**
	 * Notification to the business.
	 *
	 * @param array $e Enquiry row.
	 */
	public static function notify_admin( array $e ): bool {
		$labels = self::contact_labels();
		$link   = SellAI_Svc_Admin_Url::enquiry( (int) $e['id'] );
		/* translators: 1: service, 2: visitor name */
		$subject = '' !== $e['service'] ? sprintf( __( 'New enquiry: %1$s – %2$s', 'sell-ai-services' ), $e['service'], $e['name'] ) : sprintf( /* translators: %s: visitor name */ __( 'New enquiry from %s', 'sell-ai-services' ), $e['name'] );

		$rows = array( __( 'Name', 'sell-ai-services' ) => $e['name'] );
		if ( '' !== $e['phone'] ) {
			$rows[ __( 'Phone', 'sell-ai-services' ) ] = $e['phone'];
		}
		if ( '' !== $e['email'] ) {
			$rows[ __( 'E-mail', 'sell-ai-services' ) ] = $e['email'];
		}
		$rows[ __( 'Preferred contact', 'sell-ai-services' ) ] = $labels[ $e['contact_pref'] ] ?? $e['contact_pref'];
		if ( '' !== $e['service'] ) {
			$rows[ __( 'Service', 'sell-ai-services' ) ] = $e['service'];
		}
		foreach ( self::extra( $e ) as $item ) {
			$rows[ (string) $item['label'] ] = (string) $item['value'];
		}
		$blocks = array(
			array( 'title' => __( 'Details', 'sell-ai-services' ), 'text' => $e['details'] ),
			array( 'title' => __( 'Conversation summary (AI)', 'sell-ai-services' ), 'text' => $e['summary'] ),
		);
		$intro = __( 'A visitor sent an enquiry from the chat on your website.', 'sell-ai-services' );
		$reply = '' !== $e['email'] ? __( 'Reply to this e-mail to answer the visitor directly.', 'sell-ai-services' ) : '';

		$body   = array( $intro, '' );
		foreach ( $rows as $label => $value ) {
			$body[] = $label . ': ' . $value;
		}
		foreach ( $blocks as $block ) {
			if ( '' !== $block['text'] ) {
				$body[] = '';
				$body[] = $block['title'] . ':';
				$body[] = $block['text'];
			}
		}
		$body[] = '';
		$body[] = __( 'Enquiry and full conversation:', 'sell-ai-services' ) . ' ' . $link;
		if ( '' !== $reply ) {
			$body[] = $reply;
		}

		$headers = array();
		if ( is_email( $e['email'] ) ) {
			$headers[] = 'Reply-To: ' . self::header_name( $e['name'] ) . ' <' . $e['email'] . '>';
		}
		/**
		 * Filters the enquiry notification recipients (Pro: per-service addresses).
		 *
		 * @param string $to      Recipient(s).
		 * @param array  $enquiry Enquiry row.
		 */
		$to = apply_filters( 'sellai_svc_enquiry_recipients', SellAI_Svc_Settings::notify_email(), $e );
		return SellAI_Svc_Email::send(
			$to,
			$subject,
			array(
				'title'  => __( 'New enquiry', 'sell-ai-services' ),
				'intro'  => $intro,
				'rows'   => $rows,
				'blocks' => $blocks,
				'button' => array( 'label' => __( 'Open the enquiry', 'sell-ai-services' ), 'url' => $link ),
				'note'   => $reply,
				'footer' => __( 'Sent by Sell.AI Assistant for Services from your website.', 'sell-ai-services' ),
			),
			implode( "\n", $body ),
			$headers
		);
	}

	/**
	 * Confirmation to the visitor.
	 *
	 * @param array $e Enquiry row.
	 */
	public static function notify_customer( array $e ): bool {
		$business = '' !== trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) ) ? trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) ) : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject  = trim( (string) SellAI_Svc_Settings::get( 'customer_subject', '' ) );
		$subject  = '' !== $subject ? $subject : __( 'We have received your enquiry', 'sell-ai-services' );
		$body     = trim( (string) SellAI_Svc_Settings::get( 'customer_body', '' ) );
		if ( '' === $body ) {
			/* translators: {name} and {business} are placeholders, keep them. */
			$body = __( "Hello {name},\n\nthank you for your enquiry. We will get back to you as soon as possible.\n\n{business}", 'sell-ai-services' );
		}
		$body = str_replace( array( '{name}', '{business}' ), array( $e['name'], $business ), $body );
		$sent = trim( ( '' !== $e['service'] ? $e['service'] . "\n" : '' ) . $e['details'] );
		$text = $body . ( '' !== $sent ? "\n\n---\n" . $sent : '' );
		$headers = array( 'Reply-To: ' . self::header_name( $business ) . ' <' . SellAI_Svc_Settings::notify_email() . '>' );
		return SellAI_Svc_Email::send(
			$e['email'],
			$subject,
			array(
				'title'  => $subject,
				'intro'  => $body,
				'blocks' => array( array( 'title' => __( 'Your enquiry', 'sell-ai-services' ), 'text' => $sent ) ),
				'footer' => $business . ' · ' . (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
			),
			$text,
			$headers
		);
	}

	// ── Privacy tools (Tools → Export / Erase Personal Data) ──────────────

	/**
	 * Register the exporter.
	 *
	 * @param array $exporters Exporters.
	 */
	public static function register_exporter( array $exporters ): array {
		$exporters['sell-ai-services'] = array(
			'exporter_friendly_name' => __( 'AI Assistant enquiries', 'sell-ai-services' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register the eraser.
	 *
	 * @param array $erasers Erasers.
	 */
	public static function register_eraser( array $erasers ): array {
		$erasers['sell-ai-services'] = array(
			'eraser_friendly_name' => __( 'AI Assistant enquiries', 'sell-ai-services' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export enquiries of an e-mail address.
	 *
	 * @param string $email E-mail.
	 */
	public static function export( string $email ): array {
		$items = array();
		foreach ( self::query( array( 'email' => $email, 'per_page' => 0 ) ) as $e ) {
			$items[] = array(
				'group_id'    => 'sellai-svc-enquiries',
				'group_label' => __( 'AI Assistant enquiries', 'sell-ai-services' ),
				'item_id'     => 'sellai-svc-enquiry-' . $e['id'],
				'data'        => array(
					array( 'name' => __( 'Date', 'sell-ai-services' ), 'value' => $e['created_at'] ),
					array( 'name' => __( 'Name', 'sell-ai-services' ), 'value' => $e['name'] ),
					array( 'name' => __( 'Phone', 'sell-ai-services' ), 'value' => $e['phone'] ),
					array( 'name' => __( 'E-mail', 'sell-ai-services' ), 'value' => $e['email'] ),
					array( 'name' => __( 'Service', 'sell-ai-services' ), 'value' => $e['service'] ),
					array( 'name' => __( 'Details', 'sell-ai-services' ), 'value' => $e['details'] ),
				),
			);
			foreach ( self::extra( $e ) as $item ) {
				$items[ count( $items ) - 1 ]['data'][] = array( 'name' => $item['label'], 'value' => $item['value'] );
			}
		}
		foreach ( SellAI_Svc_Conversations::ids_by_contact( $email ) as $conv_id ) {
			$conv = SellAI_Svc_Conversations::get( $conv_id );
			if ( ! $conv ) {
				continue;
			}
			$items[] = array(
				'group_id'    => 'sellai-svc-enquiries',
				'group_label' => __( 'AI Assistant enquiries', 'sell-ai-services' ),
				'item_id'     => 'sellai-svc-conversation-' . $conv_id,
				'data'        => array(
					array( 'name' => __( 'Date', 'sell-ai-services' ), 'value' => $conv['last_at'] ),
					array( 'name' => __( 'Contact typed in the chat', 'sell-ai-services' ), 'value' => $conv['lead_contact'] ),
				),
			);
		}
		return array( 'data' => $items, 'done' => true );
	}

	/**
	 * Erase enquiries of an e-mail address (and their conversations).
	 *
	 * @param string $email E-mail.
	 */
	public static function erase( string $email ): array {
		$rows  = self::query( array( 'email' => $email, 'per_page' => 0 ) );
		$convs = array_filter( array_map( 'intval', wp_list_pluck( $rows, 'conversation_id' ) ) );
		$convs = array_unique( array_merge( $convs, SellAI_Svc_Conversations::ids_by_contact( $email ) ) );
		if ( $convs ) {
			SellAI_Svc_Conversations::delete( $convs );
		}
		$removed = self::delete( array_map( 'intval', wp_list_pluck( $rows, 'id' ) ) ) + count( $convs );
		return array( 'items_removed' => $removed > 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
}

/**
 * Admin URLs that front-end code (e-mails) needs without loading the admin classes.
 */
class SellAI_Svc_Admin_Url {

	/**
	 * Enquiry detail URL.
	 *
	 * @param int $id Enquiry ID.
	 */
	public static function enquiry( int $id ): string {
		return add_query_arg( array( 'page' => 'sellai-services', 'tab' => 'enquiries', 'enquiry' => $id ), admin_url( 'admin.php' ) );
	}
}
