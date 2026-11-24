<?php
/**
 * Conversation log (also the source of the chat history sent to OpenAI).
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores conversations and their messages.
 */
class SellAI_Svc_Conversations {

	/**
	 * Conversation row for a session, or null.
	 *
	 * @param string $session_id Session.
	 */
	public static function find_by_session( string $session_id ): ?array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'conversations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE session_id = %s', $table, $session_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Conversation row by ID, or null.
	 *
	 * @param int $id ID.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'conversations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Get or create the conversation for a session.
	 *
	 * @param string $session_id    Session.
	 * @param string $page_url      Page where the chat started.
	 * @param string $first_message First visitor message.
	 * @return int Conversation ID (0 on failure).
	 */
	public static function ensure( string $session_id, string $page_url, string $first_message ): int {
		$row = self::find_by_session( $session_id );
		if ( $row ) {
			return (int) $row['id'];
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin table.
		$ok = $wpdb->insert(
			SellAI_Svc_DB::table( 'conversations' ),
			array(
				'session_id'    => $session_id,
				'user_id'       => get_current_user_id(),
				'page_url'      => mb_substr( $page_url, 0, 500 ),
				'first_message' => mb_substr( $first_message, 0, 250 ),
				'message_count' => 0,
				'tokens'        => 0,
				'started_at'    => $now,
				'last_at'       => $now,
			)
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Append a message.
	 *
	 * @param int    $conversation_id Conversation.
	 * @param string $role            user|assistant.
	 * @param string $content         Text.
	 * @param string $source          ai|system|error (how the reply was produced).
	 * @param int    $tokens          Tokens used.
	 */
	public static function add_message( int $conversation_id, string $role, string $content, string $source = 'ai', int $tokens = 0 ): void {
		if ( $conversation_id <= 0 ) {
			return;
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- plugin table.
		$wpdb->insert(
			SellAI_Svc_DB::table( 'messages' ),
			array(
				'conversation_id' => $conversation_id,
				'role'            => $role,
				'content'         => $content,
				'source'          => $source,
				'tokens'          => max( 0, $tokens ),
				'created_at'      => $now,
			)
		);
		$table = SellAI_Svc_DB::table( 'conversations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET message_count = message_count + 1, tokens = tokens + %d, last_at = %s WHERE id = %d', $table, max( 0, $tokens ), $now, $conversation_id ) );
	}

	/**
	 * Messages of a conversation, oldest first.
	 *
	 * @param int $conversation_id Conversation.
	 * @param int $limit           0 = all, otherwise the most recent N.
	 */
	public static function messages( int $conversation_id, int $limit = 0 ): array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'messages' );
		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id DESC LIMIT %d', $table, $conversation_id, $limit ), ARRAY_A );
			return array_reverse( (array) $rows );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d ORDER BY id ASC', $table, $conversation_id ), ARRAY_A );
	}

	/**
	 * Recent history for OpenAI: user and AI replies only (no error notices).
	 *
	 * @param int $conversation_id Conversation.
	 */
	public static function history( int $conversation_id ): array {
		if ( $conversation_id <= 0 ) {
			return array();
		}
		$turns = max( 1, (int) SellAI_Svc_Settings::get( 'history_turns', 8 ) );
		$out   = array();
		foreach ( self::messages( $conversation_id, $turns * 2 ) as $m ) {
			// Contact details typed in the chat ('contact') stay on the site and never go to OpenAI.
			if ( ( 'user' === $m['role'] && 'contact' !== $m['source'] ) || ( 'assistant' === $m['role'] && 'ai' === $m['source'] ) ) {
				$out[] = array( 'role' => $m['role'], 'content' => $m['content'] );
			}
		}
		return $out;
	}

	/**
	 * Mark a conversation as a lead: 1 = the assistant offered the contact form,
	 * 2 = the visitor typed a phone number or e-mail address in the chat.
	 * The level only goes up; the contact is kept once known.
	 *
	 * @param int    $conversation_id Conversation.
	 * @param int    $level           1 or 2.
	 * @param string $contact         Phone or e-mail typed by the visitor.
	 */
	public static function mark_lead( int $conversation_id, int $level, string $contact = '' ): void {
		if ( $conversation_id <= 0 ) {
			return;
		}
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'conversations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET lead_level = CASE WHEN lead_level < %d THEN %d ELSE lead_level END WHERE id = %d', $table, $level, $level, $conversation_id ) );
		if ( '' !== $contact ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			$wpdb->update( $table, array( 'lead_contact' => mb_substr( $contact, 0, 190 ) ), array( 'id' => $conversation_id ), array( '%s' ), array( '%d' ) );
		}
	}

	/**
	 * Missed leads: the visitor wanted contact, but no enquiry was sent.
	 *
	 * @param string $since GMT datetime, '' for all.
	 */
	public static function count_missed( string $since = '' ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin tables.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE lead_level > 0 AND id NOT IN ( SELECT conversation_id FROM %i ) AND ( %s = '' OR last_at >= %s )", SellAI_Svc_DB::table( 'conversations' ), SellAI_Svc_DB::table( 'enquiries' ), $since, $since ) );
	}

	/**
	 * Conversations where the visitor typed this phone number or e-mail address (privacy tools).
	 *
	 * @param string $contact Phone or e-mail.
	 * @return int[]
	 */
	public static function ids_by_contact( string $contact ): array {
		if ( '' === $contact ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE lead_contact = %s', SellAI_Svc_DB::table( 'conversations' ), $contact ) ) );
	}

	/**
	 * Whether an enquiry was sent from a conversation.
	 *
	 * @param int $conversation_id Conversation.
	 */
	public static function has_enquiry( int $conversation_id ): bool {
		return SellAI_Svc_Enquiries::count( array( 'conversation_id' => $conversation_id ) ) > 0;
	}

	/**
	 * Admin list query.
	 *
	 * @param array $args search, missed (bool), per_page, page, orderby, order.
	 * @return array{rows:array,total:int}
	 */
	public static function query( array $args ): array {
		global $wpdb;
		$table    = SellAI_Svc_DB::table( 'conversations' );
		$msgs     = SellAI_Svc_DB::table( 'messages' );
		$per_page = max( 1, (int) ( $args['per_page'] ?? 20 ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$orderby  = in_array( $args['orderby'] ?? '', array( 'last_at', 'started_at', 'message_count' ), true ) ? $args['orderby'] : 'last_at';
		$asc      = 'ASC' === strtoupper( (string) ( $args['order'] ?? '' ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );
		$like     = '%' . $wpdb->esc_like( $search ) . '%';
		$missed   = empty( $args['missed'] ) ? 0 : 1;
		$enq      = SellAI_Svc_DB::table( 'enquiries' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- plugin tables.
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR id IN ( SELECT conversation_id FROM %i WHERE content LIKE %s ) ) AND ( %d = 0 OR ( lead_level > 0 AND id NOT IN ( SELECT conversation_id FROM %i ) ) )",
				$table,
				$search,
				$msgs,
				$like,
				$missed,
				$enq
			)
		);
		$offset = ( $page - 1 ) * $per_page;
		if ( $asc ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %s = '' OR id IN ( SELECT conversation_id FROM %i WHERE content LIKE %s ) ) AND ( %d = 0 OR ( lead_level > 0 AND id NOT IN ( SELECT conversation_id FROM %i ) ) ) ORDER BY %i ASC LIMIT %d OFFSET %d",
					$table,
					$search,
					$msgs,
					$like,
					$missed,
					$enq,
					$orderby,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %s = '' OR id IN ( SELECT conversation_id FROM %i WHERE content LIKE %s ) ) AND ( %d = 0 OR ( lead_level > 0 AND id NOT IN ( SELECT conversation_id FROM %i ) ) ) ORDER BY %i DESC LIMIT %d OFFSET %d",
					$table,
					$search,
					$msgs,
					$like,
					$missed,
					$enq,
					$orderby,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}
		// phpcs:enable

		return array( 'rows' => (array) $rows, 'total' => $total );
	}

	/**
	 * Delete conversations with their messages.
	 *
	 * @param int[] $ids IDs.
	 */
	public static function delete( array $ids ): int {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		global $wpdb;
		$deleted = 0;
		foreach ( $ids as $id ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- plugin tables.
			$wpdb->delete( SellAI_Svc_DB::table( 'messages' ), array( 'conversation_id' => $id ), array( '%d' ) );
			$deleted += (int) $wpdb->delete( SellAI_Svc_DB::table( 'conversations' ), array( 'id' => $id ), array( '%d' ) );
			// phpcs:enable
		}
		return $deleted;
	}

	/**
	 * Daily cron: delete conversations older than the retention setting.
	 */
	public static function cleanup(): void {
		$days = (int) SellAI_Svc_Settings::get( 'log_retention_days', 90 );
		if ( $days <= 0 ) {
			return;
		}
		global $wpdb;
		$table  = SellAI_Svc_DB::table( 'conversations' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE last_at < %s LIMIT 500', $table, $cutoff ) );
		self::delete( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * Counts for the Start tab.
	 *
	 * @return array{today:int,week:int,total:int}
	 */
	public static function stats(): array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'conversations' );
		$today = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'Y-m-d' ) . ' 00:00:00' ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
		$week  = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$out = array(
			'today' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE started_at >= %s', $table, $today ) ),
			'week'  => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE started_at >= %s', $table, $week ) ),
			'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ),
		);
		// phpcs:enable
		return $out;
	}
}
