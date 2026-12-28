<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Event_Types {

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_GET['page'], $_GET['action'], $_GET['id'] ) && 'pgvxbe-event-types' === $_GET['page'] && 'delete' === $_GET['action'] ) {
			$id          = absint( $_GET['id'] );
			$location_id = isset( $_GET['location_id'] ) ? absint( $_GET['location_id'] ) : 0;
			check_admin_referer( 'pgvxbe_delete_event_type_' . $id );
			global $wpdb;
			$wpdb->delete( PGVXBE_Utilities::table( 'food_packages' ), array( 'event_type_id' => $id ), array( '%d' ) );
			$wpdb->delete( PGVXBE_Utilities::table( 'beverage_packages' ), array( 'event_type_id' => $id ), array( '%d' ) );
			$wpdb->delete( PGVXBE_Utilities::table( 'event_types' ), array( 'id' => $id ), array( '%d' ) );
			PGVXBE_Utilities::log( 'admin_action', 'Event type deleted.', array( 'id' => $id ) );
			wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'location_id' => $location_id, 'deleted' => 1 ) ) );
			exit;
		}

		if ( ! isset( $_POST['pgvxbe_save_event_type'] ) ) {
			return;
		}
		check_admin_referer( 'pgvxbe_save_event_type' );

		$id          = isset( $_POST['pgvxbe_et_id'] ) ? absint( $_POST['pgvxbe_et_id'] ) : 0;
		$location_id = isset( $_POST['pgvxbe_et_location_id'] ) ? absint( $_POST['pgvxbe_et_location_id'] ) : 0;
		$data        = array(
			'location_id'   => $location_id,
			'title'         => isset( $_POST['pgvxbe_et_title'] ) ? sanitize_text_field( wp_unslash( $_POST['pgvxbe_et_title'] ) ) : '',
			'description'   => isset( $_POST['pgvxbe_et_description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['pgvxbe_et_description'] ) ) : '',
			'price_title'   => isset( $_POST['pgvxbe_et_price_title'] ) ? sanitize_text_field( wp_unslash( $_POST['pgvxbe_et_price_title'] ) ) : '',
			'price'         => isset( $_POST['pgvxbe_et_price'] ) ? sanitize_text_field( wp_unslash( $_POST['pgvxbe_et_price'] ) ) : '',
			'image_id'      => isset( $_POST['pgvxbe_et_image_id'] ) ? absint( $_POST['pgvxbe_et_image_id'] ) : 0,
			'show_beverage' => isset( $_POST['pgvxbe_et_show_bev'] ) ? 1 : 0,
			'sort_order'    => isset( $_POST['pgvxbe_et_sort_order'] ) ? absint( $_POST['pgvxbe_et_sort_order'] ) : 0,
			'status'        => isset( $_POST['pgvxbe_et_status'] ) && 'inactive' === $_POST['pgvxbe_et_status'] ? 'inactive' : 'active',
			'updated_at'    => current_time( 'mysql' ),
		);

		if ( ! $data['title'] || ! $location_id ) {
			return;
		}

		global $wpdb;
		$table = PGVXBE_Utilities::table( 'event_types' );
		if ( $id ) {
			$wpdb->update( $table, $data, array( 'id' => $id ) );
		} else {
			$data['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $table, $data );
		}

		wp_safe_redirect( PGVXBE_Utilities::admin_url( 'pgvxbe-event-types', array( 'location_id' => $location_id, 'saved' => 1 ) ) );
		exit;
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			include PGVXBE_PLUGIN_DIR . 'admin/partials/event-types-form.php';
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/event-types-list.php';
	}
}
