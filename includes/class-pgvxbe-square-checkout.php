<?php
/**
 * Creates a pending booking, charges its deposit with Square, and records the result.
 *
 * The amount is always recalculated on the server. The browser sends a payment
 * token from the Web Payments SDK, never card data.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Square_Checkout {

	/**
	 * Stop a noisy client before it can create payments.
	 *
	 * @return true|WP_Error
	 */
	public static function rate_limit() {
		$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$rate_key = 'pgvxbe_rate_' . md5( $ip );
		$count    = (int) get_transient( $rate_key );
		if ( $count > 20 ) {
			return new WP_Error( 'pgvxbe_rate', 'Too many requests. Please try again later.', 429 );
		}
		set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Validate a public booking submission and price it on the server.
	 *
	 * @return array|WP_Error
	 */
	public static function parse_booking() {
		$location_id         = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$event_type_id       = isset( $_POST['event_type_id'] ) ? absint( $_POST['event_type_id'] ) : 0;
		$preferred_date      = isset( $_POST['preferred_date'] ) ? sanitize_text_field( wp_unslash( $_POST['preferred_date'] ) ) : '';
		$preferred_time      = isset( $_POST['preferred_time'] ) ? sanitize_text_field( wp_unslash( $_POST['preferred_time'] ) ) : '';
		$duration_hours      = isset( $_POST['duration_hours'] ) ? absint( $_POST['duration_hours'] ) : 0;
		$num_guests          = isset( $_POST['num_guests'] ) ? absint( $_POST['num_guests'] ) : 0;
		$food_package_id     = isset( $_POST['food_package_id'] ) ? absint( $_POST['food_package_id'] ) : 0;
		$beverage_package_id = isset( $_POST['beverage_package_id'] ) ? absint( $_POST['beverage_package_id'] ) : 0;
		$beverage_option     = isset( $_POST['beverage_option'] ) ? sanitize_key( wp_unslash( $_POST['beverage_option'] ) ) : 'continue';
		$first_name          = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name           = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email               = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone               = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$notes               = isset( $_POST['additional_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['additional_notes'] ) ) : '';

		if ( ! in_array( $beverage_option, array( 'continue', 'pay_by_host', 'cash_bar' ), true ) ) {
			$beverage_option = 'continue';
		}
		if ( ! $location_id || ! $event_type_id || ! $preferred_date || ! $preferred_time || ! in_array( $duration_hours, array( 2, 3 ), true ) || $num_guests < 1 ) {
			return new WP_Error( 'pgvxbe_booking', 'Please complete all booking details.', 400 );
		}
		if ( strtotime( $preferred_date ) < strtotime( date( 'Y-m-d' ) ) ) {
			return new WP_Error( 'pgvxbe_booking', 'Please select a future date.', 400 );
		}
		if ( ! $first_name || ! $last_name || ! is_email( $email ) || ! $phone ) {
			return new WP_Error( 'pgvxbe_booking', 'Please complete your contact information.', 400 );
		}

		$location   = PGVXBE_Utilities::get_location( $location_id );
		$event_type = PGVXBE_Utilities::get_event_type( $event_type_id );
		if ( ! $location || 'active' !== $location->status || ! $event_type || (int) $event_type->location_id !== $location_id ) {
			return new WP_Error( 'pgvxbe_booking', 'Invalid location or event type.', 400 );
		}

		$food = $food_package_id ? PGVXBE_Utilities::get_food_package( $food_package_id ) : null;
		if ( $food && (int) $food->event_type_id !== $event_type_id ) {
			return new WP_Error( 'pgvxbe_booking', 'Invalid food package.', 400 );
		}

		global $wpdb;
		$active_bev_count = 0;
		if ( (int) $event_type->show_beverage === 1 ) {
			$active_bev_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM ' . PGVXBE_Utilities::table( 'beverage_packages' ) . ' WHERE event_type_id = %d AND status = %s',
					$event_type_id,
					'active'
				)
			);
		}

		$is_alt_bev = in_array( $beverage_option, array( 'pay_by_host', 'cash_bar' ), true );
		if ( $active_bev_count < 1 && $is_alt_bev ) {
			$beverage_option = 'continue';
			$is_alt_bev      = false;
		}

		$bev = null;
		if ( $is_alt_bev ) {
			$beverage_package_id = 0;
		} elseif ( $beverage_package_id ) {
			$bev = PGVXBE_Utilities::get_bev_package( $beverage_package_id );
			if ( ! $bev || (int) $bev->event_type_id !== $event_type_id ) {
				return new WP_Error( 'pgvxbe_booking', 'Invalid beverage package.', 400 );
			}
		} elseif ( $active_bev_count > 0 ) {
			return new WP_Error( 'pgvxbe_booking', 'Please select a drink package.', 400 );
		}

		$pricing_tier = PGVXBE_Utilities::get_pricing_tier( $location_id, $preferred_date, $preferred_time );
		$prices       = PGVXBE_Utilities::calculate_price( $food, $bev, $pricing_tier, $duration_hours, $num_guests, $beverage_option );

		return array(
			'location'   => $location,
			'event_type' => $event_type,
			'food'       => $food,
			'bev'        => $bev,
			'prices'     => $prices,
			'row'        => array(
				'location_id'            => $location_id,
				'entry_type'             => 'booking',
				'event_type_id'          => $event_type_id,
				'preferred_date'         => $preferred_date,
				'preferred_time'         => PGVXBE_Utilities::normalize_time( $preferred_time ),
				'duration_hours'         => $duration_hours,
				'number_of_guests'       => $num_guests,
				'food_package_id'        => $food_package_id ? $food_package_id : null,
				'beverage_package_id'    => $beverage_package_id ? $beverage_package_id : null,
				'beverage_option'        => $beverage_option,
				'first_name'             => $first_name,
				'last_name'              => $last_name,
				'email'                  => $email,
				'phone'                  => $phone,
				'additional_notes'       => $notes,
				'pricing_tier'           => $pricing_tier,
				'food_package_price'     => $prices['food_total'],
				'beverage_package_price' => $prices['beverage_total'],
				'total_price'            => $prices['grand_total'],
				'deposit_amount'         => $prices['deposit_amount'],
			),
			'snapshot'   => array(
				'location_id'      => $location_id,
				'event_type'       => $event_type,
				'food_package'     => $food,
				'beverage_package' => $bev,
				'pricing_tier'     => $pricing_tier,
				'prices'           => $prices,
				'booking'          => array(
					'preferred_date' => $preferred_date,
					'preferred_time' => $preferred_time,
					'duration_hours' => $duration_hours,
					'num_guests'     => $num_guests,
				),
				'contact'          => array(
					'first_name'       => $first_name,
					'last_name'        => $last_name,
					'email'            => $email,
					'phone'            => $phone,
					'additional_notes' => $notes,
				),
			),
		);
	}

	/**
	 * Insert a priced booking row.
	 *
	 * @param array  $parsed         Result of parse_booking().
	 * @param string $payment_status Initial status.
	 * @param array  $extra          Additional columns.
	 * @return object|WP_Error Saved entry.
	 */
	public static function insert_entry( $parsed, $payment_status, $extra = array() ) {
		global $wpdb;
		$row = array_merge(
			$parsed['row'],
			array(
				'reference_number'    => PGVXBE_Utilities::generate_reference_number(),
				'payment_status'      => $payment_status,
				'submission_snapshot' => wp_json_encode( $parsed['snapshot'] ),
				'emails_sent'         => 0,
			),
			$extra
		);
		$inserted = $wpdb->insert( PGVXBE_Utilities::table( 'entries' ), $row );
		if ( ! $inserted ) {
			PGVXBE_Utilities::log( 'error', 'Failed to save booking entry.', array( 'db' => $wpdb->last_error ), 'error' );
			return new WP_Error( 'pgvxbe_db', 'Booking could not be saved. Please contact us.', 500 );
		}
		return PGVXBE_Utilities::get_entry( (int) $wpdb->insert_id );
	}

	/**
	 * Save a pending booking and return the amount the browser must verify.
	 *
	 * @return array|WP_Error
	 */
	public static function prepare() {
		$limited = self::rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$parsed = self::parse_booking();
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}
		if ( (float) $parsed['prices']['deposit_amount'] <= 0 ) {
			return new WP_Error( 'pgvxbe_booking', 'No payment is due for this booking.', 400 );
		}
		if ( ! PGVXBE_Square::location_can_charge( $parsed['location'] ) ) {
			return new WP_Error( 'pgvxbe_unavailable', 'Payments are unavailable for this location. Please contact the venue.', 400 );
		}

		$token = bin2hex( random_bytes( 16 ) );
		$entry = self::insert_entry(
			$parsed,
			'pending',
			array(
				'square_idempotency_key' => wp_generate_uuid4(),
				'square_client_token'    => $token,
				'square_merchant_id'     => $parsed['location']->square_merchant_id,
				'square_location_id'     => $parsed['location']->square_location_id,
			)
		);
		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		return array(
			'entry_id'          => (int) $entry->id,
			'pay_token'         => $token,
			'reference_number'  => $entry->reference_number,
			'amount'            => number_format( (float) $entry->deposit_amount, 2, '.', '' ),
			'currency'          => PGVXBE_Square::currency(),
			'square_location_id'=> $parsed['location']->square_location_id,
		);
	}

	/**
	 * Charge the pending booking with a Web Payments SDK token.
	 *
	 * @return array|WP_Error
	 */
	public static function charge() {
		$limited = self::rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}

		$entry_id  = isset( $_POST['entry_id'] ) ? absint( $_POST['entry_id'] ) : 0;
		$pay_token = isset( $_POST['pay_token'] ) ? sanitize_text_field( wp_unslash( $_POST['pay_token'] ) ) : '';
		$source_id = isset( $_POST['source_id'] ) ? sanitize_text_field( wp_unslash( $_POST['source_id'] ) ) : '';
		$verify    = isset( $_POST['verification_token'] ) ? sanitize_text_field( wp_unslash( $_POST['verification_token'] ) ) : '';

		if ( ! $entry_id || ! $pay_token || ! $source_id || ! $verify ) {
			return new WP_Error( 'pgvxbe_booking', 'Payment could not be started. Please try again.', 400 );
		}

		$entry = self::entry_by_token( $entry_id, $pay_token );
		if ( ! $entry ) {
			return new WP_Error( 'pgvxbe_booking', 'This payment session has expired. Please try again.', 400 );
		}
		if ( 'paid' === $entry->payment_status ) {
			return self::success_payload( $entry );
		}
		if ( 'pending' !== $entry->payment_status && 'processing' !== $entry->payment_status ) {
			return new WP_Error( 'pgvxbe_booking', 'This payment can no longer be completed. Please start again.', 400 );
		}

		$location = PGVXBE_Utilities::get_location( $entry->location_id );
		if ( ! PGVXBE_Square::location_can_charge( $location ) ) {
			return new WP_Error( 'pgvxbe_unavailable', 'Payments are unavailable for this location. Please contact the venue.', 400 );
		}

		$cents = (int) round( (float) $entry->deposit_amount * 100 );
		if ( $cents < 1 ) {
			return new WP_Error( 'pgvxbe_booking', 'No payment is due for this booking.', 400 );
		}

		$body = array(
			'source_id'           => $source_id,
			'idempotency_key'     => $entry->square_idempotency_key,
			'amount_money'        => array(
				'amount'   => $cents,
				'currency' => PGVXBE_Square::currency(),
			),
			'location_id'         => $location->square_location_id,
			'reference_id'        => $entry->reference_number,
			'note'                => 'PlayGolfVX event deposit ' . $entry->reference_number,
			'autocomplete'        => true,
			'verification_token'  => $verify,
			'buyer_email_address' => $entry->email,
		);
		$fee_cents = PGVXBE_Square::fee_cents( $cents );
		if ( $fee_cents > 0 ) {
			$body['app_fee_money'] = array(
				'amount'   => $fee_cents,
				'currency' => PGVXBE_Square::currency(),
			);
		}

		$token  = PGVXBE_Square::access_token( $location );
		$result = PGVXBE_Square::create_payment( $token, $body );
		if ( is_wp_error( $result ) ) {
			if ( 'http_request_failed' === $result->get_error_code() ) {
				return new WP_Error( 'pgvxbe_timeout', 'We could not confirm the payment. Please try again. You will not be charged twice.', 504 );
			}
			self::mark_failed( $entry );
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), 402 );
		}

		$payment = isset( $result['payment'] ) ? $result['payment'] : array();
		if ( isset( $payment['status'] ) && 'APPROVED' === $payment['status'] && ! empty( $payment['id'] ) ) {
			$completed = PGVXBE_Square::complete_payment( $token, $payment['id'] );
			if ( ! is_wp_error( $completed ) && isset( $completed['payment'] ) ) {
				$payment = $completed['payment'];
			}
		}

		$status = self::apply_payment( $entry, $payment );
		$entry  = PGVXBE_Utilities::get_entry( $entry->id );
		if ( 'failed' === $status ) {
			return new WP_Error( 'pgvxbe_declined', PGVXBE_Square::customer_message( 'CARD_DECLINED' ), 402 );
		}
		return self::success_payload( $entry );
	}

	/**
	 * Record a Square payment against a booking. Safe to call more than once.
	 *
	 * @param object $entry   Entry row.
	 * @param array  $payment Square Payment object.
	 * @return string Local payment status.
	 */
	public static function apply_payment( $entry, $payment ) {
		global $wpdb;
		$remote = isset( $payment['status'] ) ? (string) $payment['status'] : '';
		$map    = array(
			'COMPLETED' => 'paid',
			'APPROVED'  => 'processing',
			'PENDING'   => 'processing',
			'FAILED'    => 'failed',
			'CANCELED'  => 'failed',
		);
		$local = isset( $map[ $remote ] ) ? $map[ $remote ] : 'failed';
		if ( in_array( $entry->payment_status, array( 'paid', 'refunded', 'partially_refunded', 'disputed' ), true ) && 'paid' !== $local ) {
			return $entry->payment_status;
		}

		$card = array();
		if ( isset( $payment['card_details']['card'] ) && is_array( $payment['card_details']['card'] ) ) {
			$card = $payment['card_details']['card'];
		}
		$fee = 0.0;
		if ( isset( $payment['app_fee_money']['amount'] ) ) {
			$fee = round( ( (int) $payment['app_fee_money']['amount'] ) / 100, 2 );
		}

		$update = array(
			'square_payment_id'  => isset( $payment['id'] ) ? sanitize_text_field( $payment['id'] ) : $entry->square_payment_id,
			'square_location_id' => isset( $payment['location_id'] ) ? sanitize_text_field( $payment['location_id'] ) : $entry->square_location_id,
			'square_card_brand'  => isset( $card['card_brand'] ) ? sanitize_text_field( $card['card_brand'] ) : '',
			'square_card_last4'  => isset( $card['last_4'] ) ? sanitize_text_field( $card['last_4'] ) : '',
			'square_receipt_url' => isset( $payment['receipt_url'] ) ? esc_url_raw( $payment['receipt_url'] ) : '',
			'square_fee_amount'  => $fee,
			'payment_status'     => $local,
			'updated_at'         => current_time( 'mysql' ),
		);
		if ( 'paid' === $local ) {
			$update['square_paid_at'] = current_time( 'mysql' );
		}
		$wpdb->update( PGVXBE_Utilities::table( 'entries' ), $update, array( 'id' => (int) $entry->id ) );

		if ( 'paid' === $local && empty( $entry->emails_sent ) ) {
			PGVXBE_Emails::send_user_confirmation( $entry->id );
			PGVXBE_Emails::send_admin_notification( $entry->id );
			$wpdb->update(
				PGVXBE_Utilities::table( 'entries' ),
				array( 'emails_sent' => 1 ),
				array( 'id' => (int) $entry->id ),
				array( '%d' ),
				array( '%d' )
			);
			PGVXBE_Utilities::log( 'payment', 'Square payment completed.', array( 'payment_id' => $update['square_payment_id'] ), 'info', $entry->id );
		} elseif ( 'failed' === $local ) {
			PGVXBE_Utilities::log( 'payment', 'Square payment failed.', array( 'payment_id' => $update['square_payment_id'], 'status' => $remote ), 'error', $entry->id );
		}
		return $local;
	}

	/**
	 * A failed attempt keeps the row and rotates the idempotency key.
	 *
	 * @param object $entry Entry row.
	 * @return void
	 */
	public static function mark_failed( $entry ) {
		global $wpdb;
		$wpdb->update(
			PGVXBE_Utilities::table( 'entries' ),
			array(
				'payment_status'         => 'failed',
				'square_idempotency_key' => wp_generate_uuid4(),
				'updated_at'             => current_time( 'mysql' ),
			),
			array( 'id' => (int) $entry->id )
		);
	}

	/**
	 * Load a pending booking only when the browser still has its pay token.
	 *
	 * @param int    $entry_id  Entry ID.
	 * @param string $pay_token Unpredictable token returned by prepare().
	 * @return object|null
	 */
	public static function entry_by_token( $entry_id, $pay_token ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . PGVXBE_Utilities::table( 'entries' ) . ' WHERE id = %d AND square_client_token = %s LIMIT 1',
				$entry_id,
				$pay_token
			)
		);
	}

	/**
	 * Thank-you payload shared with the existing booking response.
	 *
	 * @param object $entry Entry row.
	 * @return array
	 */
	public static function success_payload( $entry ) {
		return array(
			'reference_number' => $entry->reference_number,
			'entry_id'         => (int) $entry->id,
			'payment_status'   => $entry->payment_status,
			'deposit_amount'   => (float) $entry->deposit_amount,
			'book_a_call_url'  => get_option( 'pgvxbe_book_a_call_url', '#' ),
			'home_url'         => get_option( 'pgvxbe_home_url', home_url( '/' ) ),
		);
	}

	/**
	 * Send the JSON response for a checkout result.
	 *
	 * @param array|WP_Error $result Checkout result.
	 * @return void
	 */
	public static function respond( $result ) {
		if ( is_wp_error( $result ) ) {
			$status = (int) $result->get_error_data();
			if ( $status < 400 ) {
				$status = 400;
			}
			wp_send_json_error( array( 'message' => $result->get_error_message() ), $status );
		}
		wp_send_json_success( $result );
	}
}
