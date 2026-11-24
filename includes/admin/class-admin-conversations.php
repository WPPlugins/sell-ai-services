<?php
/**
 * Conversations tab: list (WP_List_Table) and detail view.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List table of conversations.
 */
class SellAI_Svc_Conversations_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'conversation',
				'plural'   => 'conversations',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 */
	public function get_columns() {
		return array(
			'cb'            => '<input type="checkbox">',
			'first_message' => __( 'First message', 'sell-ai-services' ),
			'lead'          => __( 'Contact', 'sell-ai-services' ),
			'message_count' => __( 'Messages', 'sell-ai-services' ),
			'page_url'      => __( 'Page', 'sell-ai-services' ),
			'last_at'       => __( 'Last message', 'sell-ai-services' ),
		);
	}

	/**
	 * Sortable columns.
	 */
	protected function get_sortable_columns() {
		return array(
			'message_count' => array( 'message_count', true ),
			'last_at'       => array( 'last_at', true ),
		);
	}

	/**
	 * Bulk actions.
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'sell-ai-services' ) );
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$per_page = 20;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$result = SellAI_Svc_Conversations::query(
			array(
				'search'   => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
				'missed'   => self::missed_view(),
				'orderby'  => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'last_at',
				'order'    => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'desc',
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		// phpcs:enable
		$this->items           = $result['rows'];
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'first_message' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			)
		);
	}

	/**
	 * Whether the "Missed contacts" view is selected.
	 */
	public static function missed_view(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_REQUEST['view'] ) && 'missed' === sanitize_key( wp_unslash( $_REQUEST['view'] ) );
	}

	/**
	 * All | Missed contacts.
	 */
	protected function get_views() {
		$missed = SellAI_Svc_Conversations::count_missed();
		$on     = self::missed_view();
		return array(
			'all'    => '<a href="' . esc_url( SellAI_Svc_Admin::url( 'conversations' ) ) . '"' . ( $on ? '' : ' class="current" aria-current="page"' ) . '>' . esc_html__( 'All', 'sell-ai-services' ) . '</a>',
			'missed' => '<a href="' . esc_url( SellAI_Svc_Admin::url( 'conversations', array( 'view' => 'missed' ) ) ) . '"' . ( $on ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html__( 'Missed contacts', 'sell-ai-services' ) . ' <span class="count">(' . esc_html( number_format_i18n( $missed ) ) . ')</span></a>',
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) $item['id'] ) . '">';
	}

	/**
	 * First message with row actions.
	 *
	 * @param array $item Row.
	 */
	protected function column_first_message( $item ) {
		$url   = SellAI_Svc_Admin::url( 'conversations', array( 'conversation' => (int) $item['id'] ) );
		$text  = '' !== $item['first_message'] ? $item['first_message'] : __( '(no messages)', 'sell-ai-services' );
		$out   = '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( wp_trim_words( $text, 14 ) ) . '</a></strong>';
		$out  .= $this->row_actions( array( 'view' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'sell-ai-services' ) . '</a>' ) );
		return $out;
	}

	/**
	 * Default column output.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'lead':
				return SellAI_Svc_Admin_Conversations::lead_badge( $item );
			case 'message_count':
				return esc_html( number_format_i18n( (int) $item['message_count'] ) );
			case 'page_url':
				if ( '' === $item['page_url'] ) {
					return '—';
				}
				$path = wp_parse_url( $item['page_url'], PHP_URL_PATH );
				return '<a href="' . esc_url( $item['page_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $path ? $path : '/' ) . '</a>';
			case 'last_at':
				return esc_html( SellAI_Svc_Admin_Conversations::date( (string) $item['last_at'] ) );
		}
		return '';
	}

	/**
	 * Select all / Deselect all above the table.
	 *
	 * @param string $which top|bottom.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' === $which && $this->has_items() ) {
			echo '<div class="alignleft actions">';
			SellAI_Svc_Admin::check_buttons();
			echo '</div>';
		}
	}

	/**
	 * Message when empty.
	 */
	public function no_items() {
		if ( self::missed_view() ) {
			esc_html_e( 'No missed contacts. Every visitor who wanted to be contacted sent an enquiry.', 'sell-ai-services' );
			return;
		}
		esc_html_e( 'No conversations yet.', 'sell-ai-services' );
	}
}

