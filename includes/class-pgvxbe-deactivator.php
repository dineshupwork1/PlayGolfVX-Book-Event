<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Deactivator {

	public static function deactivate() {
		PGVXBE_Square_Cron::unschedule();
		delete_option( 'pgvxbe_stripe_pub_key' );
		delete_option( 'pgvxbe_stripe_secret_key' );
		delete_option( 'pgvxbe_stripe_client_id' );
		flush_rewrite_rules();
	}
}
