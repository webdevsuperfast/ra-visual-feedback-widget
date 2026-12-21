<?php
/**
 * Activation and DB schema management.
 *
 * @package RAVisualFeedbackWidget
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom visual-feedback tables require $wpdb; caching would serve stale feedback. Schema changes run only during activation.

if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

require_once __DIR__ . '/class-ra-visual-feedback-widget-plugin.php';

/**
 * Handles activation tasks.
 */
class RA_Visual_Feedback_Widget_Activator {

	/**
	 * Run on plugin activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::run_migrations();
	}

	/**
	 * Ensure DB schema is current.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		$current_version = get_option(
			RA_Visual_Feedback_Widget_Plugin::DB_VERSION_OPTION,
			'',
		);

		if ( RA_Visual_Feedback_Widget_Plugin::DB_VERSION !== $current_version ) {
			self::run_migrations();
		}
	}

	/**
	 * Create tables and run all additive column migrations.
	 *
	 * Shared by activate() and maybe_upgrade() so a plugin
	 * (re)activation always leaves the schema fully up to date,
	 * since create_tables() stamps DB_VERSION immediately.
	 *
	 * @return void
	 */
	protected static function run_migrations(): void {
		self::create_tables();
		self::migrate_attachment_columns();
		self::migrate_clickup_columns();
		self::migrate_device_context_column();
		self::migrate_screenshot_column();
		self::migrate_priority_column();
	}

