<?php
/**
 * Admin page: one menu item with tabs (same layout as Sell.AI Returns and Stock).
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu, tab routing, assets and notices.
 */
class SellAI_Svc_Admin {

	const PAGE = 'sellai-services';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . SELLAI_SVC_BASE, array( __CLASS__, 'action_links' ) );
		SellAI_Svc_Admin_Settings::init();
		SellAI_Svc_Admin_Conversations::init();
		SellAI_Svc_Admin_Business::init();
		SellAI_Svc_Admin_Enquiries::init();
		SellAI_Svc_Admin_Knowledge::init();
	}

	/**
	 * Top-level menu item.
	 */
	public static function menu(): void {
		$new   = SellAI_Svc_Enquiries::count( array( 'status' => 'new' ) );
		$label = __( 'AI Assistant', 'sell-ai-services' );
		if ( $new > 0 ) {
			/* translators: %s: number of new enquiries */
			$label .= ' <span class="awaiting-mod count-' . (int) $new . '"><span class="pending-count" aria-hidden="true">' . (int) $new . '</span><span class="screen-reader-text">' . esc_html( sprintf( _n( '%s new enquiry', '%s new enquiries', $new, 'sell-ai-services' ), number_format_i18n( $new ) ) ) . '</span></span>';
		}
		add_menu_page(
			__( 'Sell.AI Assistant for Services', 'sell-ai-services' ),
			$label,
			SellAI_Svc_Plugin::capability(),
			self::PAGE,
			array( __CLASS__, 'render' ),
			'dashicons-format-chat',
			58
		);
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param array  $args Extra query args.
	 */
	public static function url( string $tab = '', array $args = array() ): string {
		$query = array( 'page' => self::PAGE );
		if ( '' !== $tab ) {
			$query['tab'] = $tab;
		}
		return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Tabs.
	 */
	public static function tabs(): array {
		$tabs = array(
			'start'         => __( 'Start', 'sell-ai-services' ),
			'enquiries'     => __( 'Enquiries', 'sell-ai-services' ),
			'conversations' => __( 'Conversations', 'sell-ai-services' ),
			'services'      => __( 'Services', 'sell-ai-services' ),
			'business'      => __( 'Business', 'sell-ai-services' ),
			'knowledge'     => __( 'Knowledge base', 'sell-ai-services' ),
			'settings'      => __( 'Settings', 'sell-ai-services' ),
		);

		/**
		 * Filters the tabs of the plugin page. Add-ons render their tabs on the
		 * "sellai_svc_admin_tab_{$slug}" action.
		 *
		 * @param array<string,string> $tabs Labels keyed by slug.
		 */
		return (array) apply_filters( 'sellai_svc_admin_tabs', $tabs );
	}

	/**
	 * Current tab.
	 */
	public static function current_tab(): string {
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'start';
		return isset( $tabs[ $tab ] ) ? $tab : 'start';
	}

	/**
	 * Page output.
	 */
	public static function render(): void {
		if ( ! SellAI_Svc_Plugin::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'sell-ai-services' ) );
		}
		$tab = self::current_tab();
		?>
		<div class="wrap sellai-svc-admin">
			<div class="sellai-svc-topbar">
				<img class="sellai-svc-logo" src="<?php echo esc_url( SELLAI_SVC_URL . 'assets/img/icon.png' ); ?>" width="32" height="32" alt="">
				<h1><?php esc_html_e( 'Sell.AI Assistant for Services', 'sell-ai-services' ); ?></h1>
				<span class="sellai-svc-version">v<?php echo esc_html( SELLAI_SVC_VERSION ); ?></span>
			</div>
			<hr class="wp-header-end">
			<?php self::flash(); ?>
			<nav class="nav-tab-wrapper">
				<?php foreach ( self::tabs() as $slug => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $slug ) ); ?>" class="nav-tab<?php echo $slug === $tab ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<div class="sellai-svc-tab">
				<?php
				switch ( $tab ) {
					case 'enquiries':
						SellAI_Svc_Admin_Enquiries::render();
						break;
					case 'services':
						SellAI_Svc_Admin_Business::render_services();
						break;
					case 'business':
						SellAI_Svc_Admin_Business::render_company();
						break;
					case 'knowledge':
						SellAI_Svc_Admin_Knowledge::render();
						break;
					case 'conversations':
						SellAI_Svc_Admin_Conversations::render();
						break;
					case 'settings':
						SellAI_Svc_Admin_Settings::render();
						break;
					case 'start':
						SellAI_Svc_Admin_Start::render();
						break;
					default:
						/**
						 * Renders a tab added by an add-on.
						 */
						do_action( 'sellai_svc_admin_tab_' . $tab );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * One-off message after a redirect (?sellai_svc_msg=...).
	 */
	private static function flash(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg      = isset( $_GET['sellai_svc_msg'] ) ? sanitize_key( wp_unslash( $_GET['sellai_svc_msg'] ) ) : '';
		$messages = array(
			'saved'      => array( 'success', __( 'Settings saved.', 'sell-ai-services' ) ),
			'deleted'    => array( 'success', __( 'Conversations deleted.', 'sell-ai-services' ) ),
			'key_forgot' => array( 'success', __( 'The API key has been removed.', 'sell-ai-services' ) ),
			'enq_updated' => array( 'success', __( 'Enquiry updated.', 'sell-ai-services' ) ),
			'enq_deleted' => array( 'success', __( 'Enquiries deleted.', 'sell-ai-services' ) ),
			'kb_saved'    => array( 'success', __( 'Knowledge base updated.', 'sell-ai-services' ) ),
			'kb_deleted'  => array( 'success', __( 'Entries deleted.', 'sell-ai-services' ) ),
			'svc_deleted' => array( 'success', __( 'All services deleted.', 'sell-ai-services' ) ),
		);
		if ( 'kb_imported' === $msg ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$ok     = isset( $_GET['n'] ) ? absint( wp_unslash( $_GET['n'] ) ) : 0;
			$failed = isset( $_GET['f'] ) ? absint( wp_unslash( $_GET['f'] ) ) : 0;
			// phpcs:enable
			/* translators: %d: number of pages */
			$text = sprintf( _n( '%d page imported.', '%d pages imported.', $ok, 'sell-ai-services' ), $ok );
			if ( $failed > 0 ) {
				/* translators: %d: number of pages */
				$text .= ' ' . sprintf( _n( '%d page could not be imported (no text found).', '%d pages could not be imported (no text found).', $failed, 'sell-ai-services' ), $failed );
			}
			$messages['kb_imported'] = array( $failed > 0 ? 'warning' : 'success', $text );
		}
		if ( isset( $messages[ $msg ] ) ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $messages[ $msg ][0] ), esc_html( $messages[ $msg ][1] ) );
		}
	}

	/**
	 * Admin styles and scripts on the plugin page only.
	 *
	 * @param string $hook Page hook.
	 */
	public static function assets( string $hook ): void {
		if ( 'toplevel_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sellai-svc-admin', SELLAI_SVC_URL . 'assets/css/admin.css', array(), SELLAI_SVC_VERSION );
		wp_enqueue_script( 'sellai-svc-admin', SELLAI_SVC_URL . 'assets/js/admin.js', array(), SELLAI_SVC_VERSION, true );
		wp_localize_script(
			'sellai-svc-admin',
			'sellaiSvcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'sellai_svc_admin' ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'sell-ai-services' ),
					'ok'      => __( 'Connection works.', 'sell-ai-services' ),
					'fail'    => __( 'Connection failed:', 'sell-ai-services' ),
					'confirm' => __( 'Delete the selected conversations? This cannot be undone.', 'sell-ai-services' ),
				),
			)
		);
	}

	/**
	 * Notices on the plugin page: missing key, last API error.
	 */
	public static function notices(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_' . self::PAGE !== $screen->id || ! SellAI_Svc_Plugin::can_manage() ) {
			return;
		}
		if ( ! SellAI_Svc_AI::ready() ) {
			printf(
				'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'The chat is hidden until AI is connected: set up a provider in Settings → Connectors (WordPress 7.0+) or add an OpenAI API key.', 'sell-ai-services' ),
				esc_url( self::url( 'settings', array( 'section' => 'general' ) ) ),
				esc_html__( 'Connect AI', 'sell-ai-services' )
			);
			return;
		}
		$err = get_option( SellAI_Svc_OpenAI::LAST_ERROR_OPTION );
		if ( is_array( $err ) && ! empty( $err['time'] ) && time() - (int) $err['time'] < DAY_IN_SECONDS ) {
			printf(
				'<div class="notice notice-error"><p>%s <code>%s</code> <span class="description">(%s)</span></p></div>',
				esc_html__( 'Last AI error:', 'sell-ai-services' ),
				esc_html( (string) $err['message'] ),
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $err['time'] ) )
			);
		}
	}

	/**
	 * "Select all / Deselect all" buttons for the checkboxes in the closest matching container.
	 *
	 * @param string $scope CSS selector of the container (closest ancestor), default the form.
	 */
	public static function check_buttons( string $scope = 'form' ): void {
		printf(
			'<span class="sellai-svc-check-buttons"><button type="button" class="button-link" data-sellai-svc-check="all" data-scope="%1$s">%2$s</button> <span aria-hidden="true">·</span> <button type="button" class="button-link" data-sellai-svc-check="none" data-scope="%1$s">%3$s</button></span>',
			esc_attr( $scope ),
			esc_html__( 'Select all', 'sell-ai-services' ),
			esc_html__( 'Deselect all', 'sell-ai-services' )
		);
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 */
	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'sell-ai-services' ) . '</a>' );
		return $links;
	}
}
