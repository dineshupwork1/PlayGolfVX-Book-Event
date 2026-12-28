<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Ajax {

	public function register_hooks() {
		$public = array(
			'pgvxbe_get_location_data',
			'pgvxbe_get_time_slots',
			'pgvxbe_get_food_packages',
			'pgvxbe_get_bev_packages',
			'pgvxbe_calculate_price',
			'pgvxbe_submit_booking',
			'pgvxbe_prepare_square_payment',
			'pgvxbe_charge_square_payment',
		);

		foreach ( $public as $action ) {
			$method = str_replace( 'pgvxbe_', '', $action );
			add_action( 'wp_ajax_' . $action, array( $this, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, $method ) );
		}

		$admin = array(
			'pgvxbe_get_hours'           => 'get_hours',
			'pgvxbe_save_hours'          => 'save_hours',
			'pgvxbe_get_timing'          => 'get_timing',
			'pgvxbe_save_timing_row'     => 'save_timing_row',
			'pgvxbe_delete_timing_row'   => 'delete_timing_row',
		);

		foreach ( $admin as $action => $method ) {
			add_action( 'wp_ajax_' . $action, array( $this, $method ) );
		}
	}

	private function verify_public() {
		if ( ! check_ajax_referer( 'pgvxbe_public_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Security check failed.' ), 403 );
		}
	}

	private function verify_admin() {
		if ( ! check_ajax_referer( 'pgvxbe_admin_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Security check failed.' ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Unauthorized.' ), 403 );
		}
	}

	private function format_package( $pkg, $pricing_tier, $duration_hours, $duration_only = false ) {
		$ppp = PGVXBE_Utilities::get_package_price( $pkg, $pricing_tier, $duration_hours, $duration_only );
		return array(
			'id'                => (int) $pkg->id,
			'title'             => $pkg->title,
			'image_url'         => PGVXBE_Utilities::image_url( $pkg->image_id ),
			'price'             => $pkg->price,
			'price_per'         => $pkg->price_per ? $pkg->price_per : '/person',
			'description_lines' => PGVXBE_Utilities::decode_lines( $pkg->description_lines ),
			'price_per_person'  => $ppp,
			'has_price'         => null !== $ppp,
		);
	}

	public function get_location_data() {
		$this->verify_public();

		$slug = isset( $_POST['slug'] ) ? sanitize_title( wp_unslash( $_POST['slug'] ) ) : '';
		if ( ! $slug ) {
			wp_send_json_error( array( 'message' => 'Location not found.' ), 400 );
		}

		global $wpdb;
		$loc_table = PGVXBE_Utilities::table( 'locations' );
		$et_table  = PGVXBE_Utilities::table( 'event_types' );

		$location = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$loc_table} WHERE slug = %s AND status = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$slug,
				'active'
			)
		);

		if ( ! $location ) {
			wp_send_json_error( array( 'message' => 'Location not found.' ), 404 );
		}

		$event_types_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$et_table} WHERE location_id = %d AND status = %s ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location->id,
				'active'
			)
		);

		$event_types = array();
		foreach ( $event_types_rows as $et ) {
			$event_types[] = array(
				'id'            => (int) $et->id,
				'title'         => $et->title,
				'description'   => $et->description,
				'price_title'   => $et->price_title,
				'price'         => $et->price,
				'image_url'     => PGVXBE_Utilities::image_url( $et->image_id ),
				'show_beverage' => (int) $et->show_beverage,
			);
		}

		PGVXBE_Utilities::log( 'form_step', 'Location resolved from slug.', array( 'slug' => $slug, 'location_id' => $location->id ) );

		wp_send_json_success(
			array(
				'location_id'        => (int) $location->id,
				'location_name'      => $location->name,
				'location_address'   => $location->address,
				'event_types'        => $event_types,
				'view_packages_url'  => PGVXBE_Settings::menu_pdf_url() ? PGVXBE_Settings::menu_pdf_url() : get_option( 'pgvxbe_view_packages_url', '#' ),
				'inquire_url'        => get_option( 'pgvxbe_inquire_url', '#' ),
				'payments_available' => PGVXBE_Square::location_can_charge( $location ),
				'square_location_id' => $location->square_location_id ? $location->square_location_id : '',
			)
		);
	}

	public function get_time_slots() {
		$this->verify_public();

		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$date        = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';

		if ( ! $location_id || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			wp_send_json_error( array( 'message' => 'Invalid location or date.' ), 400 );
		}

		if ( strtotime( $date ) < strtotime( date( 'Y-m-d' ) ) ) {
			wp_send_json_error( array( 'message' => 'Please select a future date.' ), 400 );
		}

		$slots = PGVXBE_Utilities::get_time_slots( $location_id, $date );
		if ( empty( $slots ) ) {
			wp_send_json_error( array( 'message' => 'No availability found for the selected date.' ), 404 );
		}

		wp_send_json_success( array( 'slots' => $slots ) );
	}

	public function get_food_packages() {
		$this->verify_public();
		$this->send_packages( 'food_packages' );
	}

	public function get_bev_packages() {
		$this->verify_public();
		$this->send_packages( 'beverage_packages' );
	}

	private function send_packages( $table_name ) {
		global $wpdb;

		$event_type_id  = isset( $_POST['event_type_id'] ) ? absint( $_POST['event_type_id'] ) : 0;
		$date           = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$time           = isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : '';
		$duration_hours = isset( $_POST['duration_hours'] ) ? absint( $_POST['duration_hours'] ) : 2;

		$event_type = PGVXBE_Utilities::get_event_type( $event_type_id );
		if ( ! $event_type ) {
			wp_send_json_error( array( 'message' => 'Event type not found.' ), 404 );
		}

		$pricing_tier = PGVXBE_Utilities::get_pricing_tier( $event_type->location_id, $date, $time );
		$table        = PGVXBE_Utilities::table( $table_name );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE event_type_id = %d AND status = %s ORDER BY sort_order ASC, id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event_type_id,
				'active'
			)
		);

		$duration_only = ( 'beverage_packages' === $table_name );
		$packages      = array();
		foreach ( $rows as $row ) {
			$packages[] = $this->format_package( $row, $pricing_tier, $duration_hours, $duration_only );
		}

		wp_send_json_success(
			array(
				'packages'     => $packages,
				'pricing_tier' => $pricing_tier,
			)
		);
	}

	public function calculate_price() {
		$this->verify_public();

		$location_id        = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$food_package_id    = isset( $_POST['food_package_id'] ) ? absint( $_POST['food_package_id'] ) : 0;
		$beverage_package_id = isset( $_POST['beverage_package_id'] ) ? absint( $_POST['beverage_package_id'] ) : 0;
		$date               = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$time               = isset( $_POST['time'] ) ? sanitize_text_field( wp_unslash( $_POST['time'] ) ) : '';
		$duration_hours     = isset( $_POST['duration_hours'] ) ? absint( $_POST['duration_hours'] ) : 2;
		$num_guests         = isset( $_POST['num_guests'] ) ? absint( $_POST['num_guests'] ) : 0;
		$bev_option         = isset( $_POST['bev_option'] ) ? sanitize_key( wp_unslash( $_POST['bev_option'] ) ) : 'continue';

		if ( ! in_array( $bev_option, array( 'continue', 'pay_by_host', 'cash_bar' ), true ) ) {
			$bev_option = 'continue';
		}

		$food = $food_package_id ? PGVXBE_Utilities::get_food_package( $food_package_id ) : null;
		$bev  = $beverage_package_id ? PGVXBE_Utilities::get_bev_package( $beverage_package_id ) : null;
		if ( in_array( $bev_option, array( 'pay_by_host', 'cash_bar' ), true ) ) {
			$bev = null;
		}
		$tier = PGVXBE_Utilities::get_pricing_tier( $location_id, $date, $time );
		$calc = PGVXBE_Utilities::calculate_price( $food, $bev, $tier, $duration_hours, $num_guests, $bev_option );

		$per_person = $num_guests > 0 ? round( $calc['grand_total'] / $num_guests, 2 ) : 0;

		wp_send_json_success(
			array_merge(
				$calc,
				array(
					'price_per_person_display' => number_format( $per_person, 2 ),
					'grand_total_display'      => PGVXBE_Utilities::format_price( $calc['grand_total'] ),
					'deposit_display'          => PGVXBE_Utilities::format_price( $calc['deposit_amount'] ),
				)
			)
		);
	}

	/**
	 * Save a pending booking and return the deposit the browser must verify.
	 *
	 * @return void
	 */
	public function prepare_square_payment() {
		$this->verify_public();
		PGVXBE_Square_Checkout::respond( PGVXBE_Square_Checkout::prepare() );
	}

	/**
	 * Charge a pending booking with a Square payment token.
	 *
	 * @return void
	 */
	public function charge_square_payment() {
		$this->verify_public();
		PGVXBE_Square_Checkout::respond( PGVXBE_Square_Checkout::charge() );
	}

	private function submit_large_party_inquiry( $data ) {
		$location_id = absint( $data['location_id'] );
		$first_name  = $data['first_name'];
		$last_name   = $data['last_name'];
		$email       = $data['email'];
		$phone       = $data['phone'];
		$notes       = $data['additional_notes'];

		if ( ! $first_name || ! $last_name || ! is_email( $email ) || ! $phone ) {
			wp_send_json_error( array( 'message' => 'Please complete your contact information.' ), 400 );
		}

		$location = PGVXBE_Utilities::get_location( $location_id );
		if ( ! $location || 'active' !== $location->status ) {
			wp_send_json_error( array( 'message' => 'Invalid location.' ), 400 );
		}

		$snapshot = wp_json_encode(
			array(
				'entry_type'  => 'large_party_inquiry',
				'location_id' => $location_id,
				'contact'     => array(
					'first_name'       => $first_name,
					'last_name'        => $last_name,
					'email'            => $email,
					'phone'            => $phone,
					'additional_notes' => $notes,
				),
			)
		);

		global $wpdb;
		$inserted = $wpdb->insert(
			PGVXBE_Utilities::table( 'entries' ),
			array(
				'reference_number'       => PGVXBE_Utilities::generate_reference_number(),
				'location_id'            => $location_id,
				'entry_type'             => 'large_party_inquiry',
				'beverage_option'        => 'cash_bar',
				'first_name'             => $first_name,
				'last_name'              => $last_name,
				'email'                  => $email,
				'phone'                  => $phone,
				'additional_notes'       => $notes,
				'food_package_price'     => 0,
				'beverage_package_price' => 0,
				'total_price'            => 0,
				'deposit_amount'         => 0,
				'payment_status'         => 'no_payment_required',
				'emails_sent'            => 1,
				'submission_snapshot'    => $snapshot,
			)
		);

		if ( ! $inserted ) {
			PGVXBE_Utilities::log( 'error', 'Failed to save large party inquiry.', array( 'db' => $wpdb->last_error ), 'error' );
			wp_send_json_error( array( 'message' => 'Inquiry could not be saved. Please contact us.' ), 500 );
		}

		$entry_id = (int) $wpdb->insert_id;
		$entry    = PGVXBE_Utilities::get_entry( $entry_id );

		PGVXBE_Emails::send_user_confirmation( $entry_id );
		PGVXBE_Emails::send_admin_notification( $entry_id );
		PGVXBE_Utilities::log( 'form_step', 'Large party inquiry submitted.', array( 'entry_id' => $entry_id ), 'info', $entry_id );

		wp_send_json_success(
			array(
				'reference_number' => $entry->reference_number,
				'entry_id'         => $entry_id,
				'payment_status'   => 'no_payment_required',
				'deposit_amount'   => 0,
				'book_a_call_url'  => get_option( 'pgvxbe_book_a_call_url', '#' ),
				'home_url'         => get_option( 'pgvxbe_home_url', home_url( '/' ) ),
			)
		);
	}

	public function submit_booking() {
		$this->verify_public();
		$limited = PGVXBE_Square_Checkout::rate_limit();
		if ( is_wp_error( $limited ) ) {
			PGVXBE_Square_Checkout::respond( $limited );
		}

		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$first_name  = isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '';
		$last_name  = isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '';
		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$phone      = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
		$notes      = isset( $_POST['additional_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['additional_notes'] ) ) : '';
		$entry_type = isset( $_POST['entry_type'] ) ? sanitize_key( wp_unslash( $_POST['entry_type'] ) ) : 'booking';
		if ( 'large_party_inquiry' !== $entry_type ) {
			$entry_type = 'booking';
		}

		if ( 'large_party_inquiry' === $entry_type ) {
			$this->submit_large_party_inquiry(
				array(
					'location_id'      => $location_id,
					'first_name'       => $first_name,
					'last_name'        => $last_name,
					'email'            => $email,
					'phone'            => $phone,
					'additional_notes' => $notes,
				)
			);
			return;
		}

		$parsed = PGVXBE_Square_Checkout::parse_booking();
		if ( is_wp_error( $parsed ) ) {
			PGVXBE_Square_Checkout::respond( $parsed );
		}
		if ( (float) $parsed['prices']['deposit_amount'] > 0 ) {
			wp_send_json_error( array( 'message' => 'Payment is required to complete this booking.' ), 400 );
		}

		$entry = PGVXBE_Square_Checkout::insert_entry( $parsed, 'no_payment_required' );
		if ( is_wp_error( $entry ) ) {
			PGVXBE_Square_Checkout::respond( $entry );
		}

		PGVXBE_Emails::send_user_confirmation( $entry->id );
		PGVXBE_Emails::send_admin_notification( $entry->id );
		global $wpdb;
		$wpdb->update(
			PGVXBE_Utilities::table( 'entries' ),
			array( 'emails_sent' => 1 ),
			array( 'id' => (int) $entry->id ),
			array( '%d' ),
			array( '%d' )
		);
		PGVXBE_Utilities::log( 'form_step', 'Booking submission created.', array( 'entry_id' => (int) $entry->id ), 'info', $entry->id );
		wp_send_json_success( PGVXBE_Square_Checkout::success_payload( $entry ) );
	}

	public function get_hours() {
		$this->verify_admin();
		global $wpdb;
		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		PGVXBE_Utilities::seed_default_hours( $location_id );
		$table = PGVXBE_Utilities::table( 'hours' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT day_number, day_name, start_time, end_time FROM {$table} WHERE location_id = %d ORDER BY day_number ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location_id
			)
		);
		wp_send_json_success( array( 'hours' => $rows ) );
	}

	public function save_hours() {
		$this->verify_admin();
		global $wpdb;

		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$hours       = isset( $_POST['hours'] ) ? wp_unslash( $_POST['hours'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( ! $location_id || ! is_array( $hours ) ) {
			wp_send_json_error( array( 'message' => 'Invalid hours data.' ), 400 );
		}

		$table = PGVXBE_Utilities::table( 'hours' );
		foreach ( $hours as $row ) {
			$day        = isset( $row['day_number'] ) ? absint( $row['day_number'] ) : -1;
			$start_time = isset( $row['start_time'] ) ? PGVXBE_Utilities::sanitize_time( $row['start_time'] ) : '08:00:00';
			$end_time   = isset( $row['end_time'] ) ? PGVXBE_Utilities::sanitize_time( $row['end_time'] ) : '22:00:00';

			if ( $day < 0 || $day > 6 || $start_time >= $end_time ) {
				continue;
			}

			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE location_id = %d AND day_number = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$location_id,
					$day
				)
			);

			$data = array(
				'start_time' => $start_time,
				'end_time'   => $end_time,
			);

			if ( $exists ) {
				$wpdb->update( $table, $data, array( 'id' => $exists ), array( '%s', '%s' ), array( '%d' ) );
			} else {
				$names = array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' );
				$data['location_id'] = $location_id;
				$data['day_number']  = $day;
				$data['day_name']    = $names[ $day ];
				$wpdb->insert( $table, $data );
			}
		}

		PGVXBE_Utilities::log( 'admin_action', 'Hours saved.', array( 'location_id' => $location_id ) );
		wp_send_json_success( array( 'message' => 'Hours saved.' ) );
	}

	public function get_timing() {
		$this->verify_admin();
		global $wpdb;
		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$table       = PGVXBE_Utilities::table( 'timing' );
		$rows        = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE location_id = %d ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$location_id
			)
		);

		$off_peak = array();
		$peak     = array();
		foreach ( $rows as $row ) {
			$item = array(
				'id'         => (int) $row->id,
				'days'       => $row->days,
				'start_time' => $row->start_time,
				'end_time'   => $row->end_time,
			);
			if ( 'peak' === $row->timing_type ) {
				$peak[] = $item;
			} else {
				$off_peak[] = $item;
			}
		}

		wp_send_json_success( array( 'off_peak' => $off_peak, 'peak' => $peak ) );
	}

	public function save_timing_row() {
		$this->verify_admin();
		global $wpdb;

		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$timing_type = isset( $_POST['timing_type'] ) ? sanitize_key( wp_unslash( $_POST['timing_type'] ) ) : '';
		$days        = isset( $_POST['days'] ) ? sanitize_text_field( wp_unslash( $_POST['days'] ) ) : '';
		$row_id      = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;
		$allowed     = array( 'All Days', 'Mon-Fri', 'Sat-Sun', 'Mon-Thurs', 'Friday' );

		if ( ! in_array( $timing_type, array( 'peak', 'off_peak' ), true ) || ! in_array( $days, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => 'Invalid timing data.' ), 400 );
		}

		$start = null;
		$end   = null;
		if ( 'off_peak' === $timing_type ) {
			$end = isset( $_POST['end_time'] ) ? PGVXBE_Utilities::sanitize_time( wp_unslash( $_POST['end_time'] ) ) : null;
		} else {
			$start = isset( $_POST['start_time'] ) ? PGVXBE_Utilities::sanitize_time( wp_unslash( $_POST['start_time'] ) ) : null;
		}

		$table = PGVXBE_Utilities::table( 'timing' );
		$data  = array(
			'location_id' => $location_id,
			'timing_type' => $timing_type,
			'days'        => $days,
			'start_time'  => $start,
			'end_time'    => $end,
		);

		if ( $row_id ) {
			$wpdb->update( $table, $data, array( 'id' => $row_id, 'location_id' => $location_id ) );
		} else {
			$wpdb->insert( $table, $data );
			$row_id = (int) $wpdb->insert_id;
		}

		wp_send_json_success( array( 'row_id' => $row_id ) );
	}

	public function delete_timing_row() {
		$this->verify_admin();
		global $wpdb;
		$row_id      = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;
		$location_id = isset( $_POST['location_id'] ) ? absint( $_POST['location_id'] ) : 0;
		$wpdb->delete( PGVXBE_Utilities::table( 'timing' ), array( 'id' => $row_id, 'location_id' => $location_id ), array( '%d', '%d' ) );
		wp_send_json_success( array( 'message' => 'Deleted.' ) );
	}

}
