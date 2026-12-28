<?php
/**
 * Per-location Square OAuth: connect, callback, refresh, and disconnect.
 *
 * @package PlayGolfVX_Book_Event
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Square_OAuth {

	/**
	 * Start the authorization-code flow for one plugin location.
	 *
	 * @param int $location_id Plugin location ID.
	 * @return string|WP_Error Authorize URL.
	 */
	public static function authorize_url( $location_id ) {
		if ( ! PGVXBE_Square::application_id() || ! PGVXBE_Square::application_secret() ) {
			return new WP_Error( 'pgvxbe_square', 'Save the Square application ID and secret first.' );
		}
		$location = PGVXBE_Utilities::get_location( $location_id );
		if ( ! $location ) {
			return new WP_Error( 'pgvxbe_square', 'Location not found.' );
		}

		$state = bin2hex( random_bytes( 16 ) );
		set_transient(
			'pgvxbe_sq_' . $state,
			array(
				'location_id' => (int) $location_id,
				'user_id'     => get_current_user_id(),
			),
			10 * MINUTE_IN_SECONDS
		);

		$args = array(
			'client_id'    => PGVXBE_Square::application_id(),
			'scope'        => implode( ' ', PGVXBE_Square::scopes() ),
			'state'        => $state,
			'redirect_uri' => PGVXBE_Square::oauth_redirect_url(),
		);
		// Sandbox ignores session=false and requires an already-open seller dashboard.
		if ( 'production' === PGVXBE_Square::environment() ) {
			$args['session'] = 'false';
		}

		return add_query_arg( $args, PGVXBE_Square::connect_host() . '/oauth2/authorize' );
	}

	/**
	 * REST callback. Validates state, exchanges the code, and stores tokens.
	 *
	 * @param WP_REST_Request $request Callback request.
	 * @return void
	 */
	public static function handle_callback( $request ) {
		$state    = sanitize_text_field( (string) $request->get_param( 'state' ) );
		$code     = sanitize_text_field( (string) $request->get_param( 'code' ) );
		$stored   = $state ? get_transient( 'pgvxbe_sq_' . $state ) : false;
		$redirect = PGVXBE_Utilities::admin_url( 'pgvxbe-square' );

		if ( ! is_array( $stored ) || empty( $stored['location_id'] ) || empty( $stored['user_id'] ) ) {
			wp_safe_redirect( add_query_arg( 'square_error', 'state', $redirect ) );
			exit;
		}
		delete_transient( 'pgvxbe_sq_' . $state );

		if ( ! is_user_logged_in() || get_current_user_id() !== (int) $stored['user_id'] || ! current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( add_query_arg( 'square_error', 'auth', $redirect ) );
			exit;
		}
		if ( ! $code ) {
			wp_safe_redirect( add_query_arg( 'square_error', 'code', $redirect ) );
			exit;
		}

		$token = PGVXBE_Square::obtain_token(
			array(
				'code'         => $code,
				'grant_type'   => 'authorization_code',
				'redirect_uri' => PGVXBE_Square::oauth_redirect_url(),
			)
		);
		if ( is_wp_error( $token ) || empty( $token['access_token'] ) || empty( $token['refresh_token'] ) ) {
			wp_safe_redirect( add_query_arg( 'square_error', 'token', $redirect ) );
			exit;
		}

		$saved = self::store_token_response( (int) $stored['location_id'], $token, true );
		if ( is_wp_error( $saved ) ) {
			wp_safe_redirect( add_query_arg( 'square_error', 'store', $redirect ) );
			exit;
		}

		$locations = PGVXBE_Square::list_locations( $token['access_token'] );
		$active    = array();
		if ( ! is_wp_error( $locations ) && ! empty( $locations['locations'] ) && is_array( $locations['locations'] ) ) {
			foreach ( $locations['locations'] as $square_location ) {
				if ( isset( $square_location['status'] ) && 'ACTIVE' === $square_location['status'] && ! empty( $square_location['id'] ) ) {
					$active[] = array(
						'id'   => sanitize_text_field( $square_location['id'] ),
						'name' => isset( $square_location['name'] ) ? sanitize_text_field( $square_location['name'] ) : $square_location['id'],
					);
				}
			}
		}

		if ( 1 === count( $active ) ) {
			self::assign_square_location( (int) $stored['location_id'], $active[0]['id'] );
			wp_safe_redirect( add_query_arg( 'square_connected', '1', $redirect ) );
			exit;
		}

		set_transient( 'pgvxbe_sq_locs_' . (int) $stored['location_id'], $active, 30 * MINUTE_IN_SECONDS );
		global $wpdb;
		$wpdb->update(
			PGVXBE_Utilities::table( 'locations' ),
			array(
				'square_status' => 'choose_location',
				'updated_at'    => current_time( 'mysql' ),
			),
			array( 'id' => (int) $stored['location_id'] )
		);
		wp_safe_redirect(
			add_query_arg(
				array(
					'square_choose' => (int) $stored['location_id'],
				),
				$redirect
			)
		);
		exit;
	}

	/**
	 * Persist encrypted tokens from ObtainToken.
	 *
	 * @param int   $location_id Plugin location ID.
	 * @param array $token       ObtainToken response.
	 * @param bool  $replace     Whether this is a new connection.
	 * @return true|WP_Error
	 */
	public static function store_token_response( $location_id, $token, $replace = false ) {
		$access  = PGVXBE_Square::seal( $token['access_token'] );
		$refresh = PGVXBE_Square::seal( $token['refresh_token'] );
		if ( is_wp_error( $access ) || is_wp_error( $refresh ) ) {
			return new WP_Error( 'pgvxbe_encrypt', 'Payment credentials could not be stored securely.' );
		}

		$expires = ! empty( $token['expires_at'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $token['expires_at'] ) ) : null;
		$scopes  = isset( $token['scopes'] ) && is_array( $token['scopes'] ) ? implode( ' ', $token['scopes'] ) : implode( ' ', PGVXBE_Square::scopes() );

		global $wpdb;
		$data = array(
			'square_access_token'     => $access,
			'square_refresh_token'    => $refresh,
			'square_token_expires_at' => $expires,
			'square_scopes'           => $scopes,
			'square_status'           => 'connected',
			'updated_at'              => current_time( 'mysql' ),
		);
		if ( $replace ) {
			$data['square_merchant_id'] = isset( $token['merchant_id'] ) ? sanitize_text_field( $token['merchant_id'] ) : '';
			$data['square_location_id'] = '';
		}
		$wpdb->update( PGVXBE_Utilities::table( 'locations' ), $data, array( 'id' => (int) $location_id ) );
		return true;
	}

	/**
	 * Save the seller location that should receive bookings.
	 *
	 * @param int    $location_id        Plugin location ID.
	 * @param string $square_location_id Square location ID.
	 * @return void
	 */
	public static function assign_square_location( $location_id, $square_location_id ) {
		global $wpdb;
		$wpdb->update(
			PGVXBE_Utilities::table( 'locations' ),
			array(
				'square_location_id' => sanitize_text_field( $square_location_id ),
				'square_status'      => 'connected',
				'updated_at'         => current_time( 'mysql' ),
			),
			array( 'id' => (int) $location_id )
		);
		delete_transient( 'pgvxbe_sq_locs_' . (int) $location_id );
	}

	/**
	 * Revoke the seller token and remove local credentials.
	 *
	 * @param int $location_id Plugin location ID.
	 * @return true|WP_Error
	 */
	public static function disconnect( $location_id ) {
		$location = PGVXBE_Utilities::get_location( $location_id );
		if ( ! $location ) {
			return new WP_Error( 'pgvxbe_square', 'Location not found.' );
		}
		$access = PGVXBE_Square::access_token( $location );
		if ( $access ) {
			$result = PGVXBE_Square::revoke_token( $access );
			if ( is_wp_error( $result ) ) {
				PGVXBE_Utilities::log( 'square', 'Square revoke failed. Local credentials were still removed.', array( 'location_id' => (int) $location_id, 'code' => $result->get_error_code() ), 'error' );
			}
		}
		self::clear_credentials( $location_id, 'not_connected' );
		return true;
	}

	/**
	 * Remove tokens after a disconnect or a revoked webhook.
	 *
	 * @param int    $location_id Plugin location ID.
	 * @param string $status      Replacement status.
	 * @return void
	 */
	public static function clear_credentials( $location_id, $status = 'not_connected' ) {
		global $wpdb;
		$wpdb->update(
			PGVXBE_Utilities::table( 'locations' ),
			array(
				'square_merchant_id'      => '',
				'square_location_id'      => '',
				'square_access_token'     => '',
				'square_refresh_token'    => '',
				'square_token_expires_at' => null,
				'square_scopes'           => '',
				'square_status'           => $status,
				'updated_at'              => current_time( 'mysql' ),
			),
			array( 'id' => (int) $location_id )
		);
	}

	/**
	 * Refresh tokens that expire within seven days.
	 *
	 * @return void
	 */
	public static function refresh_expiring() {
		if ( ! PGVXBE_Square::application_id() || ! PGVXBE_Square::application_secret() ) {
			return;
		}
		global $wpdb;
		$table = PGVXBE_Utilities::table( 'locations' );
		$soon  = gmdate( 'Y-m-d H:i:s', time() + ( 7 * DAY_IN_SECONDS ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE square_status = %s AND square_refresh_token <> '' AND (square_token_expires_at IS NULL OR square_token_expires_at <= %s)",
				'connected',
				$soon
			)
		);
		if ( ! $rows ) {
			return;
		}
		foreach ( $rows as $location ) {
			$refresh = PGVXBE_Square::refresh_token( $location );
			if ( ! $refresh ) {
				self::mark_expired( $location );
				continue;
			}
			$result = PGVXBE_Square::obtain_token(
				array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $refresh,
				)
			);
			if ( is_wp_error( $result ) || empty( $result['access_token'] ) || empty( $result['refresh_token'] ) ) {
				self::mark_expired( $location );
				continue;
			}
			$saved = self::store_token_response( (int) $location->id, $result, false );
			if ( is_wp_error( $saved ) ) {
				self::mark_expired( $location );
			}
		}
	}

	/**
	 * Mark a location expired and email the site admin once per day.
	 *
	 * @param object $location Location row.
	 * @return void
	 */
	public static function mark_expired( $location ) {
		global $wpdb;
		$wpdb->update(
			PGVXBE_Utilities::table( 'locations' ),
			array(
				'square_status' => 'token_expired',
				'updated_at'    => current_time( 'mysql' ),
			),
			array( 'id' => (int) $location->id )
		);
		$mail_key = 'pgvxbe_sq_mail_' . (int) $location->id;
		if ( get_transient( $mail_key ) ) {
			return;
		}
		set_transient( $mail_key, 1, DAY_IN_SECONDS );
		wp_mail(
			get_option( 'admin_email' ),
			'Square connection expired: ' . $location->name,
			'Square payments are paused for ' . $location->name . ' because the access token could not be refreshed. Open PlayGolfVX Book Event → Square and reconnect that location.'
		);
		PGVXBE_Utilities::log( 'square', 'Square token refresh failed.', array( 'location_id' => (int) $location->id ), 'error' );
	}
}
