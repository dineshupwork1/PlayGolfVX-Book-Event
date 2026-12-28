<?php
/**
 * Daily refresh of Square seller tokens that expire within seven days.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Square_Cron {

	const HOOK = 'pgvxbe_square_refresh_tokens';

	/**
	 * Register the schedule and the worker.
	 *
	 * @return void
	 */
	public static function register() {
		self::schedule();
		add_action( self::HOOK, array( 'PGVXBE_Square_OAuth', 'refresh_expiring' ) );
	}

	/**
	 * Ensure the daily event exists after the plugin is already active.
	 *
	 * @return void
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Remove the event on deactivation.
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}
}
