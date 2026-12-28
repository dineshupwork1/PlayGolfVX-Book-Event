<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Stripe {

	public static function secret_key() {
		return PGVXBE_Utilities::option_encrypted( 'pgvxbe_stripe_secret_key' );
	}

	public static function publishable_key() {
		return PGVXBE_Utilities::option_encrypted( 'pgvxbe_stripe_pub_key' );
	}

	public static function create_connect_account() {
		return self::request(
			'POST',
			'accounts',
			array(
				'type'             => 'standard',
				'metadata[plugin]' => 'pgvxbe',
			)
		);
	}

	public static function create_account_link( $account_id, $refresh_url, $return_url ) {
		return self::request(
			'POST',
			'account_links',
			array(
				'account'     => $account_id,
				'refresh_url' => $refresh_url,
				'return_url'  => $return_url,
				'type'        => 'account_onboarding',
			)
		);
	}

	public static function request( $method, $path, $body = array(), $account = '' ) {
		$key = self::secret_key();
		if ( ! $key ) {
			return new WP_Error( 'no_key', 'Stripe secret key is not configured.' );
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/x-www-form-urlencoded',
			),
		);

		if ( $account ) {
			$args['headers']['Stripe-Account'] = $account;
		}

		if ( ! empty( $body ) && 'GET' !== $args['method'] ) {
			$args['body'] = $body;
		}

		$url      = 'https://api.stripe.com/v1/' . ltrim( $path, '/' );
		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $data['error']['message'] ) ? $data['error']['message'] : 'Stripe API error.';
			return new WP_Error( 'stripe_error', $message, $data );
		}

		return $data;
	}

	public static function create_payment_intent( $amount, $email, $name, $destination, $metadata = array() ) {
		$body = array(
			'amount'               => intval( round( $amount * 100 ) ),
			'currency'             => 'usd',
			'receipt_email'        => $email,
			'description'          => 'PlayGolfVX Event Booking Deposit — ' . $name,
			'metadata[location_id]'=> isset( $metadata['location_id'] ) ? $metadata['location_id'] : '',
			'metadata[customer_name]' => $name,
			'metadata[plugin]'     => 'pgvxbe',
		);

		if ( $destination ) {
			$body['transfer_data[destination]'] = $destination;
		}

		return self::request( 'POST', 'payment_intents', $body );
	}

	public static function retrieve_payment_intent( $id ) {
		return self::request( 'GET', 'payment_intents/' . rawurlencode( $id ) );
	}

	public static function retrieve_account( $account_id ) {
		return self::request( 'GET', 'accounts/' . rawurlencode( $account_id ) );
	}
}
