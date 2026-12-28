<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Stripe_Connect {

	public function handle_callback() {
		if ( ! isset( $_GET['page'] ) || 'pgvxbe-stripe-connect' !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$action      = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
		if ( ! $location_id || ! in_array( $action, array( 'return', 'refresh' ), true ) ) {
			return;
		}

		$location = PGVXBE_Utilities::get_location( $location_id );
		if ( ! $location || empty( $location->stripe_account_id ) ) {
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'location_id' => $location_id, 'error' => 1 ) ) );
			exit;
		}

		if ( 'refresh' === $action ) {
			$return_url  = PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'action' => 'return', 'location_id' => $location_id ) );
			$refresh_url = PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'action' => 'refresh', 'location_id' => $location_id ) );
			$link        = PGVXBE_Stripe::create_account_link( $location->stripe_account_id, $refresh_url, $return_url );
			if ( is_wp_error( $link ) || empty( $link['url'] ) ) {
				PGVXBE_Utilities::log( 'stripe_connect', 'Refresh link failed.', array( 'location_id' => $location_id ), 'error' );
				wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'location_id' => $location_id, 'error' => 1 ) ) );
				exit;
			}
			wp_safe_redirect( $link['url'] );
			exit;
		}

		$acct = PGVXBE_Stripe::retrieve_account( $location->stripe_account_id );
		if ( is_wp_error( $acct ) ) {
			PGVXBE_Utilities::log( 'stripe_connect', 'Return retrieve failed: ' . $acct->get_error_message(), array( 'location_id' => $location_id ), 'error' );
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'location_id' => $location_id, 'error' => 1 ) ) );
			exit;
		}

		$complete = ! empty( $acct['details_submitted'] ) || ! empty( $acct['charges_enabled'] );
		PGVXBE_Utilities::log(
			'stripe_connect',
			$complete ? 'Stripe onboarding completed.' : 'Stripe onboarding returned incomplete.',
			array( 'location_id' => $location_id, 'account' => $location->stripe_account_id )
		);
		wp_safe_redirect(
			PGVXBE_Utilities::admin_url(
				'pgvxbe-stripe-connect',
				array(
					'location_id' => $location_id,
					$complete ? 'connected' : 'incomplete' => 1,
				)
			)
		);
		exit;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['action'], $_GET['location_id'] ) && 'disconnect' === $_GET['action'] ) {
			$location_id = absint( $_GET['location_id'] );
			check_admin_referer( 'pgvxbe_stripe_disconnect_' . $location_id );
			global $wpdb;
			$wpdb->update(
				PGVXBE_Utilities::table( 'locations' ),
				array( 'stripe_account_id' => '' ),
				array( 'id' => $location_id ),
				array( '%s' ),
				array( '%d' )
			);
			PGVXBE_Utilities::log( 'stripe_connect', 'Stripe disconnected.', array( 'location_id' => $location_id ) );
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-stripe-connect', array( 'location_id' => $location_id, 'disconnected' => 1 ) ) );
			exit;
		}

		include PGVXBE_PLUGIN_DIR . 'admin/partials/stripe-connect.php';
	}
}
