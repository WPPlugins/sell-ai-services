<?php
/**
 * Knowledge base: text entries imported from the site's pages or written by hand.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores knowledge entries, imports pages as text and picks the entries that
 * go into the prompt. Free: plain text import, keyword relevance. The Pro
 * add-on replaces the selection with semantic search (filter
 * 'sellai_svc_knowledge_select') and adds AI extraction.
 */
class SellAI_Svc_Knowledge {

	/** Prompt budget for knowledge text, in characters (about 4-5k tokens). */
	const CHAR_BUDGET = 16000;

	/** Max characters stored per entry. */
	const MAX_CONTENT = 60000;

	/** @var string Visitor query for the current prompt. */
	private static $query = '';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'sellai_svc_business_data', array( __CLASS__, 'prompt_part' ), 30 );
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_delete_post' ) );
	}

	/**
	 * Set the visitor's question used to pick relevant entries.
	 *
	 * @param string $query Recent visitor messages.
	 */
	public static function set_query( string $query ): void {
		self::$query = $query;
	}

	// ── Storage ────────────────────────────────────────────────────────────

	/**
	 * One entry.
	 *
	 * @param int $id ID.
	 */
	public static function get( int $id ): ?array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'knowledge' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Entry imported from a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function find_by_post( int $post_id ): ?array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'knowledge' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE source_type = 'post' AND source_id = %d", $table, $post_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * IDs of posts already imported.
	 */
	public static function imported_post_ids(): array {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'knowledge' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- plugin table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT source_id FROM %i WHERE source_type = 'post'", $table ) ) );
	}

	/**
	 * All entries (admin list), optional filters.
	 *
	 * @param array $args active (0|1), search, changed.
	 */
	public static function all( array $args = array() ): array {
		global $wpdb;
		$active = isset( $args['active'] ) ? (int) $args['active'] : -1;
		$search = (string) ( $args['search'] ?? '' );
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %d = -1 OR active = %d ) AND ( %d = 0 OR source_changed = 1 ) AND ( %s = '' OR title LIKE %s OR content LIKE %s ) ORDER BY title ASC",
				SellAI_Svc_DB::table( 'knowledge' ),
				$active,
				$active,
				empty( $args['changed'] ) ? 0 : 1,
				$search,
				$like,
				$like
			),
			ARRAY_A
		);
	}

	/**
	 * Insert or update an entry.
	 *
	 * @param array $data id?, title, content, source_type, source_id, source_url, source_hash, active.
	 * @return int ID.
	 */
	public static function save( array $data ): int {
		global $wpdb;
		$table = SellAI_Svc_DB::table( 'knowledge' );
		$now   = current_time( 'mysql', true );
		$row   = array(
			'title'      => mb_substr( sanitize_text_field( (string) ( $data['title'] ?? '' ) ), 0, 250 ),
			'content'    => mb_substr( sanitize_textarea_field( (string) ( $data['content'] ?? '' ) ), 0, self::MAX_CONTENT ),
			'active'     => empty( $data['active'] ) ? 0 : 1,
			'updated_at' => $now,
		);
		foreach ( array( 'source_type', 'source_id', 'source_url', 'source_hash', 'source_changed' ) as $key ) {
			if ( array_key_exists( $key, $data ) ) {
				$row[ $key ] = $data[ $key ];
			}
		}
		$id = (int) ( $data['id'] ?? 0 );
		if ( $id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			$wpdb->update( $table, $row, array( 'id' => $id ) );
		} else {
			$row['created_at'] = $now;
			$row              += array( 'source_type' => 'manual', 'source_id' => 0, 'source_url' => '', 'source_hash' => '', 'source_changed' => 0 );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			$id = $wpdb->insert( $table, $row ) ? (int) $wpdb->insert_id : 0;
		}
		if ( $id > 0 && empty( $data['source_changed'] ) ) {
			/**
			 * Fires after an entry's text was saved or imported (Pro: embeddings, AI extraction).
			 *
			 * @param int $id Entry ID.
			 */
			do_action( 'sellai_svc_knowledge_saved', $id );
		}
		return $id;
	}

	/**
	 * Set active flag.
	 *
	 * @param int[] $ids    IDs.
	 * @param bool  $active Active.
	 */
	public static function set_active( array $ids, bool $active ): void {
		$ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return;
		}
		global $wpdb;
		foreach ( $ids as $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			$wpdb->update( SellAI_Svc_DB::table( 'knowledge' ), array( 'active' => $active ? 1 : 0 ), array( 'id' => $id ), array( '%d' ), array( '%d' ) );
		}
		do_action( 'sellai_svc_knowledge_active_changed', $ids, $active );
	}

	/**
	 * Delete entries.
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
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- plugin table.
			$deleted += (int) $wpdb->delete( SellAI_Svc_DB::table( 'knowledge' ), array( 'id' => $id ), array( '%d' ) );
		}
		/**
		 * Fires after entries were deleted.
		 *
		 * @param int[] $ids Entry IDs.
		 */
		do_action( 'sellai_svc_knowledge_deleted', $ids );
		return $deleted;
	}

	// ── Import ─────────────────────────────────────────────────────────────

	/**
	 * Post types that can be imported (public, with a front-end view).
	 */
	public static function post_types(): array {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		/**
		 * Filters the post types offered for import.
		 *
		 * @param WP_Post_Type[] $types Post types.
		 */
		return (array) apply_filters( 'sellai_svc_knowledge_post_types', $types );
	}

	/**
	 * Whether a post may be imported: published, public, no password.
	 *
	 * @param WP_Post|null $post Post.
	 */
	public static function importable( $post ): bool {
		return $post instanceof WP_Post
			&& 'publish' === $post->post_status
			&& '' === $post->post_password
			&& isset( self::post_types()[ $post->post_type ] );
	}

	/**
	 * Import a post (or refresh its entry). New entries are active.
	 *
	 * @param int $post_id Post ID.
	 * @return int|WP_Error Entry ID.
	 */
	public static function import_post( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! self::importable( $post ) ) {
			return new WP_Error( 'sellai_svc_kb_not_public', __( 'Only published pages without a password can be imported.', 'sell-ai-services' ) );
		}
		$text = self::post_text( $post );
		if ( '' === $text ) {
			return new WP_Error( 'sellai_svc_kb_empty', __( 'No text found on this page.', 'sell-ai-services' ) );
		}
		$existing = self::find_by_post( $post_id );
		return self::save(
			array(
				'id'             => $existing ? (int) $existing['id'] : 0,
				'title'          => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
				'content'        => $text,
				'source_type'    => 'post',
				'source_id'      => $post_id,
				'source_url'     => (string) get_permalink( $post ),
				'source_hash'    => md5( $text ),
				'source_changed' => 0,
				'active'         => $existing ? (int) $existing['active'] : 1,
			)
		);
	}

	/**
	 * Visible text of a post. The rendered page is fetched first, so content from
	 * page builders (Elementor, Divi, WPBakery…) is included; if that fails the
	 * post content is rendered with the_content.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function post_text( WP_Post $post ): string {
		$text = '';
		$url  = get_permalink( $post );
		if ( $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 20,
					'redirection' => 3,
					'headers'     => array( 'Accept' => 'text/html' ),
					'user-agent'  => 'SellAI-Services-Knowledge/' . SELLAI_SVC_VERSION . '; ' . home_url( '/' ),
				)
			);
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$text = self::html_to_text( (string) wp_remote_retrieve_body( $response ), true );
			}
		}
		if ( mb_strlen( $text ) < 40 ) {
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- needed by the_content filters; restored below.
			setup_postdata( $post );
			$html = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
			wp_reset_postdata();
			$fallback = self::html_to_text( (string) $html, false );
			if ( mb_strlen( $fallback ) > mb_strlen( $text ) ) {
				$text = $fallback;
			}
		}
		return mb_substr( $text, 0, self::MAX_CONTENT );
	}

	/**
	 * Convert HTML to readable text with headings and lists.
	 *
	 * @param string $html      HTML.
	 * @param bool   $full_page Whole page: keep only the main content area.
	 */
	public static function html_to_text( string $html, bool $full_page ): string {
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) {
			return trim( wp_strip_all_tags( $html ) );
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$xpath = new DOMXPath( $doc );

		// Remove non-content elements.
		$remove = '//script|//style|//noscript|//svg|//iframe|//form|//template|//button|//select|//*[@aria-hidden="true"]|//*[@hidden]';
		if ( $full_page ) {
			$remove .= '|//header|//footer|//nav|//aside|//*[@role="navigation"]|//*[@role="banner"]|//*[@role="contentinfo"]'
				. '|//*[contains(concat(" ",normalize-space(@class)," ")," screen-reader-text ")]'
				. '|//*[contains(@class,"cookie")]|//*[contains(@id,"cookie")]|//*[@id="wpadminbar"]';
		}
		foreach ( iterator_to_array( $xpath->query( $remove ) ) as $node ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
		}

		$root = null;
		if ( $full_page ) {
			foreach ( array( '//main', '//*[@role="main"]', '//article', '//*[@id="content"]', '//*[contains(@class,"entry-content")]', '//body' ) as $q ) {
				$found = $xpath->query( $q );
				if ( $found && $found->length > 0 ) {
					$root = $found->item( 0 );
					break;
				}
			}
		}
		if ( ! $root ) {
			$body = $doc->getElementsByTagName( 'body' );
			$root = $body->length ? $body->item( 0 ) : $doc->documentElement;
		}
		if ( ! $root ) {
			return '';
		}

		$out = self::node_text( $root );
		$out = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $out );
		$out = preg_replace( "/ *\n */", "\n", (string) $out );
		$out = preg_replace( "/\n{3,}/", "\n\n", (string) $out );
		return trim( (string) $out );
	}

	/**
	 * Text of a DOM node, recursively.
	 *
	 * @param DOMNode $node Node.
	 */
	private static function node_text( DOMNode $node ): string {
		if ( XML_TEXT_NODE === $node->nodeType ) {
			return (string) preg_replace( '/\s+/u', ' ', $node->textContent );
		}
		if ( XML_ELEMENT_NODE !== $node->nodeType ) {
			return '';
		}
		$tag   = strtolower( $node->nodeName );
		$inner = '';
		foreach ( $node->childNodes as $child ) {
			$inner .= self::node_text( $child );
		}
		switch ( $tag ) {
			case 'h1':
			case 'h2':
			case 'h3':
			case 'h4':
			case 'h5':
			case 'h6':
				return "\n\n## " . trim( $inner ) . "\n";
			case 'li':
				return "\n- " . trim( $inner );
			case 'br':
				return "\n";
			case 'tr':
				return "\n" . trim( $inner, " |\t" );
			case 'td':
			case 'th':
				return trim( $inner ) . ' | ';
			case 'p':
			case 'div':
			case 'section':
			case 'article':
			case 'ul':
			case 'ol':
			case 'table':
			case 'dl':
			case 'blockquote':
			case 'figure':
				return "\n" . $inner . "\n";
			case 'dt':
				return "\n" . trim( $inner ) . ': ';
			default:
				return $inner;
		}
	}

	/**
	 * Mark an imported page as changed when it is saved.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post.
	 */
	public static function on_save_post( int $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$entry = self::find_by_post( $post_id );
		if ( $entry && ! (int) $entry['source_changed'] ) {
			self::save( array( 'id' => (int) $entry['id'], 'title' => $entry['title'], 'content' => $entry['content'], 'active' => (int) $entry['active'], 'source_changed' => 1 ) );
		}
		if ( $entry ) {
			/**
			 * Fires when an imported page was saved, trashed or deleted (Pro: automatic re-import).
			 *
			 * @param int   $post_id Post ID.
			 * @param array $entry   Knowledge entry.
			 */
			do_action( 'sellai_svc_source_changed', $post_id, $entry );
		}
	}

	/**
	 * Mark the entry when its page is trashed or deleted.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete_post( $post_id ): void {
		self::on_save_post( (int) $post_id, get_post( (int) $post_id ) );
	}

	// ── Prompt ─────────────────────────────────────────────────────────────

	/**
	 * Add the relevant knowledge to the BUSINESS DATA block.
	 *
	 * @param array $parts Parts.
	 */
	public static function prompt_part( array $parts ): array {
		$entries = self::all( array( 'active' => 1 ) );
		if ( ! $entries ) {
			return $parts;
		}
		$chunks = array();
		foreach ( $entries as $e ) {
			foreach ( self::chunks( (string) $e['content'] ) as $i => $text ) {
				$chunks[] = array(
					'entry' => (int) $e['id'],
					'order' => $i,
					'title' => (string) $e['title'],
					'url'   => (string) $e['source_url'],
					'text'  => $text,
				);
			}
		}

		/**
		 * Filters the knowledge chunks put into the prompt (Pro: semantic search).
		 *
		 * @param array|null $selected null = use the default keyword selection.
		 * @param array      $chunks   All chunks: entry, order, title, url, text.
		 * @param string     $query    Recent visitor messages.
		 * @param int        $budget   Character budget.
		 */
		$selected = apply_filters( 'sellai_svc_knowledge_select', null, $chunks, self::$query, self::CHAR_BUDGET );
		if ( ! is_array( $selected ) ) {
			$selected = self::select( $chunks, self::$query, self::CHAR_BUDGET );
		}
		if ( ! $selected ) {
			return $parts;
		}

		// Group by entry, keep the original order inside each entry.
		usort(
			$selected,
			static function ( $a, $b ) {
				return array( $a['entry'], $a['order'] ) <=> array( $b['entry'], $b['order'] );
			}
		);
		$out  = array( '### Information from the website' );
		$last = 0;
		foreach ( $selected as $c ) {
			if ( $c['entry'] !== $last ) {
				$out[] = '';
				$out[] = '#### ' . $c['title'] . ( '' !== $c['url'] ? ' (source: ' . $c['url'] . ')' : '' );
				$last  = $c['entry'];
			}
			$out[] = $c['text'];
		}
		$parts['knowledge'] = implode( "\n", $out );
		return $parts;
	}

	/**
	 * Split text into chunks of about 1500 characters on paragraph boundaries.
	 *
	 * @param string $text Text.
	 */
	public static function chunks( string $text ): array {
		$paras  = preg_split( "/\n\s*\n/", trim( $text ) );
		$chunks = array();
		$buf    = '';
		foreach ( (array) $paras as $p ) {
			$p = trim( (string) $p );
			if ( '' === $p ) {
				continue;
			}
			while ( mb_strlen( $p ) > 2000 ) {
				if ( '' !== $buf ) {
					$chunks[] = $buf;
					$buf      = '';
				}
				$chunks[] = mb_substr( $p, 0, 1500 );
				$p        = mb_substr( $p, 1500 );
			}
			if ( '' !== $buf && mb_strlen( $buf ) + mb_strlen( $p ) > 1500 ) {
				$chunks[] = $buf;
				$buf      = '';
			}
			$buf .= ( '' === $buf ? '' : "\n\n" ) . $p;
		}
		if ( '' !== $buf ) {
			$chunks[] = $buf;
		}
		return $chunks;
	}

	/**
	 * Default selection: everything when it fits, otherwise the chunks that share
	 * the most words with the visitor's question.
	 *
	 * @param array  $chunks Chunks.
	 * @param string $query  Query.
	 * @param int    $budget Budget in characters.
	 */
	public static function select( array $chunks, string $query, int $budget ): array {
		$total = array_sum(
			array_map(
				static function ( $c ) {
					return mb_strlen( $c['text'] );
				},
				$chunks
			)
		);
		if ( $total <= $budget ) {
			return $chunks;
		}
		$terms = self::terms( $query );
		foreach ( $chunks as $i => $c ) {
			$score = 0.0;
			if ( $terms ) {
				$words = array_count_values( self::terms( $c['text'] ) );
				$title = self::terms( $c['title'] );
				foreach ( array_unique( $terms ) as $t ) {
					$score += min( 3, $words[ $t ] ?? 0 );
					$score += in_array( $t, $title, true ) ? 2 : 0;
				}
			}
			$chunks[ $i ]['score'] = $score - $c['order'] * 0.01; // Ties: earlier chunks first.
		}
		usort(
			$chunks,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);
		$out  = array();
		$used = 0;
		foreach ( $chunks as $c ) {
			$len = mb_strlen( $c['text'] );
			if ( $used + $len > $budget ) {
				continue;
			}
			$out[] = $c;
			$used += $len;
		}
		return $out;
	}

	/**
	 * Normalised word stems (lowercase, no accents, first 5 letters) for matching
	 * inflected forms, e.g. "malowanie" / "malowania".
	 *
	 * @param string $text Text.
	 */
	private static function terms( string $text ): array {
		$text  = mb_strtolower( remove_accents( $text ) );
		$words = preg_split( '/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $words as $w ) {
			if ( mb_strlen( $w ) >= 3 ) {
				$out[] = mb_substr( $w, 0, 5 );
			}
		}
		return $out;
	}
}
