<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Utilities {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'pgvxbe_' . $name;
	}

	public static function generate_slug( $name ) {
		return sanitize_title( $name );
	}

	public static function ensure_unique_slug( $slug, $exclude_id = 0 ) {
		global $wpdb;
		$table      = self::table( 'locations' );
		$base       = $slug ? $slug : 'location';
		$candidate  = $base;
		$i          = 2;

		while ( true ) {
			$sql = $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1", $candidate, $exclude_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$exists = $wpdb->get_var( $sql );
			if ( ! $exists ) {
				return $candidate;
			}
			$candidate = $base . '-' . $i;
			$i++;
		}
	}

	public static function generate_reference_number() {
		global $wpdb;
		$table = self::table( 'entries' );
		$last  = $wpdb->get_var( "SELECT reference_number FROM {$table} ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( $last && preg_match( '/VX-EV-(\d+)/', $last, $matches ) ) {
			$next_num = intval( $matches[1] ) + 1;
		} else {
			$next_num = 36001;
		}

		return 'VX-EV-' . str_pad( (string) $next_num, 5, '0', STR_PAD_LEFT );
	}

	public static function get_location_id_by_slug( $slug ) {
		global $wpdb;
		$table = self::table( 'locations' );
		$id    = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE slug = %s AND status = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$slug,
				'active'
			)
		);
		return $id ? (int) $id : null;
	}

	public static function get_location( $location_id ) {
		global $wpdb;
		$table = self::table( 'locations' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location_id
			)
		);
		return $row ?: null;
	}

	public static function get_event_type( $event_type_id ) {
		global $wpdb;
		$table = self::table( 'event_types' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_type_id
			)
		);
	}

	public static function get_food_package( $id ) {
		global $wpdb;
		$table = self::table( 'food_packages' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		);
	}

	public static function get_bev_package( $id ) {
		global $wpdb;
		$table = self::table( 'beverage_packages' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		);
	}

	public static function get_entry( $id ) {
		global $wpdb;
		$table = self::table( 'entries' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$id
			)
		);
	}

	public static function days_match( $days_string, $day_of_week ) {
		switch ( $days_string ) {
			case 'All Days':
				return true;
			case 'Mon-Fri':
				return in_array( $day_of_week, array( 1, 2, 3, 4, 5 ), true );
			case 'Sat-Sun':
				return in_array( $day_of_week, array( 0, 6 ), true );
			case 'Mon-Thurs':
				return in_array( $day_of_week, array( 1, 2, 3, 4 ), true );
			case 'Friday':
				return 5 === $day_of_week;
			default:
				return false;
		}
	}

	public static function get_day_group( $date ) {
		$dow = (int) date( 'w', strtotime( $date ) );
		if ( in_array( $dow, array( 0, 6 ), true ) ) {
			return 'Sat-Sun';
		}
		if ( 5 === $dow ) {
			return 'Friday';
		}
		return 'Mon-Fri';
	}

	public static function get_pricing_tier( $location_id, $date, $time ) {
		global $wpdb;
		$table       = self::table( 'timing' );
		$day_of_week = (int) date( 'w', strtotime( $date ) );
		$start_time  = self::normalize_time( $time );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE location_id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location_id
			)
		);

		$off_peak_match = false;
		$peak_match     = false;

		foreach ( (array) $rows as $row ) {
			if ( ! self::days_match( $row->days, $day_of_week ) ) {
				continue;
			}
			if ( 'off_peak' === $row->timing_type ) {
				if ( null !== $row->end_time && $start_time < self::normalize_time( $row->end_time ) ) {
					$off_peak_match = true;
				}
			} elseif ( 'peak' === $row->timing_type ) {
				if ( null !== $row->start_time && $start_time >= self::normalize_time( $row->start_time ) ) {
					$peak_match = true;
				}
			}
		}

		if ( $peak_match && ! $off_peak_match ) {
			return 'peak';
		}
		if ( $off_peak_match && ! $peak_match ) {
			return 'off_peak';
		}
		if ( $peak_match ) {
			return 'peak';
		}

		return 'off_peak';
	}

	public static function normalize_time( $time ) {
		$time = trim( (string) $time );
		if ( preg_match( '/^\d{1,2}:\d{2}(:\d{2})?$/', $time ) ) {
			$parts = explode( ':', $time );
			$h     = str_pad( $parts[0], 2, '0', STR_PAD_LEFT );
			$m     = str_pad( $parts[1], 2, '0', STR_PAD_LEFT );
			$s     = isset( $parts[2] ) ? str_pad( $parts[2], 2, '0', STR_PAD_LEFT ) : '00';
			return $h . ':' . $m . ':' . $s;
		}
		$ts = strtotime( $time );
		return $ts ? date( 'H:i:s', $ts ) : '00:00:00';
	}

	public static function sanitize_time( $time ) {
		return self::normalize_time( $time );
	}

	public static function get_duration_price( $package, $duration_hours ) {
		if ( ! $package ) {
			return null;
		}
		$duration_hours = (int) $duration_hours;
		if ( 2 === $duration_hours ) {
			if ( isset( $package->off_peak_price_2hr ) && null !== $package->off_peak_price_2hr && '' !== $package->off_peak_price_2hr ) {
				return (float) $package->off_peak_price_2hr;
			}
			if ( isset( $package->peak_price_2hr ) && null !== $package->peak_price_2hr && '' !== $package->peak_price_2hr ) {
				return (float) $package->peak_price_2hr;
			}
			return null;
		}
		if ( 3 === $duration_hours ) {
			if ( isset( $package->off_peak_price_3hr ) && null !== $package->off_peak_price_3hr && '' !== $package->off_peak_price_3hr ) {
				return (float) $package->off_peak_price_3hr;
			}
			if ( isset( $package->peak_price_3hr ) && null !== $package->peak_price_3hr && '' !== $package->peak_price_3hr ) {
				return (float) $package->peak_price_3hr;
			}
			return null;
		}
		return null;
	}

	public static function get_package_price( $package, $pricing_tier, $duration_hours, $duration_only = false ) {
		if ( ! $package ) {
			return null;
		}
		if ( $duration_only ) {
			return self::get_duration_price( $package, $duration_hours );
		}
		$duration_hours = (int) $duration_hours;
		if ( 'off_peak' === $pricing_tier && 2 === $duration_hours ) {
			return null !== $package->off_peak_price_2hr ? (float) $package->off_peak_price_2hr : null;
		}
		if ( 'off_peak' === $pricing_tier && 3 === $duration_hours ) {
			return null !== $package->off_peak_price_3hr ? (float) $package->off_peak_price_3hr : null;
		}
		if ( 'peak' === $pricing_tier && 2 === $duration_hours ) {
			return null !== $package->peak_price_2hr ? (float) $package->peak_price_2hr : null;
		}
		if ( 'peak' === $pricing_tier && 3 === $duration_hours ) {
			return null !== $package->peak_price_3hr ? (float) $package->peak_price_3hr : null;
		}
		return null;
	}

	public static function calculate_price( $food_package, $bev_package, $pricing_tier, $duration_hours, $num_guests, $bev_option ) {
		$num_guests     = max( 0, (int) $num_guests );
		$duration_hours = (int) $duration_hours;

		$food_ppp = self::get_package_price( $food_package, $pricing_tier, $duration_hours );
		$food_ppp = null === $food_ppp ? 0.0 : (float) $food_ppp;

		$bev_ppp = 0.0;
		// Pay By Host and Cash Bar are beverage choices priced at zero.
		if ( ! in_array( $bev_option, array( 'pay_by_host', 'cash_bar' ), true ) && $bev_package ) {
			$tmp     = self::get_package_price( $bev_package, $pricing_tier, $duration_hours, true );
			$bev_ppp = null === $tmp ? 0.0 : (float) $tmp;
		}

		$food_total     = round( $food_ppp * $num_guests, 2 );
		$beverage_total = round( $bev_ppp * $num_guests, 2 );
		$grand_total    = round( $food_total + $beverage_total, 2 );
		$deposit_amount = round( $grand_total * 0.20, 2 );

		return array(
			'food_price_per_person' => $food_ppp,
			'bev_price_per_person'  => $bev_ppp,
			'food_total'            => $food_total,
			'beverage_total'        => $beverage_total,
			'grand_total'           => $grand_total,
			'deposit_amount'        => $deposit_amount,
			'pricing_tier'          => $pricing_tier,
		);
	}

	public static function format_price( $amount ) {
		return '$' . number_format( (float) $amount, 2 );
	}

	public static function get_time_slots( $location_id, $date ) {
		global $wpdb;
		$table       = self::table( 'hours' );
		$day_of_week = (int) date( 'w', strtotime( $date ) );

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE location_id = %d AND day_number = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location_id,
				$day_of_week
			)
		);

		if ( ! $row ) {
			return array();
		}

		$start = strtotime( $date . ' ' . $row->start_time );
		$end   = strtotime( $date . ' ' . $row->end_time );
		$slots = array();

		if ( ! $start || ! $end || $end <= $start ) {
			return array();
		}

		$current = $start;
		while ( $current + ( 30 * 60 ) <= $end ) {
			$slots[] = date( 'H:i', $current );
			$current += 30 * 60;
		}

		return $slots;
	}

	public static function seed_default_hours( $location_id ) {
		global $wpdb;
		$table = self::table( 'hours' );
		$days  = array(
			0 => 'Sunday',
			1 => 'Monday',
			2 => 'Tuesday',
			3 => 'Wednesday',
			4 => 'Thursday',
			5 => 'Friday',
			6 => 'Saturday',
		);

		foreach ( $days as $num => $name ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE location_id = %d AND day_number = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$location_id,
					$num
				)
			);
			if ( $exists ) {
				continue;
			}
			$wpdb->insert(
				$table,
				array(
					'location_id' => $location_id,
					'day_number'  => $num,
					'day_name'    => $name,
					'start_time'  => '08:00:00',
					'end_time'    => '22:00:00',
				),
				array( '%d', '%d', '%s', '%s', '%s' )
			);
		}
	}

	public static function image_url( $image_id, $size = 'large' ) {
		if ( ! $image_id ) {
			return '';
		}
		$url = wp_get_attachment_image_url( (int) $image_id, $size );
		return $url ? $url : '';
	}

	public static function decode_lines( $json ) {
		if ( empty( $json ) ) {
			return array();
		}
		$lines = json_decode( $json, true );
		return is_array( $lines ) ? $lines : array();
	}

	public static function redact( $value ) {
		$secret_keys = array(
			'access_token',
			'refresh_token',
			'client_secret',
			'application_secret',
			'signature_key',
			'source_id',
			'verification_token',
			'token',
			'card',
			'pan',
			'square_client_token',
		);
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				if ( in_array( strtolower( (string) $key ), $secret_keys, true ) ) {
					$clean[ $key ] = '[redacted]';
				} else {
					$clean[ $key ] = self::redact( $item );
				}
			}
			return $clean;
		}
		return $value;
	}

	public static function log( $type, $message, $context = array(), $level = 'info', $entry_id = null ) {
		global $wpdb;
		$table = self::table( 'logs' );

		$wpdb->insert(
			$table,
			array(
				'entry_id'   => $entry_id,
				'log_type'   => $type,
				'log_level'  => $level,
				'message'    => $message,
				'context'    => wp_json_encode( self::redact( $context ) ),
				'ip_address' => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	public static function admin_url( $page, $args = array() ) {
		$args['page'] = $page;
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	public static function format_time_range( $start, $duration_hours ) {
		if ( empty( $start ) ) {
			return '—';
		}
		$start_ts = strtotime( $start );
		if ( ! $start_ts ) {
			return $start;
		}
		$end_ts = $start_ts + ( (int) $duration_hours * 3600 );
		return date( 'g:iA', $start_ts ) . '–' . date( 'g:iA', $end_ts ) . ' (' . (int) $duration_hours . 'HR)';
	}

	public static function option_encrypted( $key ) {
		return PGVXBE_Encryption::decrypt( get_option( $key, '' ) );
	}
}
