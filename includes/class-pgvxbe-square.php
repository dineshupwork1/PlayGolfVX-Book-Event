<?php
/**
 * Square REST client and plugin-wide Square settings.
 *
 * API version is pinned with the Square-Version header. Payments use the
 * seller's OAuth access token so funds settle in that seller's account.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Square {

	/**
	 * Pinned Square-Version. Latest published version on the Square changelog
	 * at the time of this integration (developer.squareup.com/docs/changelog/connect).
	 */
	const API_VERSION = '2026-11-18';

	/**
	 * Sandbox or production.
	 *
	 * @return string
	 */
	public static function environment() {
		$env = get_option( 'pgvxbe_square_environment', 'sandbox' );
		return 'production' === $env ? 'production' : 'sandbox';
	}

	/**
	 * Application ID. This value is public and is sent to the browser.
	 *
	 * @return string
	 */
	public static function application_id() {
		return sanitize_text_field( (string) get_option( 'pgvxbe_square_application_id', '' ) );
	}

	/**
	 * Decrypted application secret. Never print or log this.
	 *
	 * @return string
	 */
	public static function application_secret() {
		return (string) PGVXBE_Utilities::option_encrypted( 'pgvxbe_square_application_secret' );
	}

	/**
	 * Decrypted webhook signature key.
	 *
	 * @return string
	 */
	public static function webhook_signature_key() {
		return (string) PGVXBE_Utilities::option_encrypted( 'pgvxbe_square_webhook_signature_key' );
	}

	/**
	 * ISO currency. USD is the only currency this booking form charges.
	 *
	 * @return string
	 */
	public static function currency() {
		$currency = strtoupper( sanitize_text_field( (string) get_option( 'pgvxbe_square_currency', 'USD' ) ) );
		return $currency ? $currency : 'USD';
	}

	/**
	 * Fee mode: none, percent, or fixed.
	 *
	 * @return string
	 */
	public static function fee_type() {
		$type = get_option( 'pgvxbe_square_fee_type', 'none' );
		return in_array( $type, array( 'none', 'percent', 'fixed' ), true ) ? $type : 'none';
	}

	/**
	 * Fee value. Percent is 0–100. Fixed is a major-unit amount (dollars).
	 *
	 * @return float
	 */
	public static function fee_value() {
		return max( 0, (float) get_option( 'pgvxbe_square_fee_value', 0 ) );
	}

	/**
	 * Whether CreatePayment must include app_fee_money.
	 *
	 * @return bool
	 */
	public static function fee_enabled() {
		return 'none' !== self::fee_type() && self::fee_value() > 0;
	}

	/**
	 * Wallet methods that are allowed in addition to card.
	 *
	 * @return array
	 */
	public static function wallets() {
		return array(
			'apple_pay'   => '1' === (string) get_option( 'pgvxbe_square_apple_pay', '0' ),
			'google_pay'  => '1' === (string) get_option( 'pgvxbe_square_google_pay', '0' ),
			'cash_app'    => '1' === (string) get_option( 'pgvxbe_square_cash_app', '0' ),
		);
	}

	/**
	 * OAuth scopes. Orders scopes are omitted because payments use reference_id.
	 * The additional-recipient scope is requested only when a platform fee is on.
	 *
	 * @return string[]
	 */
	public static function scopes() {
		$scopes = array(
			'MERCHANT_PROFILE_READ',
			'PAYMENTS_READ',
			'PAYMENTS_WRITE',
		);
		if ( self::fee_enabled() ) {
			$scopes[] = 'PAYMENTS_WRITE_ADDITIONAL_RECIPIENTS';
		}
		return $scopes;
	}

	/**
	 * Connect API host for the selected environment.
	 *
	 * @return string
	 */
	public static function connect_host() {
		return 'production' === self::environment()
			? 'https://connect.squareup.com'
			: 'https://connect.squareupsandbox.com';
	}

	/**
	 * Web Payments SDK script URL.
	 *
	 * @return string
	 */
	public static function sdk_url() {
		return 'production' === self::environment()
			? 'https://web.squarecdn.com/v1/square.js'
			: 'https://sandbox.web.squarecdn.com/v1/square.js';
	}

	/**
	 * Notification URL that must be registered in the Square Developer Console.
	 *
	 * @return string
	 */
	public static function webhook_url() {
		return rest_url( 'pgvxbe/v1/square/webhook' );
	}

	/**
	 * OAuth redirect URL that must be registered on the application.
	 *
	 * @return string
	 */
	public static function oauth_redirect_url() {
		return rest_url( 'pgvxbe/v1/square/callback' );
	}

	/**
	 * Application fee in the currency's smallest unit.
	 *
	 * Square caps the fee at 90% of the charge when the charge is at least
	 * $5 USD, and 60% when it is below $5. A fee of zero, or a fee that would
	 * exceed that cap, is omitted so CreatePayment is not sent an invalid fee.
	 *
	 * @param int $charge_cents Deposit amount in cents.
	 * @return int
	 */
	public static function fee_cents( $charge_cents ) {
		$charge_cents = (int) $charge_cents;
		if ( $charge_cents < 1 || ! self::fee_enabled() ) {
			return 0;
		}

		if ( 'percent' === self::fee_type() ) {
			$cents = (int) round( $charge_cents * self::fee_value() / 100 );
		} else {
			$cents = (int) round( self::fee_value() * 100 );
		}

		$threshold = 500;
		$max_ratio = ( $charge_cents >= $threshold ) ? 0.90 : 0.60;
		$max       = (int) floor( $charge_cents * $max_ratio );
		if ( $cents < 1 || $cents > $max ) {
			return 0;
		}
		return $cents;
	}

	/**
	 * Whether this plugin location can accept a card payment right now.
	 *
	 * @param object $location Location row.
	 * @return bool
	 */
	public static function location_can_charge( $location ) {
		if ( ! $location || empty( $location->square_location_id ) || 'connected' !== (string) $location->square_status ) {
			return false;
		}
		if ( ! self::application_id() || ! self::application_secret() ) {
			return false;
		}
		if ( empty( $location->square_token_expires_at ) || strtotime( $location->square_token_expires_at . ' UTC' ) <= time() ) {
			return false;
		}
		if ( self::fee_enabled() ) {
			$scopes = (string) $location->square_scopes;
			if ( false === strpos( $scopes, 'PAYMENTS_WRITE_ADDITIONAL_RECIPIENTS' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Human status for the Square settings table.
	 *
	 * @param object $location Location row.
	 * @return string
	 */
	public static function status_label( $location ) {
		$status = $location && isset( $location->square_status ) ? (string) $location->square_status : 'not_connected';
		if ( 'connected' === $status && ! empty( $location->square_token_expires_at ) && strtotime( $location->square_token_expires_at . ' UTC' ) <= time() ) {
			return 'Token expired';
		}
		$labels = array(
			'connected'       => 'Connected',
			'not_connected'   => 'Not connected',
			'token_expired'   => 'Token expired',
			'choose_location' => 'Choose a Square location',
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : 'Not connected';
	}

	/**
	 * Decrypted seller access token.
	 *
	 * @param object $location Location row.
	 * @return string
	 */
	public static function access_token( $location ) {
		if ( ! $location || empty( $location->square_access_token ) ) {
			return '';
		}
		return (string) PGVXBE_Encryption::decrypt( $location->square_access_token );
	}

	/**
	 * Decrypted seller refresh token.
	 *
	 * @param object $location Location row.
	 * @return string
	 */
	public static function refresh_token( $location ) {
		if ( ! $location || empty( $location->square_refresh_token ) ) {
			return '';
		}
		return (string) PGVXBE_Encryption::decrypt( $location->square_refresh_token );
	}

	/**
	 * Encrypt a token for storage. Returns WP_Error if encryption fails.
	 *
	 * @param string $plaintext Token.
	 * @return string|WP_Error
	 */
	public static function seal( $plaintext ) {
		$sealed = PGVXBE_Encryption::encrypt( $plaintext );
		if ( '' === $sealed ) {
			return new WP_Error( 'pgvxbe_encrypt', 'Payment credentials could not be stored securely.' );
		}
		return $sealed;
	}

	/**
	 * Map a Square error code to a sentence a customer can act on.
	 *
	 * @param string $code Square error code.
	 * @return string
	 */
	public static function customer_message( $code ) {
		$messages = array(
			'CARD_DECLINED'                       => 'Your card was declined. Try another card.',
			'GENERIC_DECLINE'                     => 'Your card was declined. Try another card.',
			'INSUFFICIENT_FUNDS'                  => 'Your card was declined for insufficient funds.',
			'CVV_FAILURE'                         => 'The security code does not match. Check the CVV and try again.',
			'VERIFY_CVV_FAILURE'                  => 'The security code does not match. Check the CVV and try again.',
			'ADDRESS_VERIFICATION_FAILURE'        => 'The postal code does not match the card. Check it and try again.',
			'VERIFY_AVS_FAILURE'                  => 'The postal code does not match the card. Check it and try again.',
			'INVALID_CARD'                        => 'Those card details are not valid. Check the card number and try again.',
			'INVALID_EXPIRATION'                  => 'The expiration date is not valid.',
			'EXPIRATION_FAILURE'                  => 'The expiration date is not valid.',
			'CARD_EXPIRED'                        => 'This card is expired.',
			'PAN_FAILURE'                         => 'The card number is not valid.',
			'CARD_TOKEN_EXPIRED'                  => 'The payment session expired. Refresh the page and try again.',
			'CARD_TOKEN_USED'                     => 'This payment was already submitted. Refresh the page and try again.',
			'CARD_DECLINED_VERIFICATION_REQUIRED' => 'Your bank needs extra verification. Try again or use another card.',
			'TRANSACTION_LIMIT'                   => 'This charge is above the card limit.',
			'VOICE_FAILURE'                       => 'Your bank declined this charge. Try another card.',
			'ALLOWABLE_PIN_TRIES_EXCEEDED'        => 'Your card was declined. Try another card.',
		);
		return isset( $messages[ $code ] ) ? $messages[ $code ] : 'Payment could not be completed. Please try again or use another card.';
	}

	/**
	 * Authorized request to the Square REST API.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Path beginning with /v2 or /oauth2.
	 * @param array  $body   JSON body.
	 * @param string $token  Bearer token, or empty for the token endpoint.
	 * @param array  $headers Extra headers.
	 * @return array|WP_Error Decoded JSON, or WP_Error with a Square code.
	 */
	public static function request( $method, $path, $body = array(), $token = '', $headers = array() ) {
		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 20,
			'headers' => array_merge(
				array(
					'Square-Version' => self::API_VERSION,
					'Content-Type'   => 'application/json',
					'Accept'         => 'application/json',
				),
				$headers
			),
		);
		if ( $token ) {
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
		if ( ! empty( $body ) && 'GET' !== $args['method'] ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::connect_host() . $path, $args );
		if ( is_wp_error( $response ) ) {
			PGVXBE_Utilities::log( 'square', 'Square request failed: ' . $response->get_error_code(), array( 'path' => $path ), 'error' );
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( $code < 200 || $code >= 300 ) {
			$error_code = 'square_error';
			if ( ! empty( $data['errors'][0]['code'] ) ) {
				$error_code = sanitize_key( $data['errors'][0]['code'] );
			}
			PGVXBE_Utilities::log(
				'square',
				'Square API error.',
				array(
					'path'     => $path,
					'status'   => $code,
					'code'     => $error_code,
					'category' => isset( $data['errors'][0]['category'] ) ? $data['errors'][0]['category'] : '',
				),
				'error'
			);
			return new WP_Error( $error_code, self::customer_message( strtoupper( $error_code ) ), array( 'status' => $code ) );
		}
		return $data;
	}

	/**
	 * Exchange an authorization code or refresh a seller token.
	 *
	 * @param array $body ObtainToken body without the client credentials.
	 * @return array|WP_Error
	 */
	public static function obtain_token( $body ) {
		$body['client_id']     = self::application_id();
		$body['client_secret'] = self::application_secret();
		return self::request( 'POST', '/oauth2/token', $body );
	}

	/**
	 * Revoke a seller access token.
	 *
	 * @param string $access_token Seller token.
	 * @return array|WP_Error
	 */
	public static function revoke_token( $access_token ) {
		return self::request(
			'POST',
			'/oauth2/revoke',
			array(
				'client_id'    => self::application_id(),
				'access_token' => $access_token,
			),
			'',
			array(
				'Authorization' => 'Client ' . self::application_secret(),
			)
		);
	}

	/**
	 * Seller locations for the connected merchant.
	 *
	 * @param string $access_token Seller token.
	 * @return array|WP_Error
	 */
	public static function list_locations( $access_token ) {
		return self::request( 'GET', '/v2/locations', array(), $access_token );
	}

	/**
	 * Create a payment on the seller account.
	 *
	 * @param string $access_token Seller token.
	 * @param array  $body         CreatePayment body.
	 * @return array|WP_Error
	 */
	public static function create_payment( $access_token, $body ) {
		return self::request( 'POST', '/v2/payments', $body, $access_token );
	}

	/**
	 * Complete an approved payment.
	 *
	 * @param string $access_token Seller token.
	 * @param string $payment_id   Payment ID.
	 * @return array|WP_Error
	 */
	public static function complete_payment( $access_token, $payment_id ) {
		$path = '/v2/payments/' . rawurlencode( $payment_id ) . '/complete';
		return self::request( 'POST', $path, array(), $access_token );
	}

	/**
	 * Refund a completed payment.
	 *
	 * @param string $access_token Seller token.
	 * @param array  $body         RefundPayment body.
	 * @return array|WP_Error
	 */
	public static function refund_payment( $access_token, $body ) {
		return self::request( 'POST', '/v2/refunds', $body, $access_token );
	}
}