	/**
	 * Add attachment columns to existing tables.
	 *
	 * @return void
	 */
	protected static function migrate_attachment_columns(): void {
		global $wpdb;

		$feedback_table = self::get_feedback_table_name();
		$replies_table  = self::get_replies_table_name();

		$feedback_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $feedback_table ),
		);
		$feedback_col_names = array();
		foreach ( $feedback_cols as $col ) {
			$col_data             = (array) $col;
			$feedback_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'attachment_url', $feedback_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN attachment_url varchar(500) NOT NULL DEFAULT '' AFTER content",
					$feedback_table,
				),
			);
		}

		if ( ! in_array( 'attachment_id', $feedback_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN attachment_id varchar(255) DEFAULT NULL AFTER attachment_url',
					$feedback_table,
				),
			);
		} else {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i MODIFY COLUMN attachment_id varchar(255) DEFAULT NULL',
					$feedback_table,
				),
			);
		}

		$replies_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $replies_table ),
		);
		$replies_col_names = array();
		foreach ( $replies_cols as $col ) {
			$col_data            = (array) $col;
			$replies_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'attachment_url', $replies_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN attachment_url varchar(500) NOT NULL DEFAULT '' AFTER content",
					$replies_table,
				),
			);
		}

		if ( ! in_array( 'attachment_id', $replies_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN attachment_id varchar(255) DEFAULT NULL AFTER attachment_url',
					$replies_table,
				),
			);
		} else {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i MODIFY COLUMN attachment_id varchar(255) DEFAULT NULL',
					$replies_table,
				),
			);
		}
	}

	/**
	 * Add clickup_task_id column to feedbacks table.
	 *
	 * @return void
	 */
	protected static function migrate_clickup_columns(): void {
		global $wpdb;

		$feedback_table     = self::get_feedback_table_name();
		$feedback_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $feedback_table ),
		);
		$feedback_col_names = array();
		foreach ( $feedback_cols as $col ) {
			$col_data             = (array) $col;
			$feedback_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'clickup_task_id', $feedback_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN clickup_task_id varchar(50) NOT NULL DEFAULT '' AFTER attachment_id",
					$feedback_table,
				),
			);
		}
	}

	/**
	 * Add device_context column to feedbacks table.
	 *
	 * @return void
	 */
	protected static function migrate_device_context_column(): void {
		global $wpdb;

		$feedback_table     = self::get_feedback_table_name();
		$feedback_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $feedback_table ),
		);
		$feedback_col_names = array();
		foreach ( $feedback_cols as $col ) {
			$col_data             = (array) $col;
			$feedback_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'device_context', $feedback_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN device_context varchar(50) NOT NULL DEFAULT '' AFTER status",
					$feedback_table,
				),
			);
		}
	}

	/**
	 * Add screenshot_uri column to existing tables.
	 *
	 * @return void
	 */
	protected static function migrate_screenshot_column(): void {
		global $wpdb;

		$feedback_table     = self::get_feedback_table_name();
		$feedback_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $feedback_table ),
		);
		$feedback_col_names = array();

		foreach ( $feedback_cols as $col ) {
			$col_data             = (array) $col;
			$feedback_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'screenshot_uri', $feedback_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN screenshot_uri longtext NULL AFTER attachment_id',
					$feedback_table,
				),
			);
		}

		$replies_table     = self::get_replies_table_name();
		$replies_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $replies_table ),
		);
		$replies_col_names = array();

		foreach ( $replies_cols as $col ) {
			$col_data            = (array) $col;
			$replies_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'screenshot_uri', $replies_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					'ALTER TABLE %i ADD COLUMN screenshot_uri longtext NULL AFTER attachment_id',
					$replies_table,
				),
			);
		}
	}

	/**
	 * Add priority column to feedbacks table.
	 *
	 * @return void
	 */
	protected static function migrate_priority_column(): void {
		global $wpdb;

		$feedback_table     = self::get_feedback_table_name();
		$feedback_cols      = $wpdb->get_results(
			$wpdb->prepare( 'SHOW COLUMNS FROM %i', $feedback_table ),
		);
		$feedback_col_names = array();
		foreach ( $feedback_cols as $col ) {
			$col_data             = (array) $col;
			$feedback_col_names[] = $col_data['Field'];
		}

		if ( ! in_array( 'priority', $feedback_col_names, true ) ) {
			$wpdb->query(
				$wpdb->prepare(
					"ALTER TABLE %i ADD COLUMN priority varchar(20) NOT NULL DEFAULT 'normal' AFTER status",
					$feedback_table,
				),
			);
		}
	}

	/**
	 * Get feedback table name.
	 *
	 * @return string
	 */
	public static function get_feedback_table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'visual_feedbacks';
	}

	/**
	 * Get replies table name.
	 *
	 * @return string
	 */
	public static function get_replies_table_name(): string {
		global $wpdb;

		return $wpdb->prefix . 'visual_feedback_replies';
	}

	/**
	 * Create or update plugin tables.
	 *
	 * @return void
	 */
	protected static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$feedback_table  = self::get_feedback_table_name();
		$replies_table   = self::get_replies_table_name();

		$feedback_sql = "CREATE TABLE {$feedback_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			page_url text NOT NULL,
			page_hash char(32) NOT NULL,
			page_title varchar(255) NOT NULL DEFAULT '',
			locale varchar(20) NOT NULL DEFAULT '',
			selector text NOT NULL,
			anchor_x decimal(12,2) NOT NULL DEFAULT 0,
			anchor_y decimal(12,2) NOT NULL DEFAULT 0,
			offset_x decimal(10,4) NOT NULL DEFAULT 0,
			offset_y decimal(10,4) NOT NULL DEFAULT 0,
			author_user_id bigint(20) unsigned DEFAULT NULL,
			author_name varchar(191) NOT NULL DEFAULT '',
			author_email varchar(191) NOT NULL DEFAULT '',
			content longtext NOT NULL,
            attachment_url varchar(500) NOT NULL DEFAULT '',
			attachment_id varchar(255) DEFAULT NULL,
			screenshot_uri longtext NULL,
			status varchar(20) NOT NULL DEFAULT 'open',
			priority varchar(20) NOT NULL DEFAULT 'normal',
			device_context varchar(50) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY page_hash (page_hash),
			KEY status (status),
			KEY author_user_id (author_user_id)
		) {$charset_collate};";

		$replies_sql = "CREATE TABLE {$replies_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			feedback_id bigint(20) unsigned NOT NULL,
			parent_reply_id bigint(20) unsigned DEFAULT NULL,
			author_user_id bigint(20) unsigned DEFAULT NULL,
			author_name varchar(191) NOT NULL DEFAULT '',
			author_email varchar(191) NOT NULL DEFAULT '',
			content longtext NOT NULL,
			attachment_url varchar(500) NOT NULL DEFAULT '',
			attachment_id varchar(255) DEFAULT NULL,
			screenshot_uri longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY feedback_id (feedback_id),
			KEY parent_reply_id (parent_reply_id),
			KEY author_user_id (author_user_id)
		) {$charset_collate};";

		dbDelta( $feedback_sql );
		dbDelta( $replies_sql );

		update_option(
			RA_Visual_Feedback_Widget_Plugin::DB_VERSION_OPTION,
			RA_Visual_Feedback_Widget_Plugin::DB_VERSION,
		);

		if (
			false ===
			get_option( RA_Visual_Feedback_Widget_Plugin::OPTION_NAME, false )
		) {
			add_option(
				RA_Visual_Feedback_Widget_Plugin::OPTION_NAME,
				RA_Visual_Feedback_Widget_Plugin::get_default_settings(),
			);
		}
	}
}
