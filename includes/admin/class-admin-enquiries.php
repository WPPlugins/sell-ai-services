<?php
/**
 * Enquiries tab: list with statuses, detail view, CSV export.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List table of enquiries.
 */
class SellAI_Svc_Enquiries_Table extends WP_List_Table {

	/** @var string Status filter. */
	private $status = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'enquiry',
				'plural'   => 'enquiries',
				'ajax'     => false,
			)
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status       = isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '';
		$this->status = in_array( $status, SellAI_Svc_Enquiries::STATUSES, true ) ? $status : '';
	}

	/**
	 * Status views with counts.
	 */
	protected function get_views() {
		$views = array();
		$base  = SellAI_Svc_Admin::url( 'enquiries' );
		$views['all'] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( $base ), '' === $this->status ? ' class="current"' : '', esc_html__( 'All', 'sell-ai-services' ), SellAI_Svc_Enquiries::count() );
		foreach ( SellAI_Svc_Enquiries::status_labels() as $slug => $label ) {
			$views[ $slug ] = sprintf( '<a href="%s"%s>%s <span class="count">(%d)</span></a>', esc_url( add_query_arg( 'status', $slug, $base ) ), $slug === $this->status ? ' class="current"' : '', esc_html( $label ), SellAI_Svc_Enquiries::count( array( 'status' => $slug ) ) );
		}
		return $views;
	}

	/**
	 * Columns.
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'name'       => __( 'Name', 'sell-ai-services' ),
			'service'    => __( 'Service', 'sell-ai-services' ),
			'contact'    => __( 'Contact', 'sell-ai-services' ),
			'status'     => __( 'Status', 'sell-ai-services' ),
			'created_at' => __( 'Date', 'sell-ai-services' ),
		);
	}

	/**
	 * Sortable columns.
	 */
	protected function get_sortable_columns() {
		return array(
			'name'       => array( 'name', false ),
			'status'     => array( 'status', false ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Bulk actions.
	 */
	protected function get_bulk_actions() {
		$actions = array();
		foreach ( SellAI_Svc_Enquiries::status_labels() as $slug => $label ) {
			/* translators: %s: status name */
			$actions[ 'status_' . $slug ] = sprintf( __( 'Mark as: %s', 'sell-ai-services' ), $label );
		}
		$actions['delete'] = __( 'Delete', 'sell-ai-services' );
		return $actions;
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		$per_page = 20;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$args = array(
			'status'  => $this->status,
			'search'  => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
			'orderby' => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'created_at',
			'order'   => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'desc',
		);
		// phpcs:enable
		$total                 = SellAI_Svc_Enquiries::count( $args );
		$this->items           = SellAI_Svc_Enquiries::query( $args + array( 'per_page' => $per_page, 'page' => $this->get_pagenum() ) );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'name' );
		$this->set_pagination_args( array( 'total_items' => $total, 'per_page' => $per_page, 'total_pages' => (int) ceil( $total / $per_page ) ) );
	}

	/**
	 * Checkbox.
	 *
	 * @param array $item Row.
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . esc_attr( (string) $item['id'] ) . '">';
	}

	/**
	 * Name with link.
	 *
	 * @param array $item Row.
	 */
	protected function column_name( $item ) {
		$url = SellAI_Svc_Admin::url( 'enquiries', array( 'enquiry' => (int) $item['id'] ) );
		$out = '<strong><a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( '' !== $item['name'] ? $item['name'] : '#' . $item['id'] ) . '</a></strong>';
		return $out . $this->row_actions( array( 'view' => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View', 'sell-ai-services' ) . '</a>' ) );
	}

	/**
	 * Other columns.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'service':
				$details = '' !== $item['details'] ? '<br><span class="description">' . esc_html( wp_trim_words( $item['details'], 12 ) ) . '</span>' : '';
				return esc_html( '' !== $item['service'] ? $item['service'] : '—' ) . $details;
			case 'contact':
				$lines = array();
				if ( '' !== $item['phone'] ) {
					$lines[] = '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $item['phone'] ) ) . '">' . esc_html( $item['phone'] ) . '</a>';
				}
				if ( '' !== $item['email'] ) {
					$lines[] = '<a href="mailto:' . esc_attr( $item['email'] ) . '">' . esc_html( $item['email'] ) . '</a>';
				}
				return implode( '<br>', $lines );
			case 'status':
				return SellAI_Svc_Admin_Enquiries::status_badge( (string) $item['status'] );
			case 'created_at':
				return esc_html( SellAI_Svc_Admin_Conversations::date( (string) $item['created_at'] ) );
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
	 * Empty message.
	 */
	public function no_items() {
		esc_html_e( 'No enquiries yet. The assistant offers the form when a visitor wants to book, get a quote or be contacted.', 'sell-ai-services' );
	}
}

/**
 * Renders the Enquiries tab.
 */
class SellAI_Svc_Admin_Enquiries {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'admin_post_sellai_svc_enquiry_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_sellai_svc_enquiries_csv', array( __CLASS__, 'export_csv' ) );
	}

	/**
	 * Status badge.
	 *
	 * @param string $status Status.
	 */
	public static function status_badge( string $status ): string {
		$labels = SellAI_Svc_Enquiries::status_labels();
		return '<span class="sellai-svc-status sellai-svc-status-' . esc_attr( $status ) . '">' . esc_html( $labels[ $status ] ?? $status ) . '</span>';
	}

	/**
	 * Bulk actions (before output).
	 */
	public static function handle_actions(): void {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( SellAI_Svc_Admin::PAGE !== ( isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '' ) || 'enquiries' !== ( isset( $_REQUEST['tab'] ) ? sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) : '' ) || empty( $_POST['ids'] ) ) {
			return;
		}
		$action = isset( $_POST['action'] ) && '-1' !== $_POST['action'] ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ( isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '' );
		// phpcs:enable
		if ( '' === $action || '-1' === $action ) {
			return;
		}
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'bulk-enquiries' );
		$ids = array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) );
		if ( 'delete' === $action ) {
			SellAI_Svc_Enquiries::delete( $ids );
			$msg = 'enq_deleted';
		} elseif ( 0 === strpos( $action, 'status_' ) ) {
			foreach ( $ids as $id ) {
				SellAI_Svc_Enquiries::update( $id, array( 'status' => substr( $action, 7 ) ) );
			}
			$msg = 'enq_updated';
		} else {
			return;
		}
		wp_safe_redirect( SellAI_Svc_Admin::url( 'enquiries', array( 'sellai_svc_msg' => $msg ) ) );
		exit;
	}

	/**
	 * Output.
	 */
	public static function render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id = isset( $_GET['enquiry'] ) ? absint( wp_unslash( $_GET['enquiry'] ) ) : 0;
		if ( $id > 0 ) {
			self::render_detail( $id );
			return;
		}
		if ( ! SellAI_Svc_Enquiries::enabled() ) {
			printf( '<div class="notice notice-info inline"><p>%s <a href="%s">%s</a></p></div>', esc_html__( 'The enquiry form is turned off.', 'sell-ai-services' ), esc_url( SellAI_Svc_Admin::url( 'settings', array( 'section' => 'enquiries' ) ) ), esc_html__( 'Turn it on', 'sell-ai-services' ) );
		}
		$table = new SellAI_Svc_Enquiries_Table();
		$table->prepare_items();
		$table->views();
		?>
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( SellAI_Svc_Admin::PAGE ); ?>">
			<input type="hidden" name="tab" value="enquiries">
			<?php $table->search_box( __( 'Search enquiries', 'sell-ai-services' ), 'sellai-svc-enq-search' ); ?>
		</form>
		<form method="post" id="sellai-svc-enquiries">
			<?php $table->display(); ?>
		</form>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sellai_svc_enquiries_csv">
			<?php wp_nonce_field( 'sellai_svc_enquiries_csv' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Export to CSV', 'sell-ai-services' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Detail: enquiry and conversation on the left, status and notes on the right.
	 *
	 * @param int $id Enquiry ID.
	 */
	private static function render_detail( int $id ): void {
		$e = SellAI_Svc_Enquiries::get( $id );
		if ( ! $e ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Enquiry not found.', 'sell-ai-services' ) . '</p></div>';
			return;
		}
		$contact  = SellAI_Svc_Enquiries::contact_labels();
		$business = '' !== trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) ) ? trim( (string) SellAI_Svc_Settings::get( 'business_name', '' ) ) : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: business name */
		$mail_subject = sprintf( __( 'Your enquiry – %s', 'sell-ai-services' ), $business );
		?>
		<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'enquiries' ) ); ?>">&larr; <?php esc_html_e( 'All enquiries', 'sell-ai-services' ); ?></a></p>
		<div class="sellai-svc-grid">
			<div>
				<div class="sellai-svc-card">
					<h2><?php echo esc_html( sprintf( /* translators: %d: enquiry number */ __( 'Enquiry #%d', 'sell-ai-services' ), $id ) ); ?> <?php echo self::status_badge( (string) $e['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in status_badge(). ?></h2>
					<dl class="sellai-svc-dl">
						<dt><?php esc_html_e( 'Name', 'sell-ai-services' ); ?></dt><dd><?php echo esc_html( $e['name'] ); ?></dd>
						<?php if ( '' !== $e['phone'] ) : ?>
							<dt><?php esc_html_e( 'Phone', 'sell-ai-services' ); ?></dt><dd><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $e['phone'] ) ); ?>"><?php echo esc_html( $e['phone'] ); ?></a></dd>
						<?php endif; ?>
						<?php if ( '' !== $e['email'] ) : ?>
							<dt><?php esc_html_e( 'E-mail', 'sell-ai-services' ); ?></dt><dd><a href="mailto:<?php echo esc_attr( $e['email'] ); ?>"><?php echo esc_html( $e['email'] ); ?></a></dd>
						<?php endif; ?>
						<dt><?php esc_html_e( 'Preferred contact', 'sell-ai-services' ); ?></dt><dd><?php echo esc_html( $contact[ $e['contact_pref'] ] ?? $e['contact_pref'] ); ?></dd>
						<dt><?php esc_html_e( 'Service', 'sell-ai-services' ); ?></dt><dd><?php echo esc_html( '' !== $e['service'] ? $e['service'] : '—' ); ?></dd>
						<?php foreach ( SellAI_Svc_Enquiries::extra( $e ) as $item ) : ?>
							<dt><?php echo esc_html( (string) $item['label'] ); ?></dt><dd><?php echo nl2br( esc_html( (string) $item['value'] ) ); ?></dd>
						<?php endforeach; ?>
						<dt><?php esc_html_e( 'Received', 'sell-ai-services' ); ?></dt><dd><?php echo esc_html( SellAI_Svc_Admin_Conversations::date( (string) $e['created_at'] ) ); ?></dd>
					</dl>
					<?php if ( '' !== $e['details'] ) : ?>
						<h3><?php esc_html_e( 'Details', 'sell-ai-services' ); ?></h3>
						<p><?php echo nl2br( esc_html( $e['details'] ) ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $e['summary'] ) : ?>
						<h3><?php esc_html_e( 'Conversation summary (AI)', 'sell-ai-services' ); ?></h3>
						<p><?php echo nl2br( esc_html( $e['summary'] ) ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $e['email'] ) : ?>
						<p><a class="button button-primary" href="<?php echo esc_url( 'mailto:' . rawurlencode( $e['email'] ) . '?subject=' . rawurlencode( $mail_subject ) ); ?>"><?php esc_html_e( 'Reply by e-mail', 'sell-ai-services' ); ?></a></p>
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'Consent given:', 'sell-ai-services' ); ?> <?php echo esc_html( $e['consent_text'] ); ?></p>
				</div>
				<?php
				$conv = (int) $e['conversation_id'] > 0 ? SellAI_Svc_Conversations::get( (int) $e['conversation_id'] ) : null;
				if ( $conv ) :
					?>
					<div class="sellai-svc-card">
						<h2><?php esc_html_e( 'Conversation', 'sell-ai-services' ); ?></h2>
						<div class="sellai-svc-transcript">
							<?php foreach ( SellAI_Svc_Conversations::messages( (int) $conv['id'] ) as $m ) : ?>
								<div class="sellai-svc-line sellai-svc-line-<?php echo 'user' === $m['role'] ? 'user' : 'assistant'; ?>">
									<div class="sellai-svc-line-text"><?php echo SellAI_Svc_Admin_Conversations::text( (string) $m['content'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in text(). ?></div>
								</div>
							<?php endforeach; ?>
						</div>
						<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'conversations', array( 'conversation' => (int) $conv['id'] ) ) ); ?>"><?php esc_html_e( 'Open the conversation →', 'sell-ai-services' ); ?></a></p>
					</div>
				<?php endif; ?>
			</div>
			<div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-card">
					<input type="hidden" name="action" value="sellai_svc_enquiry_save">
					<input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
					<?php wp_nonce_field( 'sellai_svc_enquiry_save_' . $id ); ?>
					<h2><?php esc_html_e( 'Status', 'sell-ai-services' ); ?></h2>
					<p>
						<label class="screen-reader-text" for="sellai-svc-enq-status"><?php esc_html_e( 'Status', 'sell-ai-services' ); ?></label>
						<select id="sellai-svc-enq-status" name="status" class="widefat">
							<?php foreach ( SellAI_Svc_Enquiries::status_labels() as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $e['status'], $slug ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label for="sellai-svc-enq-notes"><strong><?php esc_html_e( 'Internal notes', 'sell-ai-services' ); ?></strong></label>
						<textarea id="sellai-svc-enq-notes" name="notes" rows="5" class="widefat"><?php echo esc_textarea( (string) $e['notes'] ); ?></textarea>
					</p>
					<?php submit_button( __( 'Save', 'sell-ai-services' ), 'primary', 'submit', false ); ?>
				</form>
				<?php
				/**
				 * Fires in the sidebar of an enquiry (Pro: CRM, webhooks).
				 *
				 * @param array $e Enquiry row.
				 */
				do_action( 'sellai_svc_enquiry_sidebar', $e );
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Save status and notes.
	 */
	public static function save(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		check_admin_referer( 'sellai_svc_enquiry_save_' . $id );
		SellAI_Svc_Enquiries::update(
			$id,
			array(
				'status' => isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : 'new',
				'notes'  => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
			)
		);
		wp_safe_redirect( SellAI_Svc_Admin::url( 'enquiries', array( 'enquiry' => $id, 'sellai_svc_msg' => 'enq_updated' ) ) );
		exit;
	}

	/**
	 * CSV export of all enquiries.
	 */
	public static function export_csv(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'sellai_svc_enquiries_csv' );
		$labels = SellAI_Svc_Enquiries::status_labels();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=enquiries-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for Excel.
		fputcsv( $out, array( 'ID', __( 'Date', 'sell-ai-services' ), __( 'Status', 'sell-ai-services' ), __( 'Name', 'sell-ai-services' ), __( 'Phone', 'sell-ai-services' ), __( 'E-mail', 'sell-ai-services' ), __( 'Preferred contact', 'sell-ai-services' ), __( 'Service', 'sell-ai-services' ), __( 'Details', 'sell-ai-services' ), __( 'Internal notes', 'sell-ai-services' ), __( 'Other fields', 'sell-ai-services' ) ) );
		foreach ( SellAI_Svc_Enquiries::query( array( 'per_page' => 0 ) ) as $e ) {
			$row = array( $e['id'], SellAI_Svc_Admin_Conversations::date( (string) $e['created_at'] ), $labels[ $e['status'] ] ?? $e['status'], $e['name'], $e['phone'], $e['email'], $e['contact_pref'], $e['service'], $e['details'], $e['notes'], implode( '; ', array_map( static function ( $i ) { return $i['label'] . ': ' . $i['value']; }, SellAI_Svc_Enquiries::extra( $e ) ) ) );
			// Neutralise spreadsheet formulas.
			$row = array_map(
				static function ( $v ) {
					$v = (string) $v;
					return ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) ? "'" . $v : $v;
				},
				$row
			);
			fputcsv( $out, $row );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
