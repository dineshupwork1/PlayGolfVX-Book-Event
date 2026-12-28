<?php
/**
 * Square settings, OAuth actions, and admin refunds.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Square_Admin {

	/**
	 * Save Square settings posted from the Square screen.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! isset( $_POST['pgvxbe_save_square'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'pgvxbe_save_square' );

		$environment = isset( $_POST['pgvxbe_square_environment'] ) ? sanitize_key( wp_unslash( $_POST['pgvxbe_square_environment'] ) ) : 'sandbox';
		update_option( 'pgvxbe_square_environment', 'production' === $environment ? 'production' : 'sandbox' );

		if ( isset( $_POST['pgvxbe_square_application_id'] ) ) {
			update_option( 'pgvxbe_square_application_id', sanitize_text_field( wp_unslash( $_POST['pgvxbe_square_application_id'] ) ) );
		}

		$this->save_secret( 'pgvxbe_square_application_secret' );
		$this->save_secret( 'pgvxbe_square_webhook_signature_key' );

		$currency = isset( $_POST['pgvxbe_square_currency'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['pgvxbe_square_currency'] ) ) ) : 'USD';
		update_option( 'pgvxbe_square_currency', $currency ? $currency : 'USD' );

		$fee_type = isset( $_POST['pgvxbe_square_fee_type'] ) ? sanitize_key( wp_unslash( $_POST['pgvxbe_square_fee_type'] ) ) : 'none';
		if ( ! in_array( $fee_type, array( 'none', 'percent', 'fixed' ), true ) ) {
			$fee_type = 'none';
		}
		$fee_value = isset( $_POST['pgvxbe_square_fee_value'] ) ? (float) wp_unslash( $_POST['pgvxbe_square_fee_value'] ) : 0;
		if ( $fee_value < 0 ) {
			$fee_value = 0;
		}
		if ( 'percent' === $fee_type && $fee_value > 90 ) {
			$fee_value = 90;
		}
		update_option( 'pgvxbe_square_fee_type', $fee_type );
		update_option( 'pgvxbe_square_fee_value', $fee_value );

		update_option( 'pgvxbe_square_apple_pay', empty( $_POST['pgvxbe_square_apple_pay'] ) ? '0' : '1' );
		update_option( 'pgvxbe_square_google_pay', empty( $_POST['pgvxbe_square_google_pay'] ) ? '0' : '1' );
		update_option( 'pgvxbe_square_cash_app', empty( $_POST['pgvxbe_square_cash_app'] ) ? '0' : '1' );

		add_action(
			'admin_notices',
			function () {
				PGVXBE_Admin::notice( 'Square settings saved. Reconnect a location if you turned the platform fee on after it was connected.' );
			}
		);
	}

	/**
	 * Start OAuth for one location.
	 *
	 * @return void
	 */
	public function connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'playgolfvx-book-event' ) );
		}
		$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
		check_admin_referer( 'pgvxbe_square_connect_' . $location_id );
		$url = PGVXBE_Square_OAuth::authorize_url( $location_id );
		if ( is_wp_error( $url ) ) {
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-square', array( 'square_error' => 'setup' ) ) );
			exit;
		}
		wp_redirect( $url );
		exit;
	}

	/**
	 * Revoke and forget one location.
	 *
	 * @return void
	 */
	public function disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'playgolfvx-book-event' ) );
		}
		$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
		check_admin_referer( 'pgvxbe_square_disconnect_' . $location_id );
		PGVXBE_Square_OAuth::disconnect( $location_id );
		wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-square', array( 'square_disconnected' => '1' ) ) );
		exit;
	}

	/**
	 * Save the Square location chosen after OAuth.
	 *
	 * @return void
	 */
	public function pick_location() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'playgolfvx-book-event' ) );
		}
		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		check_admin_referer( 'pgvxbe_square_pick_' . $location_id );
		$square_location_id = isset( $_POST['square_location_id'] ) ? sanitize_text_field( wp_unslash( $_POST['square_location_id'] ) ) : '';
		$choices            = get_transient( 'pgvxbe_sq_locs_' . $location_id );
		$allowed            = array();
		if ( is_array( $choices ) ) {
			foreach ( $choices as $choice ) {
				if ( ! empty( $choice['id'] ) ) {
					$allowed[] = $choice['id'];
				}
			}
		}
		if ( ! $square_location_id || ! in_array( $square_location_id, $allowed, true ) ) {
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-square', array( 'square_error' => 'location' ) ) );
			exit;
		}
		PGVXBE_Square_OAuth::assign_square_location( $location_id, $square_location_id );
		wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-square', array( 'square_connected' => '1' ) ) );
		exit;
	}

	/**
	 * Refund a paid deposit, in full or in part.
	 *
	 * When the original payment collected an application fee, a proportional
	 * share of that fee is sent as app_fee_money. Square returns that share
	 * from the developer account. Omitting it would leave the fee with the
	 * developer. The fee amount never exceeds the fee that is still unrefunded.
	 *
	 * @return void
	 */
	public function refund() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'playgolfvx-book-event' ) );
		}
		$entry_id = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		check_admin_referer( 'pgvxbe_square_refund_' . $entry_id );

		$entry  = PGVXBE_Utilities::get_entry( $entry_id );
		$back   = PGVXBE_Utilities::admin_url( 'pgvxbe-entries', array( 'action' => 'view', 'id' => $entry_id ) );
		$amount = isset( $_POST['refund_amount'] ) ? round( (float) wp_unslash( $_POST['refund_amount'] ), 2 ) : 0;
		$reason = isset( $_POST['refund_reason'] ) ? sanitize_text_field( wp_unslash( $_POST['refund_reason'] ) ) : '';
		$reason = substr( $reason, 0, 192 );

		if ( ! $entry || empty( $entry->square_payment_id ) || $amount <= 0 ) {
			wp_safe_redirect( add_query_arg( 'refund_error', '1', $back ) );
			exit;
		}
		if ( ! in_array( $entry->payment_status, array( 'paid', 'partially_refunded' ), true ) ) {
			wp_safe_redirect( add_query_arg( 'refund_error', '1', $back ) );
			exit;
		}

		global $wpdb;
		$already = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(amount), 0) FROM ' . PGVXBE_Utilities::table( 'refunds' ) . ' WHERE entry_id = %d AND status IN (%s, %s)',
				$entry_id,
				'COMPLETED',
				'PENDING'
			)
		);
		$remaining = round( (float) $entry->deposit_amount - $already, 2 );
		if ( $amount > $remaining + 0.001 ) {
			wp_safe_redirect( add_query_arg( 'refund_error', 'amount', $back ) );
			exit;
		}

		$location = PGVXBE_Utilities::get_location( $entry->location_id );
		$token    = $location ? PGVXBE_Square::access_token( $location ) : '';
		if ( ! $token ) {
			wp_safe_redirect( add_query_arg( 'refund_error', 'token', $back ) );
			exit;
		}

		$idempotency = wp_generate_uuid4();
		$body        = array(
			'idempotency_key' => $idempotency,
			'payment_id'      => $entry->square_payment_id,
			'amount_money'    => array(
				'amount'   => (int) round( $amount * 100 ),
				'currency' => PGVXBE_Square::currency(),
			),
			'reason'          => $reason ? $reason : 'Booking deposit refund',
		);
		$fee_cents = $this->refund_fee_cents( $entry, $amount );
		if ( $fee_cents > 0 ) {
			$body['app_fee_money'] = array(
				'amount'   => $fee_cents,
				'currency' => PGVXBE_Square::currency(),
			);
		}

		$wpdb->insert(
			PGVXBE_Utilities::table( 'refunds' ),
			array(
				'entry_id'        => $entry_id,
				'idempotency_key' => $idempotency,
				'amount'          => $amount,
				'app_fee_amount'  => round( $fee_cents / 100, 2 ),
				'currency'        => PGVXBE_Square::currency(),
				'reason'          => $body['reason'],
				'status'          => 'PENDING',
			)
		);
		$refund_row_id = (int) $wpdb->insert_id;

		$result = PGVXBE_Square::refund_payment( $token, $body );
		if ( is_wp_error( $result ) || empty( $result['refund']['id'] ) ) {
			$wpdb->update(
				PGVXBE_Utilities::table( 'refunds' ),
				array(
					'status'     => 'FAILED',
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $refund_row_id )
			);
			wp_safe_redirect( add_query_arg( 'refund_error', 'square', $back ) );
			exit;
		}

		$remote = $result['refund'];
		$wpdb->update(
			PGVXBE_Utilities::table( 'refunds' ),
			array(
				'square_refund_id' => sanitize_text_field( $remote['id'] ),
				'status'           => isset( $remote['status'] ) ? sanitize_text_field( $remote['status'] ) : 'PENDING',
				'updated_at'       => current_time( 'mysql' ),
			),
			array( 'id' => $refund_row_id )
		);
		if ( isset( $remote['status'] ) && 'COMPLETED' === $remote['status'] ) {
			PGVXBE_Square_Webhook::refresh_entry_refund_status( $entry_id );
		}
		PGVXBE_Utilities::log( 'square', 'Square refund requested.', array( 'refund_id' => $remote['id'], 'amount' => $amount ), 'info', $entry_id );
		wp_safe_redirect( add_query_arg( 'refunded', '1', $back ) );
		exit;
	}

	/**
	 * Render the Square settings screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/square-settings.php';
	}

	/**
	 * Store a secret only when the admin typed a new value.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	private function save_secret( $option ) {
		if ( ! isset( $_POST[ $option ] ) ) {
			return;
		}
		$value = sanitize_text_field( wp_unslash( $_POST[ $option ] ) );
		if ( '' === trim( $value ) || 0 === strpos( $value, '••••' ) ) {
			return;
		}
		$sealed = PGVXBE_Square::seal( $value );
		if ( ! is_wp_error( $sealed ) ) {
			update_option( $option, $sealed );
		}
	}

	/**
	 * Proportional application fee to return with this refund, in cents.
	 *
	 * @param object $entry  Entry row.
	 * @param float  $amount Refund amount in major units.
	 * @return int
	 */
	private function refund_fee_cents( $entry, $amount ) {
		$original_fee = (float) $entry->square_fee_amount;
		$deposit      = (float) $entry->deposit_amount;
		if ( $original_fee <= 0 || $deposit <= 0 ) {
			return 0;
		}
		global $wpdb;
		$fee_already = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(app_fee_amount), 0) FROM ' . PGVXBE_Utilities::table( 'refunds' ) . ' WHERE entry_id = %d AND status IN (%s, %s)',
				(int) $entry->id,
				'COMPLETED',
				'PENDING'
			)
		);
		$fee_left = round( $original_fee - $fee_already, 2 );
		if ( $fee_left <= 0 ) {
			return 0;
		}
		$share = round( $original_fee * ( $amount / $deposit ), 2 );
		if ( $share > $fee_left ) {
			$share = $fee_left;
		}
		return (int) round( $share * 100 );
	}
}
