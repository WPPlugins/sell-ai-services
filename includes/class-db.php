<?php
/**
 * Database tables.
 *
 * @package SellAI_Svc
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin's tables.
 */
class SellAI_Svc_DB {

	const VERSION        = '4';
	const VERSION_OPTION = 'sellai_svc_db_version';

	/**
	 * Table name with the site prefix.
	 *
	 * @param string $name conversations|messages.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'sellai_svc_' . $name;
	}

	/**
	 * Create or update tables when the schema version changed.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( self::VERSION_OPTION ) !== self::VERSION ) {
			self::install();
		}
	}

	/**
	 * Create tables (dbDelta).
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$conv    = self::table( 'conversations' );
		$msg     = self::table( 'messages' );

		dbDelta(
			"CREATE TABLE {$conv} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id char(36) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			page_url varchar(500) NOT NULL DEFAULT '',
			first_message varchar(255) NOT NULL DEFAULT '',
			message_count int(10) unsigned NOT NULL DEFAULT 0,
			tokens int(10) unsigned NOT NULL DEFAULT 0,
			lead_level tinyint(1) unsigned NOT NULL DEFAULT 0,
			lead_contact varchar(190) NOT NULL DEFAULT '',
			started_at datetime NOT NULL,
			last_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY session_id (session_id),
			KEY last_at (last_at),
			KEY lead_level (lead_level)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$msg} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			role varchar(20) NOT NULL,
			content text NOT NULL,
			source varchar(20) NOT NULL DEFAULT 'ai',
			tokens int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id)
			) {$charset};"
		);
		$enq = self::table( 'enquiries' );
		dbDelta(
			"CREATE TABLE {$enq} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'new',
			service varchar(190) NOT NULL DEFAULT '',
			details text NOT NULL,
			name varchar(190) NOT NULL DEFAULT '',
			phone varchar(40) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			contact_pref varchar(20) NOT NULL DEFAULT '',
			consent_text text NOT NULL,
			summary text NOT NULL,
			notes text NOT NULL,
			extra longtext,
			page_url varchar(500) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY email (email),
			KEY conversation_id (conversation_id)
			) {$charset};"
		);
		$kb = self::table( 'knowledge' );
		dbDelta(
			"CREATE TABLE {$kb} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			content longtext NOT NULL,
			source_type varchar(20) NOT NULL DEFAULT 'manual',
			source_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source_url varchar(500) NOT NULL DEFAULT '',
			source_hash char(32) NOT NULL DEFAULT '',
			source_changed tinyint(1) NOT NULL DEFAULT 0,
			active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY source_id (source_id),
			KEY active (active)
			) {$charset};"
		);
		update_option( self::VERSION_OPTION, self::VERSION, false );
	}
}