/**
 * Renders the Conversations tab and handles bulk deletion.
 */
class SellAI_Svc_Admin_Conversations {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
	}

	/**
	 * A chat message as safe HTML: escaped text with **bold**, links and line breaks.
	 *
	 * @param string $text Message.
	 */
	public static function text( string $text ): string {
		$html = esc_html( $text );
		$html = (string) preg_replace( '/\*\*([^*\n]{1,300})\*\*/', '<strong>$1</strong>', $html );
		$html = (string) preg_replace_callback(
			'/\[([^\]\n]{1,200})\]\((https?:\/\/[^\s)]{1,500})\)/',
			static function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '" target="_blank" rel="noopener nofollow">' . $m[1] . '</a>';
			},
			$html
		);
		return nl2br( $html );
	}

	/**
	 * Contact status of a conversation: enquiry sent, contact typed in the chat, or wanted contact.
	 *
	 * @param array $conv Conversation row.
	 */
	public static function lead_badge( array $conv ): string {
		$lead = (int) ( $conv['lead_level'] ?? 0 );
		if ( $lead > 0 && SellAI_Svc_Conversations::has_enquiry( (int) $conv['id'] ) ) {
			return '<span class="sellai-svc-lead is-sent">' . esc_html__( 'Enquiry sent', 'sell-ai-services' ) . '</span>';
		}
		if ( 2 === $lead ) {
			return '<span class="sellai-svc-lead is-contact">' . esc_html__( 'Left contact in chat', 'sell-ai-services' ) . '</span>'
				. ( '' !== (string) $conv['lead_contact'] ? '<br>' . self::contact_link( (string) $conv['lead_contact'] ) : '' );
		}
		if ( 1 === $lead ) {
			return '<span class="sellai-svc-lead is-missed">' . esc_html__( 'Wanted contact, no enquiry', 'sell-ai-services' ) . '</span>';
		}
		return '<span aria-hidden="true">—</span>';
	}

	/**
	 * Phone or e-mail as a mailto:/tel: link.
	 *
	 * @param string $contact Phone or e-mail.
	 */
	public static function contact_link( string $contact ): string {
		if ( is_email( $contact ) ) {
			return '<a href="' . esc_url( 'mailto:' . $contact ) . '">' . esc_html( $contact ) . '</a>';
		}
		return '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $contact ) ) . '">' . esc_html( $contact ) . '</a>';
	}

	/**
	 * Local date from a GMT MySQL datetime.
	 *
	 * @param string $gmt Datetime in UTC.
	 */
	public static function date( string $gmt ): string {
		$ts = strtotime( $gmt . ' UTC' );
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '';
	}

	/**
	 * Bulk and single delete (before output, so we can redirect).
	 */
	public static function handle_actions(): void {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( SellAI_Svc_Admin::PAGE !== ( isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '' ) || 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			return;
		}
		$action = isset( $_POST['action'] ) && '-1' !== $_POST['action'] ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ( isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '' );
		// phpcs:enable
		if ( 'delete' !== $action && 'sellai_svc_delete_one' !== $action ) {
			return;
		}
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		if ( 'delete' === $action ) {
			check_admin_referer( 'bulk-conversations' );
			$ids = isset( $_POST['ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) ) : array();
		} else {
			check_admin_referer( 'sellai_svc_delete_one' );
			$ids = isset( $_POST['id'] ) ? array( absint( wp_unslash( $_POST['id'] ) ) ) : array();
		}
		SellAI_Svc_Conversations::delete( $ids );
		wp_safe_redirect( SellAI_Svc_Admin::url( 'conversations', array( 'sellai_svc_msg' => 'deleted' ) ) );
		exit;
	}

	/**
	 * Output.
	 */
	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['conversation'] ) ? absint( wp_unslash( $_GET['conversation'] ) ) : 0;
		if ( $id > 0 ) {
			self::render_detail( $id );
			return;
		}
		$table = new SellAI_Svc_Conversations_Table();
		$table->prepare_items();
		$table->views();
		?>
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( SellAI_Svc_Admin::PAGE ); ?>">
			<input type="hidden" name="tab" value="conversations">
			<?php if ( SellAI_Svc_Conversations_Table::missed_view() ) : ?>
				<input type="hidden" name="view" value="missed">
			<?php endif; ?>
			<?php $table->search_box( __( 'Search messages', 'sell-ai-services' ), 'sellai-svc-search' ); ?>
		</form>
		<form method="post" id="sellai-svc-conversations">
			<?php $table->display(); ?>
		</form>
		<?php
	}

	/**
	 * One conversation: messages on the left, details on the right (like Sell.AI Returns).
	 *
	 * @param int $id Conversation ID.
	 */
	private static function render_detail( int $id ): void {
		$conv = SellAI_Svc_Conversations::get( $id );
		if ( ! $conv ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Conversation not found.', 'sell-ai-services' ) . '</p></div>';
			return;
		}
		$messages = SellAI_Svc_Conversations::messages( $id );
		?>
		<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'conversations' ) ); ?>">&larr; <?php esc_html_e( 'All conversations', 'sell-ai-services' ); ?></a></p>
		<div class="sellai-svc-grid">
			<div class="sellai-svc-card">
				<h2><?php esc_html_e( 'Messages', 'sell-ai-services' ); ?></h2>
				<div class="sellai-svc-transcript">
					<?php foreach ( $messages as $m ) : ?>
						<div class="sellai-svc-line sellai-svc-line-<?php echo 'user' === $m['role'] ? 'user' : 'assistant'; ?><?php echo 'error' === $m['source'] ? ' is-error' : ''; ?><?php echo 'contact' === $m['source'] ? ' is-contact' : ''; ?>">
							<div class="sellai-svc-line-meta">
								<?php echo 'user' === $m['role'] ? esc_html__( 'Visitor', 'sell-ai-services' ) : esc_html__( 'Assistant', 'sell-ai-services' ); ?>
								<?php if ( 'contact' === $m['source'] ) : ?>
									· <?php esc_html_e( 'contact details, not sent to AI', 'sell-ai-services' ); ?>
								<?php endif; ?>
								· <?php echo esc_html( self::date( (string) $m['created_at'] ) ); ?>
							</div>
							<div class="sellai-svc-line-text"><?php echo self::text( (string) $m['content'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in text(). ?></div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<div>
				<div class="sellai-svc-card">
					<h2><?php esc_html_e( 'Details', 'sell-ai-services' ); ?></h2>
					<dl class="sellai-svc-dl">
						<?php if ( (int) $conv['lead_level'] > 0 ) : ?>
							<dt><?php esc_html_e( 'Contact', 'sell-ai-services' ); ?></dt>
							<dd><?php echo self::lead_badge( $conv ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in lead_badge(). ?></dd>
						<?php endif; ?>
						<dt><?php esc_html_e( 'Started', 'sell-ai-services' ); ?></dt>
						<dd><?php echo esc_html( self::date( (string) $conv['started_at'] ) ); ?></dd>
						<dt><?php esc_html_e( 'Last message', 'sell-ai-services' ); ?></dt>
						<dd><?php echo esc_html( self::date( (string) $conv['last_at'] ) ); ?></dd>
						<dt><?php esc_html_e( 'Messages', 'sell-ai-services' ); ?></dt>
						<dd><?php echo esc_html( number_format_i18n( (int) $conv['message_count'] ) ); ?></dd>
						<dt><?php esc_html_e( 'Tokens', 'sell-ai-services' ); ?></dt>
						<dd><?php echo esc_html( number_format_i18n( (int) $conv['tokens'] ) ); ?></dd>
						<?php if ( '' !== $conv['page_url'] ) : ?>
							<dt><?php esc_html_e( 'Page', 'sell-ai-services' ); ?></dt>
							<dd><a href="<?php echo esc_url( $conv['page_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) wp_parse_url( $conv['page_url'], PHP_URL_PATH ) ); ?></a></dd>
						<?php endif; ?>
					</dl>
					<?php
					/**
					 * Fires in the details box of a conversation (enquiries, Pro tools).
					 *
					 * @param array $conv Conversation row.
					 */
					do_action( 'sellai_svc_conversation_sidebar', $conv );
					?>
					<form method="post" class="sellai-svc-delete-form">
						<input type="hidden" name="action" value="sellai_svc_delete_one">
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
						<?php wp_nonce_field( 'sellai_svc_delete_one' ); ?>
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete conversation', 'sell-ai-services' ); ?></button>
					</form>
				</div>
			</div>
		</div>
		<?php
	}
}
