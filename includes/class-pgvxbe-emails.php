<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Emails {

	public static function send_user_confirmation( $entry_id ) {
		$data = self::get_entry_email_data( $entry_id );
		if ( ! $data ) {
			return false;
		}

		if ( ! empty( $data['is_inquiry'] ) ) {
			$subject = sprintf( 'Your Large Party Inquiry — Reference #%s', $data['reference_number'] );
		} else {
			$subject = sprintf( 'Your Event Booking Request — Reference #%s', $data['reference_number'] );
		}
		$body    = self::render_template( 'email-user.php', $data );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent    = wp_mail( $data['email'], $subject, $body, $headers );

		PGVXBE_Utilities::log(
			'email',
			$sent ? 'User confirmation email sent.' : 'User confirmation email failed.',
			array( 'to' => $data['email'] ),
			$sent ? 'info' : 'error',
			$entry_id
		);

		return $sent;
	}

	public static function send_admin_notification( $entry_id ) {
		$data = self::get_entry_email_data( $entry_id );
		if ( ! $data ) {
			return false;
		}

		$to      = ! empty( $data['location_email'] ) ? $data['location_email'] : get_option( 'admin_email' );
		if ( ! empty( $data['is_inquiry'] ) ) {
			$subject = sprintf( 'New 18+ Guest Inquiry — #%s — %s', $data['reference_number'], $data['location_name'] );
		} else {
			$subject = sprintf( 'New Event Booking Request — #%s — %s', $data['reference_number'], $data['location_name'] );
		}
		$body    = self::render_template( 'email-admin.php', $data );
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sent    = wp_mail( $to, $subject, $body, $headers );

		PGVXBE_Utilities::log(
			'email',
			$sent ? 'Admin notification email sent.' : 'Admin notification email failed.',
			array( 'to' => $to ),
			$sent ? 'info' : 'error',
			$entry_id
		);

		return $sent;
	}

	public static function get_entry_email_data( $entry_id ) {
		$entry = PGVXBE_Utilities::get_entry( $entry_id );
		if ( ! $entry ) {
			return array();
		}

		$is_inquiry = isset( $entry->entry_type ) && 'large_party_inquiry' === $entry->entry_type;
		$location   = PGVXBE_Utilities::get_location( $entry->location_id );
		$event_type = $entry->event_type_id ? PGVXBE_Utilities::get_event_type( $entry->event_type_id ) : null;
		$food       = $entry->food_package_id ? PGVXBE_Utilities::get_food_package( $entry->food_package_id ) : null;
		$bev        = $entry->beverage_package_id ? PGVXBE_Utilities::get_bev_package( $entry->beverage_package_id ) : null;

		$bev_title = $bev ? $bev->title : '';
		if ( 'pay_by_host' === $entry->beverage_option ) {
			$beverage_display = 'Pay By Host';
		} elseif ( 'cash_bar' === $entry->beverage_option ) {
			$beverage_display = 'Cash Bar';
		} else {
			$beverage_display = $bev_title ? $bev_title : '—';
		}

		$payment_info = '';
		if ( ! empty( $entry->square_payment_id ) ) {
			$payment_info .= '<p>Square payment: ' . esc_html( $entry->square_payment_id ) . '</p>';
			if ( ! empty( $entry->square_card_brand ) || ! empty( $entry->square_card_last4 ) ) {
				$payment_info .= '<p>Card: ' . esc_html( trim( $entry->square_card_brand . ' •••• ' . $entry->square_card_last4 ) ) . '</p>';
			}
			if ( ! empty( $entry->square_receipt_url ) ) {
				$payment_info .= '<p>Receipt: <a href="' . esc_url( $entry->square_receipt_url ) . '">View receipt</a></p>';
			}
		}
		if ( ! empty( $entry->legacy_stripe_payment_id ) ) {
			$payment_info .= '<p>Legacy Stripe payment: ' . esc_html( $entry->legacy_stripe_payment_id ) . '</p>';
			if ( ! empty( $entry->legacy_stripe_charge_id ) ) {
				$payment_info .= '<p>Legacy Stripe charge: ' . esc_html( $entry->legacy_stripe_charge_id ) . '</p>';
			}
		}

		return array(
			'reference_number'      => $entry->reference_number,
			'first_name'            => $entry->first_name,
			'last_name'             => $entry->last_name,
			'email'                 => $entry->email,
			'phone'                 => $entry->phone,
			'additional_notes'      => $entry->additional_notes,
			'location_name'         => $location ? $location->name : '',
			'location_email'        => $location ? $location->email : '',
			'is_inquiry'            => $is_inquiry,
			'entry_type'            => isset( $entry->entry_type ) ? $entry->entry_type : 'booking',
			'event_type_title'      => $is_inquiry ? '18+ Guest Inquiry' : ( $event_type ? $event_type->title : '' ),
			'preferred_date'        => $entry->preferred_date,
			'preferred_time_display'=> PGVXBE_Utilities::format_time_range( $entry->preferred_time, $entry->duration_hours ),
			'duration_hours'        => $entry->duration_hours,
			'num_guests'            => $entry->number_of_guests,
			'food_package_title'    => $food ? $food->title : '—',
			'food_package_price'    => PGVXBE_Utilities::format_price( $entry->food_package_price ),
			'beverage_display'      => $beverage_display,
			'total_price'           => PGVXBE_Utilities::format_price( $entry->total_price ),
			'deposit_amount'        => PGVXBE_Utilities::format_price( $entry->deposit_amount ),
			'pricing_tier'          => $entry->pricing_tier,
			'payment_status'        => $entry->payment_status,
			'created_at'            => $entry->created_at,
			'payment_info'          => $payment_info,
			'stripe_charge_info'    => $payment_info,
			'entry_admin_url'       => PGVXBE_Utilities::admin_url( 'pgvxbe-entries', array( 'action' => 'view', 'id' => $entry->id ) ),
		);
	}

	private static function render_template( $file, $vars ) {
		$path = PGVXBE_PLUGIN_DIR . 'templates/' . $file;
		if ( ! file_exists( $path ) ) {
			return '';
		}
		ob_start();
		$pgvxbe_email = $vars;
		include $path;
		return ob_get_clean();
	}
}
