<?php
/**
 * Plugin bootstrap.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Loads the plugin's classes and wires them up.
 */
class SellAI_Svc_Plugin {

	/** Daily WP-Cron hook that deletes old conversations. */
	const CRON_CLEANUP = 'sellai_svc_cleanup';

	/**
	 * Load all class files (no autoloader: the plugin is small).
	 */
	public static function load(): void {
		$files = array(
			'class-settings.php',
			'class-db.php',
			'class-openai.php',
			'class-ai.php',
			'class-session.php',
			'class-limits.php',
			'class-conversations.php',
			'class-markdown.php',
			'class-business.php',
			'class-email.php',
			'class-enquiries.php',
			'class-knowledge.php',
			'class-prompt.php',
			'class-chat.php',
			'class-frontend.php',
			'class-privacy.php',
		);
		foreach ( $files as $file ) {
			require_once SELLAI_SVC_DIR . 'includes/' . $file;
		}
		if ( is_admin() ) {
			foreach ( array( 'class-admin.php', 'class-admin-start.php', 'class-admin-conversations.php', 'class-admin-settings.php', 'class-admin-business.php', 'class-admin-enquiries.php', 'class-admin-knowledge.php' ) as $file ) {
				require_once SELLAI_SVC_DIR . 'includes/admin/' . $file;
			}
		}
	}

	/**
	 * Runs on plugins_loaded.
	 */
	public static function boot(): void {
		self::load();

		SellAI_Svc_DB::maybe_upgrade();
		SellAI_Svc_Chat::init();
		SellAI_Svc_Business::init();
		SellAI_Svc_Enquiries::init();
		SellAI_Svc_Knowledge::init();
		SellAI_Svc_Frontend::init();
		SellAI_Svc_Privacy::init();

		add_action( self::CRON_CLEANUP, array( 'SellAI_Svc_Conversations', 'cleanup' ) );

		if ( is_admin() ) {
			SellAI_Svc_Admin::init();
		}

		/**
		 * Fires when the Free plugin is loaded (the Pro add-on hooks in here).
		 */
		do_action( 'sellai_svc_loaded' );
	}

	/**
	 * Activation: create tables and schedule the cleanup.
	 */
	public static function activate(): void {
		self::load();
		SellAI_Svc_DB::install();
		if ( ! wp_next_scheduled( self::CRON_CLEANUP ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_CLEANUP );
		}
	}

	/**
	 * Deactivation: stop scheduled jobs (data stays until uninstall).
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_CLEANUP );
	}

	/**
	 * Use a bundled translation until WordPress has a language pack for the plugin.
	 *
	 * Language packs from translate.wordpress.org (wp-content/languages/plugins) always
	 * win. Without one, a translation shipped in the plugin's languages/ folder (direct
	 * download builds) or by the Pro add-on is loaded, so the free plugin and the add-on
	 * speak the same language.
	 */
	public static function load_fallback_translation(): void {
		$domain = 'sell-ai-services';
		$locale = determine_locale();
		if ( 'en_US' === $locale || is_readable( WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo' ) ) {
			return;
		}
		/**
		 * Folders searched for a bundled translation of the free plugin.
		 *
		 * @param string[] $dirs Folders with trailing slash.
		 */
		$dirs = (array) apply_filters( 'sellai_svc_translation_dirs', array( SELLAI_SVC_DIR . 'languages/', SELLAI_SVC_DIR . 'translations/' ) );
		foreach ( $dirs as $dir ) {
			$file = trailingslashit( (string) $dir ) . $domain . '-' . $locale . '.mo';
			if ( is_readable( $file ) ) {
				load_textdomain( $domain, $file, $locale );
				return;
			}
		}
	}

	/**
	 * Whether the current user may manage the plugin.
	 */
	public static function can_manage(): bool {
		/**
		 * Capability needed to manage the plugin.
		 *
		 * @param string $cap Default 'manage_options'.
		 */
		return current_user_can( (string) apply_filters( 'sellai_svc_capability', 'manage_options' ) );
	}

	/**
	 * Capability used for the admin menu.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'sellai_svc_capability', 'manage_options' );
	}
}
