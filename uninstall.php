<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$tables = array(
	'pgvxbe_locations',
	'pgvxbe_event_types',
	'pgvxbe_food_packages',
	'pgvxbe_beverage_packages',
	'pgvxbe_hours',
	'pgvxbe_timing',
	'pgvxbe_entries',
	'pgvxbe_logs',
	'pgvxbe_refunds',
	'pgvxbe_square_events',
);

foreach ( $tables as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
}

$options = array(
	'pgvxbe_db_version',
	'pgvxbe_encryption_key',
	'pgvxbe_stripe_pub_key',
	'pgvxbe_stripe_secret_key',
	'pgvxbe_stripe_client_id',
	'pgvxbe_book_a_call_url',
	'pgvxbe_home_url',
	'pgvxbe_view_packages_url',
	'pgvxbe_inquire_url',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'pgvxbe_%'" );
