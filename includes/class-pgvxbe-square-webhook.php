<?php
/**
 * Square webhook receiver.
 *
 * The signature is HMAC-SHA256 of the exact notification URL plus the raw
 * body, compared in constant time with x-square-hmacsha256-signature.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Square_Webhook {

	/**
	 * Register the public REST route.
	 *
	 * @return void
	 */
	public static function register() {
		register_rest_route(
			'pgvxbe/v1',
			'/square/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'pgvxbe/v1',
			'/square/callback',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'oauth_callback' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * OAuth redirect target.
	 *
	 * @param WP_REST_Request $request Callback request.
	 * @return void
	 */
	public static function oauth_callback( $request ) {
		PGVXBE_Square_OAuth::handle_callback( $request );
	}

	/**
	 * Verify and apply one Square event.
	 *
	 * @param WP_REST_Request $request Webhook request.
	 * @return WP_REST_Response
	 */
	public static function handle( $request ) {
		$body      = $request->get_body();
		$signature = (string) $request->get_header( 'x-square-hmacsha256-signature' );
		$key       = PGVXBE_Square::webhook_signature_key();
		if ( ! $key || ! self::signature_is_valid( $body, $signature, $key ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid_signature' ), 403 );
		}

		$event = json_decode( $body, true );
		if ( ! is_array( $event ) || empty( $event['event_id'] ) || empty( $event['type'] ) ) {
			return new WP_REST_Response( array( 'error' => 'invalid_event' ), 400 );
		}

		if ( ! self::claim_event( $event ) ) {
			return new WP_REST_Response( array( 'ok' => true, 'duplicate' => true ), 200 );
		}

		$merchant_id = isset( $event['merchant_id'] ) ? sanitize_text_field( $event['merchant_id'] ) : '';
		$type        = sanitize_text_field( $event['type'] );
		$object      = array();
		if ( isset( $event['data']['object'] ) && is_array( $event['data']['object'] ) ) {
			$object = $event['data']['object'];
		}

		if ( 'oauth.authorization.revoked' === $type ) {
			self::revoke_merchant( $merchant_id );
		} elseif ( in_array( $type, array( 'payment.created', 'payment.updated' ), true ) && isset( $object['payment'] ) ) {
			self::sync_payment( $object['payment'] );
		} elseif ( in_array( $type, array( 'refund.created', 'refund.updated' ), true ) && isset( $object['refund'] ) ) {
			self::sync_refund( $object['refund'] );
		} elseif ( in_array( $type, array( 'dispute.created', 'dispute.state.updated', 'dispute.state.changed' ), true ) && isset( $object['dispute'] ) ) {
			self::sync_dispute( $object['dispute'] );
		}

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Constant-time signature check.
	 *
	 * @param string $body      Raw body.
	 * @param string $signature Header value.
	 * @param string $key       Signature key.
	 * @return bool
	 */
	public static function signature_is_valid( $body, $signature, $key ) {
		if ( '' === $signature ) {
			return false;
		}
		$computed = base64_encode( hash_hmac( 'sha256', PGVXBE_Square::webhook_url() . $body, $key, true ) );
		return hash_equals( $computed, $signature );
	}

	/**
	 * Insert the event ID. A duplicate means Square retried and we already applied it.
	 *
	 * @param array $event Event payload.
	 * @return bool True when this delivery should be processed.
	 */
	private static function claim_event( $event ) {
		global $wpdb;
		$inserted = $wpdb->insert(
			PGVXBE_Utilities::table( 'square_events' ),
			array(
				'event_id'    => sanitize_text_field( $event['event_id'] ),
				'event_type'  => sanitize_text_field( $event['type'] ),
				'merchant_id' => isset( $event['merchant_id'] ) ? sanitize_text_field( $event['merchant_id'] ) : '',
			)
		);
		return (bool) $inserted;
	}

	/**
	 * Disconnect every plugin location for a merchant that revoked the app.
	 *
	 * @param string $merchant_id Square merchant ID.
	 * @return void
	 */
	private static function revoke_merchant( $merchant_id ) {
		if ( ! $merchant_id ) {
			return;
		}
		global $wpdb;
		$table = PGVXBE_Utilities::table( 'locations' );
		$ids   = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE square_merchant_id = %s",
				$merchant_id
			)
		);
		foreach ( $ids as $id ) {
			PGVXBE_Square_OAuth::clear_credentials( (int) $id, 'not_connected' );
		}
		PGVXBE_Utilities::log( 'square', 'Square authorization revoked.', array( 'merchant_id' => $merchant_id ), 'warning' );
	}

	/**
	 * Update the booking that owns this payment.
	 *
	 * @param array $payment Square Payment object.
	 * @return void
	 */
	private static function sync_payment( $payment ) {
		$entry = self::entry_for_payment( $payment );
		if ( ! $entry ) {
			return;
		}
		PGVXBE_Square_Checkout::apply_payment( $entry, $payment );
	}

	/**
	 * Update a stored refund and the booking status.
	 *
	 * @param array $refund Square PaymentRefund object.
	 * @return void
	 */
	private static function sync_refund( $refund ) {
		global $wpdb;
		$refund_id = isset( $refund['id'] ) ? sanitize_text_field( $refund['id'] ) : '';
		if ( ! $refund_id ) {
			return;
		}
		$table = PGVXBE_Utilities::table( 'refunds' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE square_refund_id = %s LIMIT 1", $refund_id ) );
		$status = isset( $refund['status'] ) ? sanitize_text_field( $refund['status'] ) : '';
		if ( $row ) {
			$wpdb->update(
				$table,
				array(
					'status'     => $status,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => (int) $row->id )
			);
			self::refresh_entry_refund_status( (int) $row->entry_id );
			return;
		}

		$payment_id = isset( $refund['payment_id'] ) ? sanitize_text_field( $refund['payment_id'] ) : '';
		$entry      = $payment_id ? self::entry_by_payment_id( $payment_id ) : null;
		if ( ! $entry ) {
			return;
		}
		$amount = isset( $refund['amount_money']['amount'] ) ? round( ( (int) $refund['amount_money']['amount'] ) / 100, 2 ) : 0;
		$wpdb->insert(
			$table,
			array(
				'entry_id'         => (int) $entry->id,
				'square_refund_id' => $refund_id,
				'idempotency_key'  => wp_generate_uuid4(),
				'amount'           => $amount,
				'currency'         => isset( $refund['amount_money']['currency'] ) ? sanitize_text_field( $refund['amount_money']['currency'] ) : PGVXBE_Square::currency(),
				'reason'           => isset( $refund['reason'] ) ? sanitize_text_field( $refund['reason'] ) : '',
				'status'           => $status,
			)
		);
		self::refresh_entry_refund_status( (int) $entry->id );
	}

	/**
	 * Record a dispute without exposing Square's raw payload to customers.
	 *
	 * @param array $dispute Square Dispute object.
	 * @return void
	 */
	private static function sync_dispute( $dispute ) {
		$payment_id = isset( $dispute['payment_id'] ) ? sanitize_text_field( $dispute['payment_id'] ) : '';
		$entry      = $payment_id ? self::entry_by_payment_id( $payment_id ) : null;
		if ( ! $entry ) {
			return;
		}
		global $wpdb;
		$state = isset( $dispute['state'] ) ? sanitize_text_field( $dispute['state'] ) : '';
		$wpdb->update(
			PGVXBE_Utilities::table( 'entries' ),
			array(
				'square_dispute_state' => $state,
				'payment_status'       => 'disputed',
				'updated_at'           => current_time( 'mysql' ),
			),
			array( 'id' => (int) $entry->id )
		);
		PGVXBE_Utilities::log( 'square', 'Square dispute updated.', array( 'state' => $state, 'payment_id' => $payment_id ), 'warning', $entry->id );
	}

	/**
	 * Find a booking from a payment's ID or reference_id.
	 *
	 * @param array $payment Square Payment object.
	 * @return object|null
	 */
	private static function entry_for_payment( $payment ) {
		if ( ! empty( $payment['id'] ) ) {
			$by_id = self::entry_by_payment_id( $payment['id'] );
			if ( $by_id ) {
				return $by_id;
			}
		}
		if ( empty( $payment['reference_id'] ) ) {
			return null;
		}
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . PGVXBE_Utilities::table( 'entries' ) . ' WHERE reference_number = %s LIMIT 1',
				sanitize_text_field( $payment['reference_id'] )
			)
		);
	}

	/**
	 * Find a booking by its Square payment ID.
	 *
	 * @param string $payment_id Square payment ID.
	 * @return object|null
	 */
	private static function entry_by_payment_id( $payment_id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . PGVXBE_Utilities::table( 'entries' ) . ' WHERE square_payment_id = %s LIMIT 1',
				sanitize_text_field( $payment_id )
			)
		);
	}

	/**
	 * Set the booking to refunded or partially refunded from completed refunds.
	 *
	 * @param int $entry_id Entry ID.
	 * @return void
	 */
	public static function refresh_entry_refund_status( $entry_id ) {
		global $wpdb;
		$entry = PGVXBE_Utilities::get_entry( $entry_id );
		if ( ! $entry ) {
			return;
		}
		$sum = (float) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(amount), 0) FROM ' . PGVXBE_Utilities::table( 'refunds' ) . ' WHERE entry_id = %d AND status = %s',
				$entry_id,
				'COMPLETED'
			)
		);
		if ( $sum <= 0 ) {
			return;
		}
		$status = ( $sum + 0.009 >= (float) $entry->deposit_amount ) ? 'refunded' : 'partially_refunded';
		$wpdb->update(
			PGVXBE_Utilities::table( 'entries' ),
			array(
				'payment_status' => $status,
				'updated_at'     => current_time( 'mysql' ),
			),
			array( 'id' => (int) $entry_id )
		);
	}
}
