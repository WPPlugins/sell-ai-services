<?php
/**
 * Knowledge base tab: entries, import from pages, manual editing.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * List table of knowledge entries.
 */
class SellAI_Svc_Knowledge_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct( array( 'singular' => 'entry', 'plural' => 'entries', 'ajax' => false ) );
	}

	/**
	 * Columns.
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'title'      => __( 'Title', 'sell-ai-services' ),
			'source'     => __( 'Source', 'sell-ai-services' ),
			'size'       => __( 'Length', 'sell-ai-services' ),
			'active'     => __( 'Used by the assistant', 'sell-ai-services' ),
			'updated_at' => __( 'Updated', 'sell-ai-services' ),
		);
	}

	/**
	 * Bulk actions.
	 */
	protected function get_bulk_actions() {
		return array(
			'kb_activate'   => __( 'Use', 'sell-ai-services' ),
			'kb_deactivate' => __( 'Do not use', 'sell-ai-services' ),
			'kb_refresh'    => __( 'Re-import from page', 'sell-ai-services' ),
			'kb_delete'     => __( 'Delete', 'sell-ai-services' ),
		);
	}

	/**
	 * Load rows.
	 */
	public function prepare_items() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search                = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';
		$this->items           = SellAI_Svc_Knowledge::all( array( 'search' => $search ) );
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'title' );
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
	 * Title with actions.
	 *
	 * @param array $item Row.
	 */
	protected function column_title( $item ) {
		$edit = SellAI_Svc_Admin::url( 'knowledge', array( 'entry' => (int) $item['id'] ) );
		$out  = '<strong><a class="row-title" href="' . esc_url( $edit ) . '">' . esc_html( '' !== $item['title'] ? $item['title'] : __( '(no title)', 'sell-ai-services' ) ) . '</a></strong>';
		if ( (int) $item['source_changed'] ) {
			$out .= ' <span class="sellai-svc-status sellai-svc-status-new">' . esc_html__( 'Page changed', 'sell-ai-services' ) . '</span>';
		}
		$actions = array( 'edit' => '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', 'sell-ai-services' ) . '</a>' );
		return $out . $this->row_actions( $actions );
	}

	/**
	 * Other columns.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'source':
				if ( 'post' === $item['source_type'] && '' !== $item['source_url'] ) {
					$path = wp_parse_url( $item['source_url'], PHP_URL_PATH );
					return '<a href="' . esc_url( $item['source_url'] ) . '" target="_blank" rel="noopener">' . esc_html( $path ? $path : '/' ) . '</a>';
				}
				return esc_html__( 'Written by hand', 'sell-ai-services' );
			case 'size':
				/* translators: %s: number of characters */
				return esc_html( sprintf( __( '%s characters', 'sell-ai-services' ), number_format_i18n( mb_strlen( (string) $item['content'] ) ) ) );
			case 'active':
				return (int) $item['active'] ? '<span class="dashicons dashicons-yes" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__( 'Yes', 'sell-ai-services' ) . '</span>' : '—';
			case 'updated_at':
				return esc_html( SellAI_Svc_Admin_Conversations::date( (string) $item['updated_at'] ) );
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
		esc_html_e( 'The knowledge base is empty. Import pages such as Pricing, FAQ, About or Contact, or add an entry by hand.', 'sell-ai-services' );
	}
}

/**
 * Renders the Knowledge base tab.
 */
