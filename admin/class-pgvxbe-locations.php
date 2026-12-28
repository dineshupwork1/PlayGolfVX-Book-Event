<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Locations {

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['page'], $_GET['action'], $_GET['id'] ) && 'pgvxbe-locations' === $_GET['page'] && 'delete' === $_GET['action'] ) {
			$id = absint( $_GET['id'] );
			check_admin_referer( 'pgvxbe_delete_location_' . $id );
			$this->delete( $id );
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-locations', array( 'deleted' => 1 ) ) );
			exit;
		}

		if ( ! isset( $_POST['pgvxbe_save_location'] ) ) {
			return;
		}
		check_admin_referer( 'pgvxbe_save_location' );

		$id      = isset( $_POST['pgvxbe_id'] ) ? absint( $_POST['pgvxbe_id'] ) : 0;
		$name    = isset( $_POST['pgvxbe_name'] ) ? sanitize_text_field( wp_unslash( $_POST['pgvxbe_name'] ) ) : '';
		$slug    = isset( $_POST['pgvxbe_slug'] ) ? sanitize_title( wp_unslash( $_POST['pgvxbe_slug'] ) ) : '';
		$address = isset( $_POST['pgvxbe_address'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pgvxbe_address'] ) ) : '';
		$email   = isset( $_POST['pgvxbe_email'] ) ? sanitize_email( wp_unslash( $_POST['pgvxbe_email'] ) ) : '';
		$phone   = isset( $_POST['pgvxbe_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['pgvxbe_phone'] ) ) : '';
		$desc    = isset( $_POST['pgvxbe_desc'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pgvxbe_desc'] ) ) : '';
		$status  = isset( $_POST['pgvxbe_status'] ) && 'inactive' === $_POST['pgvxbe_status'] ? 'inactive' : 'active';

		if ( ! $name ) {
			add_action(
				'admin_notices',
				function () {
					PGVXBE_Admin::notice( 'Location name is required.', 'error' );
				}
			);
			return;
		}

		if ( ! $slug ) {
			$slug = PGVXBE_Utilities::generate_slug( $name );
		}
		$slug = PGVXBE_Utilities::ensure_unique_slug( $slug, $id );

		global $wpdb;
		$table = PGVXBE_Utilities::table( 'locations' );
		$data  = compact( 'name', 'slug', 'address', 'email', 'phone', 'status' );
		$data['description'] = $desc;
		$data['updated_at']  = current_time( 'mysql' );

		if ( $id ) {
			$wpdb->update( $table, $data, array( 'id' => $id ) );
			PGVXBE_Utilities::log( 'admin_action', 'Location updated.', array( 'id' => $id ) );
		} else {
			$data['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $table, $data );
			$id = (int) $wpdb->insert_id;
			PGVXBE_Utilities::seed_default_hours( $id );
			PGVXBE_Utilities::log( 'admin_action', 'Location created.', array( 'id' => $id ) );
		}

		wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-locations', array( 'saved' => 1 ) ) );
		exit;
	}

	private function delete( $id ) {
		global $wpdb;
		$et_table = PGVXBE_Utilities::table( 'event_types' );
		$ids      = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$et_table} WHERE location_id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $et_id ) {
			$wpdb->delete( PGVXBE_Utilities::table( 'food_packages' ), array( 'event_type_id' => $et_id ), array( '%d' ) );
			$wpdb->delete( PGVXBE_Utilities::table( 'beverage_packages' ), array( 'event_type_id' => $et_id ), array( '%d' ) );
		}
		$wpdb->delete( $et_table, array( 'location_id' => $id ), array( '%d' ) );
		$wpdb->delete( PGVXBE_Utilities::table( 'hours' ), array( 'location_id' => $id ), array( '%d' ) );
		$wpdb->delete( PGVXBE_Utilities::table( 'timing' ), array( 'location_id' => $id ), array( '%d' ) );
		$wpdb->delete( PGVXBE_Utilities::table( 'locations' ), array( 'id' => $id ), array( '%d' ) );
		PGVXBE_Utilities::log( 'admin_action', 'Location deleted.', array( 'id' => $id ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			include PGVXBE_PLUGIN_DIR . 'admin/partials/locations-form.php';
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/locations-list.php';
	}
}
