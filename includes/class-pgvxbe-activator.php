<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Activator {

	public static function activate() {
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( plugin_basename( PGVXBE_PLUGIN_FILE ) );
			wp_die( esc_html__( 'PlayGolfVX Book Event requires PHP 7.4 or higher.', 'playgolfvx-book-event' ) );
		}

		global $wp_version;
		if ( version_compare( $wp_version, '5.8', '<' ) ) {
			deactivate_plugins( plugin_basename( PGVXBE_PLUGIN_FILE ) );
			wp_die( esc_html__( 'PlayGolfVX Book Event requires WordPress 5.8 or higher.', 'playgolfvx-book-event' ) );
		}

		self::rename_legacy_payment_columns();
		self::create_tables();

		update_option( 'pgvxbe_db_version', PGVXBE_DB_VERSION );

		if ( ! get_option( 'pgvxbe_encryption_key' ) ) {
			update_option( 'pgvxbe_encryption_key', wp_generate_password( 32, true, true ) );
		}

		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		$installed = get_option( 'pgvxbe_db_version', '0' );
		if ( version_compare( (string) $installed, PGVXBE_DB_VERSION, '>=' ) ) {
			return;
		}

		self::rename_legacy_payment_columns();
		self::create_tables();

		global $wpdb;
		$table = $wpdb->prefix . 'pgvxbe_entries';
		$cols  = $wpdb->get_col( "DESC {$table}", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $cols && ! in_array( 'entry_type', $cols, true ) ) {
			$wpdb->query( "ALTER TABLE {$table} ADD entry_type VARCHAR(30) NOT NULL DEFAULT 'booking' AFTER location_id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ( $cols ) {
			$wpdb->query( "ALTER TABLE {$table} MODIFY event_type_id BIGINT(20) UNSIGNED DEFAULT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} MODIFY preferred_date DATE DEFAULT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} MODIFY preferred_time TIME DEFAULT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} MODIFY duration_hours TINYINT(1) DEFAULT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} MODIFY number_of_guests INT(11) DEFAULT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} MODIFY pricing_tier VARCHAR(20) DEFAULT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		update_option( 'pgvxbe_db_version', PGVXBE_DB_VERSION );
	}

	/**
	 * Keep old Stripe IDs readable under legacy column names.
	 *
	 * dbDelta cannot rename a column, so this runs before the schema update.
	 *
	 * @return void
	 */
	public static function rename_legacy_payment_columns() {
		global $wpdb;
		$locations = $wpdb->prefix . 'pgvxbe_locations';
		$entries   = $wpdb->prefix . 'pgvxbe_entries';
		self::rename_column( $locations, 'stripe_account_id', 'legacy_stripe_account_id', 'VARCHAR(255) DEFAULT NULL' );
		self::rename_column( $entries, 'stripe_payment_intent_id', 'legacy_stripe_payment_id', 'VARCHAR(255) DEFAULT NULL' );
		self::rename_column( $entries, 'stripe_charge_id', 'legacy_stripe_charge_id', 'VARCHAR(255) DEFAULT NULL' );
		self::rename_column( $entries, 'stripe_account_id', 'legacy_stripe_account_id', 'VARCHAR(255) DEFAULT NULL' );
	}

	/**
	 * Rename one column when the old name still exists.
	 *
	 * @param string $table Table name.
	 * @param string $from  Current column.
	 * @param string $to    New column.
	 * @param string $definition SQL type clause.
	 * @return void
	 */
	private static function rename_column( $table, $from, $to, $definition ) {
		global $wpdb;
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return;
		}
		$columns = $wpdb->get_col( "DESC {$table}", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $columns || ! in_array( $from, $columns, true ) || in_array( $to, $columns, true ) ) {
			return;
		}
		$wpdb->query( "ALTER TABLE {$table} CHANGE {$from} {$to} {$definition}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$p               = $wpdb->prefix . 'pgvxbe_';

		$sql = "CREATE TABLE {$p}locations (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(255) NOT NULL,
			slug VARCHAR(255) NOT NULL,
			address TEXT DEFAULT NULL,
			email VARCHAR(255) DEFAULT NULL,
			phone VARCHAR(50) DEFAULT NULL,
			description TEXT DEFAULT NULL,
			legacy_stripe_account_id VARCHAR(255) DEFAULT NULL,
			square_merchant_id VARCHAR(64) DEFAULT NULL,
			square_location_id VARCHAR(64) DEFAULT NULL,
			square_access_token LONGTEXT DEFAULT NULL,
			square_refresh_token LONGTEXT DEFAULT NULL,
			square_token_expires_at DATETIME DEFAULT NULL,
			square_scopes TEXT DEFAULT NULL,
			square_status VARCHAR(30) NOT NULL DEFAULT 'not_connected',
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug)
		) $charset_collate;

		CREATE TABLE {$p}event_types (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			location_id BIGINT(20) UNSIGNED NOT NULL,
			title VARCHAR(255) NOT NULL,
			description TEXT DEFAULT NULL,
			price_title VARCHAR(255) DEFAULT NULL,
			price VARCHAR(100) DEFAULT NULL,
			image_id BIGINT(20) UNSIGNED DEFAULT NULL,
			show_beverage TINYINT(1) NOT NULL DEFAULT 1,
			sort_order INT(11) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY location_id (location_id)
		) $charset_collate;

		CREATE TABLE {$p}food_packages (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_type_id BIGINT(20) UNSIGNED NOT NULL,
			title VARCHAR(255) NOT NULL,
			image_id BIGINT(20) UNSIGNED DEFAULT NULL,
			price DECIMAL(10,2) DEFAULT NULL,
			price_per VARCHAR(100) DEFAULT NULL,
			description_lines TEXT DEFAULT NULL,
			off_peak_price_2hr DECIMAL(10,2) DEFAULT NULL,
			off_peak_price_3hr DECIMAL(10,2) DEFAULT NULL,
			peak_price_2hr DECIMAL(10,2) DEFAULT NULL,
			peak_price_3hr DECIMAL(10,2) DEFAULT NULL,
			sort_order INT(11) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY event_type_id (event_type_id)
		) $charset_collate;

		CREATE TABLE {$p}beverage_packages (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			event_type_id BIGINT(20) UNSIGNED NOT NULL,
			title VARCHAR(255) NOT NULL,
			image_id BIGINT(20) UNSIGNED DEFAULT NULL,
			price DECIMAL(10,2) DEFAULT NULL,
			price_per VARCHAR(100) DEFAULT NULL,
			description_lines TEXT DEFAULT NULL,
			off_peak_price_2hr DECIMAL(10,2) DEFAULT NULL,
			off_peak_price_3hr DECIMAL(10,2) DEFAULT NULL,
			peak_price_2hr DECIMAL(10,2) DEFAULT NULL,
			peak_price_3hr DECIMAL(10,2) DEFAULT NULL,
			sort_order INT(11) NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY event_type_id (event_type_id)
		) $charset_collate;

		CREATE TABLE {$p}hours (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			location_id BIGINT(20) UNSIGNED NOT NULL,
			day_number TINYINT(1) NOT NULL,
			day_name VARCHAR(20) NOT NULL,
			start_time TIME NOT NULL DEFAULT '08:00:00',
			end_time TIME NOT NULL DEFAULT '22:00:00',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY location_day (location_id, day_number)
		) $charset_collate;

		CREATE TABLE {$p}timing (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			location_id BIGINT(20) UNSIGNED NOT NULL,
			timing_type VARCHAR(20) NOT NULL,
			days VARCHAR(50) NOT NULL,
			start_time TIME DEFAULT NULL,
			end_time TIME DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY location_id (location_id)
		) $charset_collate;

		CREATE TABLE {$p}entries (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			reference_number VARCHAR(20) NOT NULL,
			location_id BIGINT(20) UNSIGNED NOT NULL,
			entry_type VARCHAR(30) NOT NULL DEFAULT 'booking',
			event_type_id BIGINT(20) UNSIGNED DEFAULT NULL,
			preferred_date DATE DEFAULT NULL,
			preferred_time TIME DEFAULT NULL,
			duration_hours TINYINT(1) DEFAULT NULL,
			number_of_guests INT(11) DEFAULT NULL,
			food_package_id BIGINT(20) UNSIGNED DEFAULT NULL,
			beverage_package_id BIGINT(20) UNSIGNED DEFAULT NULL,
			beverage_option VARCHAR(20) NOT NULL DEFAULT 'continue',
			first_name VARCHAR(100) NOT NULL,
			last_name VARCHAR(100) NOT NULL,
			email VARCHAR(255) NOT NULL,
			phone VARCHAR(50) DEFAULT NULL,
			additional_notes TEXT DEFAULT NULL,
			pricing_tier VARCHAR(20) DEFAULT NULL,
			food_package_price DECIMAL(10,2) DEFAULT NULL,
			beverage_package_price DECIMAL(10,2) DEFAULT NULL,
			total_price DECIMAL(10,2) DEFAULT NULL,
			deposit_amount DECIMAL(10,2) DEFAULT NULL,
			payment_status VARCHAR(30) NOT NULL DEFAULT 'pending',
			legacy_stripe_payment_id VARCHAR(255) DEFAULT NULL,
			legacy_stripe_charge_id VARCHAR(255) DEFAULT NULL,
			legacy_stripe_account_id VARCHAR(255) DEFAULT NULL,
			square_payment_id VARCHAR(255) DEFAULT NULL,
			square_location_id VARCHAR(64) DEFAULT NULL,
			square_merchant_id VARCHAR(64) DEFAULT NULL,
			square_receipt_url TEXT DEFAULT NULL,
			square_card_brand VARCHAR(40) DEFAULT NULL,
			square_card_last4 VARCHAR(4) DEFAULT NULL,
			square_fee_amount DECIMAL(10,2) DEFAULT NULL,
			square_idempotency_key VARCHAR(45) DEFAULT NULL,
			square_client_token VARCHAR(64) DEFAULT NULL,
			square_dispute_state VARCHAR(40) DEFAULT NULL,
			square_paid_at DATETIME DEFAULT NULL,
			emails_sent TINYINT(1) NOT NULL DEFAULT 0,
			submission_snapshot LONGTEXT DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY reference_number (reference_number),
			KEY location_id (location_id),
			KEY event_type_id (event_type_id)
		) $charset_collate;

		CREATE TABLE {$p}logs (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			entry_id BIGINT(20) UNSIGNED DEFAULT NULL,
			log_type VARCHAR(50) NOT NULL,
			log_level VARCHAR(20) NOT NULL DEFAULT 'info',
			message TEXT NOT NULL,
			context LONGTEXT DEFAULT NULL,
			ip_address VARCHAR(45) DEFAULT NULL,
			user_agent TEXT DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY entry_id (entry_id),
			KEY log_type (log_type),
			KEY log_level (log_level)
		) $charset_collate;

		CREATE TABLE {$p}refunds (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			entry_id BIGINT(20) UNSIGNED NOT NULL,
			square_refund_id VARCHAR(255) DEFAULT NULL,
			idempotency_key VARCHAR(45) NOT NULL,
			amount DECIMAL(10,2) NOT NULL,
			app_fee_amount DECIMAL(10,2) DEFAULT NULL,
			currency VARCHAR(3) NOT NULL DEFAULT 'USD',
			reason VARCHAR(192) DEFAULT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'PENDING',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY idempotency_key (idempotency_key),
			KEY square_refund_id (square_refund_id),
			KEY entry_id (entry_id)
		) $charset_collate;

		CREATE TABLE {$p}square_events (
			event_id VARCHAR(80) NOT NULL,
			event_type VARCHAR(80) NOT NULL,
			merchant_id VARCHAR(64) DEFAULT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (event_id)
		) $charset_collate;";

		dbDelta( $sql );
	}
}