class SellAI_Svc_Admin_Knowledge {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'handle_bulk' ) );
		add_action( 'admin_post_sellai_svc_kb_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_post_sellai_svc_kb_save', array( __CLASS__, 'save' ) );
	}

	/**
	 * Output.
	 */
	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$view  = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		$entry = isset( $_GET['entry'] ) ? absint( wp_unslash( $_GET['entry'] ) ) : 0;
		// phpcs:enable
		if ( 'import' === $view ) {
			self::render_import();
			return;
		}
		if ( $entry > 0 || 'new' === $view ) {
			self::render_edit( $entry );
			return;
		}
		$table   = new SellAI_Svc_Knowledge_Table();
		$table->prepare_items();
		$changed = count( SellAI_Svc_Knowledge::all( array( 'changed' => 1 ) ) );
		?>
		<p class="description sellai-svc-intro"><?php esc_html_e( 'Texts the assistant may use to answer: imported from your pages or written by hand. Only public content goes here; it is sent to the AI provider together with the visitor\'s question.', 'sell-ai-services' ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( SellAI_Svc_Admin::url( 'knowledge', array( 'view' => 'import' ) ) ); ?>"><?php esc_html_e( 'Import pages', 'sell-ai-services' ); ?></a>
			<a class="button" href="<?php echo esc_url( SellAI_Svc_Admin::url( 'knowledge', array( 'view' => 'new' ) ) ); ?>"><?php esc_html_e( 'Add entry', 'sell-ai-services' ); ?></a>
		</p>
		<?php if ( $changed > 0 ) : ?>
			<div class="notice notice-warning inline"><p>
				<?php
				/* translators: %d: number of entries */
				echo esc_html( sprintf( _n( '%d imported page was edited after the import. Select it and choose "Re-import from page" to update the knowledge base.', '%d imported pages were edited after the import. Select them and choose "Re-import from page" to update the knowledge base.', $changed, 'sell-ai-services' ), $changed ) );
				?>
			</p></div>
		<?php endif; ?>
		<form method="get">
			<input type="hidden" name="page" value="<?php echo esc_attr( SellAI_Svc_Admin::PAGE ); ?>">
			<input type="hidden" name="tab" value="knowledge">
			<?php $table->search_box( __( 'Search the knowledge base', 'sell-ai-services' ), 'sellai-svc-kb-search' ); ?>
		</form>
		<form method="post" id="sellai-svc-knowledge">
			<?php $table->display(); ?>
		</form>
		<?php
		/**
		 * Fires below the knowledge base list (Pro: AI extraction, pending changes).
		 */
		do_action( 'sellai_svc_knowledge_after_list' );
	}

	/**
	 * Import screen: public pages and posts with checkboxes.
	 */
	private static function render_import(): void {
		$imported = array_flip( SellAI_Svc_Knowledge::imported_post_ids() );
		$types    = SellAI_Svc_Knowledge::post_types();
		?>
		<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'knowledge' ) ); ?>">&larr; <?php esc_html_e( 'Knowledge base', 'sell-ai-services' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-card">
			<input type="hidden" name="action" value="sellai_svc_kb_import">
			<?php wp_nonce_field( 'sellai_svc_kb_import' ); ?>
			<h2><?php esc_html_e( 'Import pages', 'sell-ai-services' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Choose pages with information for customers: services, pricing, FAQ, about, contact, rules. Skip blog posts that do not help answer questions. Private and password-protected pages are not listed.', 'sell-ai-services' ); ?></p>
			<p><?php SellAI_Svc_Admin::check_buttons(); ?></p>
			<?php
			foreach ( $types as $type => $obj ) :
				$posts = get_posts(
					array(
						'post_type'      => $type,
						'post_status'    => 'publish',
						'posts_per_page' => 200,
						'orderby'        => 'post' === $type ? 'date' : 'menu_order title',
						'order'          => 'post' === $type ? 'DESC' : 'ASC',
						'has_password'   => false,
					)
				);
				if ( ! $posts ) {
					continue;
				}
				?>
				<div class="sellai-svc-import-group">
				<h3><?php echo esc_html( $obj->labels->name ); ?> <?php SellAI_Svc_Admin::check_buttons( '.sellai-svc-import-group' ); ?></h3>
				<ul class="sellai-svc-import-list">
					<?php foreach ( $posts as $p ) : ?>
						<li>
							<label>
								<input type="checkbox" name="post_ids[]" value="<?php echo esc_attr( (string) $p->ID ); ?>" <?php disabled( isset( $imported[ $p->ID ] ) ); ?>>
								<?php echo esc_html( '' !== get_the_title( $p ) ? wp_specialchars_decode( get_the_title( $p ), ENT_QUOTES ) : '#' . $p->ID ); ?>
							</label>
							<?php if ( isset( $imported[ $p->ID ] ) ) : ?>
								<span class="description"><?php esc_html_e( '(already imported)', 'sell-ai-services' ); ?></span>
							<?php endif; ?>
							<a href="<?php echo esc_url( get_permalink( $p ) ); ?>" target="_blank" rel="noopener" class="sellai-svc-muted-link"><?php esc_html_e( 'view', 'sell-ai-services' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ul>
				</div>
			<?php endforeach; ?>
			<?php submit_button( __( 'Import selected', 'sell-ai-services' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Edit / add screen.
	 *
	 * @param int $id Entry ID (0 = new).
	 */
	private static function render_edit( int $id ): void {
		$e = $id > 0 ? SellAI_Svc_Knowledge::get( $id ) : null;
		if ( $id > 0 && ! $e ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Entry not found.', 'sell-ai-services' ) . '</p></div>';
			return;
		}
		$e = $e ? $e : array( 'id' => 0, 'title' => '', 'content' => '', 'active' => 1, 'source_type' => 'manual', 'source_url' => '', 'source_changed' => 0 );
		?>
		<p><a href="<?php echo esc_url( SellAI_Svc_Admin::url( 'knowledge' ) ); ?>">&larr; <?php esc_html_e( 'Knowledge base', 'sell-ai-services' ); ?></a></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sellai-svc-card">
			<input type="hidden" name="action" value="sellai_svc_kb_save">
			<input type="hidden" name="id" value="<?php echo esc_attr( (string) $e['id'] ); ?>">
			<?php wp_nonce_field( 'sellai_svc_kb_save' ); ?>
			<h2><?php echo $id > 0 ? esc_html__( 'Edit entry', 'sell-ai-services' ) : esc_html__( 'Add entry', 'sell-ai-services' ); ?></h2>
			<?php if ( 'post' === $e['source_type'] ) : ?>
				<p class="description">
					<?php esc_html_e( 'Imported from:', 'sell-ai-services' ); ?> <a href="<?php echo esc_url( $e['source_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $e['source_url'] ); ?></a>.
					<?php esc_html_e( 'You can shorten or correct the text. Re-importing the page replaces your changes.', 'sell-ai-services' ); ?>
				</p>
			<?php endif; ?>
			<p>
				<label for="sellai-svc-kb-title"><strong><?php esc_html_e( 'Title', 'sell-ai-services' ); ?></strong></label>
				<input type="text" id="sellai-svc-kb-title" name="title" value="<?php echo esc_attr( (string) $e['title'] ); ?>" class="widefat" required>
			</p>
			<p>
				<label for="sellai-svc-kb-content"><strong><?php esc_html_e( 'Content', 'sell-ai-services' ); ?></strong></label>
				<textarea id="sellai-svc-kb-content" name="content" rows="20" class="widefat sellai-svc-mono"><?php echo esc_textarea( (string) $e['content'] ); ?></textarea>
			</p>
			<p>
				<input type="hidden" name="active" value="0">
				<label><input type="checkbox" name="active" value="1" <?php checked( (int) $e['active'], 1 ); ?>> <?php esc_html_e( 'The assistant uses this entry', 'sell-ai-services' ); ?></label>
			</p>
			<?php submit_button( __( 'Save entry', 'sell-ai-services' ) ); ?>
		</form>
		<?php
	}

	/**
	 * Import selected pages.
	 */
	public static function import(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'sellai_svc_kb_import' );
		$ids = isset( $_POST['post_ids'] ) ? array_slice( array_map( 'absint', (array) wp_unslash( $_POST['post_ids'] ) ), 0, 40 ) : array();
		list( $ok, $failed ) = self::import_ids( $ids );
		wp_safe_redirect( SellAI_Svc_Admin::url( 'knowledge', array( 'sellai_svc_msg' => 'kb_imported', 'n' => $ok, 'f' => $failed ) ) );
		exit;
	}

	/**
	 * Import or refresh posts.
	 *
	 * @param int[] $ids Post IDs.
	 * @return array{0:int,1:int} Imported, failed.
	 */
	private static function import_ids( array $ids ): array {
		$ok     = 0;
		$failed = 0;
		foreach ( $ids as $post_id ) {
			$result = SellAI_Svc_Knowledge::import_post( (int) $post_id );
			if ( is_wp_error( $result ) || ! $result ) {
				++$failed;
			} else {
				++$ok;
			}
		}
		return array( $ok, $failed );
	}

	/**
	 * Save an entry.
	 */
	public static function save(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'sellai_svc_kb_save' );
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$id = SellAI_Svc_Knowledge::save(
			array(
				'id'      => $id,
				'title'   => isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '',
				'content' => isset( $_POST['content'] ) ? sanitize_textarea_field( wp_unslash( $_POST['content'] ) ) : '',
				'active'  => ! empty( $_POST['active'] ),
			)
		);
		wp_safe_redirect( SellAI_Svc_Admin::url( 'knowledge', array( 'sellai_svc_msg' => 'kb_saved' ) ) );
		exit;
	}

	/**
	 * Bulk actions (before output).
	 */
	public static function handle_bulk(): void {
		// phpcs:disable WordPress.Security.NonceVerification
		if ( SellAI_Svc_Admin::PAGE !== ( isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : '' ) || 'knowledge' !== ( isset( $_REQUEST['tab'] ) ? sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) : '' ) || empty( $_POST['ids'] ) ) {
			return;
		}
		$action = isset( $_POST['action'] ) && '-1' !== $_POST['action'] ? sanitize_key( wp_unslash( $_POST['action'] ) ) : ( isset( $_POST['action2'] ) ? sanitize_key( wp_unslash( $_POST['action2'] ) ) : '' );
		// phpcs:enable
		if ( 0 !== strpos( $action, 'kb_' ) ) {
			return;
		}
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sell-ai-services' ), 403 );
		}
		check_admin_referer( 'bulk-entries' );
		$ids  = array_map( 'absint', (array) wp_unslash( $_POST['ids'] ) );
		$args = array( 'sellai_svc_msg' => 'kb_saved' );
		switch ( $action ) {
			case 'kb_activate':
				SellAI_Svc_Knowledge::set_active( $ids, true );
				break;
			case 'kb_deactivate':
				SellAI_Svc_Knowledge::set_active( $ids, false );
				break;
			case 'kb_delete':
				SellAI_Svc_Knowledge::delete( $ids );
				$args['sellai_svc_msg'] = 'kb_deleted';
				break;
			case 'kb_refresh':
				$posts = array();
				foreach ( $ids as $id ) {
					$e = SellAI_Svc_Knowledge::get( $id );
					if ( $e && 'post' === $e['source_type'] ) {
						$posts[] = (int) $e['source_id'];
					}
				}
				list( $ok, $failed ) = self::import_ids( array_slice( $posts, 0, 40 ) );
				$args                = array( 'sellai_svc_msg' => 'kb_imported', 'n' => $ok, 'f' => $failed );
				break;
		}
		wp_safe_redirect( SellAI_Svc_Admin::url( 'knowledge', $args ) );
		exit;
	}
}
