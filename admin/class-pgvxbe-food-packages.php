<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Food_Packages {

	public function handle_save() {
		pgvxbe_handle_package_save( 'food' );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			include PGVXBE_PLUGIN_DIR . 'admin/partials/food-packages-form.php';
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/food-packages-list.php';
	}
}

function pgvxbe_empty_to_null( $value ) {
	$value = is_string( $value ) ? trim( $value ) : $value;
	if ( '' === $value || null === $value ) {
		return null;
	}
	return floatval( $value );
}

function pgvxbe_handle_package_save( $kind ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$page  = 'food' === $kind ? 'pgvxbe-food-packages' : 'pgvxbe-bev-packages';
	$table = 'food' === $kind ? 'food_packages' : 'beverage_packages';
	$nonce = 'food' === $kind ? 'pgvxbe_save_food_package' : 'pgvxbe_save_bev_package';
	$pfx   = 'food' === $kind ? 'pgvxbe_fp_' : 'pgvxbe_bp_';
	$save  = 'food' === $kind ? 'pgvxbe_save_food_package' : 'pgvxbe_save_bev_package';
	$del   = 'food' === $kind ? 'pgvxbe_delete_food_package_' : 'pgvxbe_delete_bev_package_';

	if ( isset( $_GET['page'], $_GET['action'], $_GET['id'] ) && $page === $_GET['page'] && 'delete' === $_GET['action'] ) {
		$id            = absint( $_GET['id'] );
		$event_type_id = isset( $_GET['event_type_id'] ) ? absint( $_GET['event_type_id'] ) : 0;
		check_admin_referer( $del . $id );
		global $wpdb;
		$wpdb->delete( PGVXBE_Utilities::table( $table ), array( 'id' => $id ), array( '%d' ) );
		wp_safe_redirect( PGVXBE_Utilities::admin_url( $page, array( 'event_type_id' => $event_type_id, 'deleted' => 1 ) ) );
		exit;
	}

	if ( ! isset( $_POST[ $save ] ) ) {
		return;
	}
	check_admin_referer( $nonce );

	$id            = isset( $_POST[ $pfx . 'id' ] ) ? absint( $_POST[ $pfx . 'id' ] ) : 0;
	$event_type_id = isset( $_POST[ $pfx . 'event_type_id' ] ) ? absint( $_POST[ $pfx . 'event_type_id' ] ) : 0;
	$lines         = isset( $_POST[ $pfx . 'desc_lines' ] ) ? (array) wp_unslash( $_POST[ $pfx . 'desc_lines' ] ) : array();
	$lines         = array_values( array_filter( array_map( 'sanitize_text_field', $lines ) ) );

	$data = array(
		'event_type_id'      => $event_type_id,
		'title'              => isset( $_POST[ $pfx . 'title' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $pfx . 'title' ] ) ) : '',
		'image_id'           => isset( $_POST[ $pfx . 'image_id' ] ) ? absint( $_POST[ $pfx . 'image_id' ] ) : 0,
		'price'              => pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'price' ] ) ? wp_unslash( $_POST[ $pfx . 'price' ] ) : '' ),
		'price_per'          => isset( $_POST[ $pfx . 'price_per' ] ) ? sanitize_text_field( wp_unslash( $_POST[ $pfx . 'price_per' ] ) ) : '',
		'description_lines'  => wp_json_encode( $lines ),
		'off_peak_price_2hr' => pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'off_peak_price_2hr' ] ) ? wp_unslash( $_POST[ $pfx . 'off_peak_price_2hr' ] ) : '' ),
		'off_peak_price_3hr' => pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'off_peak_price_3hr' ] ) ? wp_unslash( $_POST[ $pfx . 'off_peak_price_3hr' ] ) : '' ),
		'peak_price_2hr'     => pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'peak_price_2hr' ] ) ? wp_unslash( $_POST[ $pfx . 'peak_price_2hr' ] ) : '' ),
		'peak_price_3hr'     => pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'peak_price_3hr' ] ) ? wp_unslash( $_POST[ $pfx . 'peak_price_3hr' ] ) : '' ),
	);

	if ( 'food' !== $kind ) {
		$price_2hr = pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'price_2hr' ] ) ? wp_unslash( $_POST[ $pfx . 'price_2hr' ] ) : '' );
		$price_3hr = pgvxbe_empty_to_null( isset( $_POST[ $pfx . 'price_3hr' ] ) ? wp_unslash( $_POST[ $pfx . 'price_3hr' ] ) : '' );
		$data['off_peak_price_2hr'] = $price_2hr;
		$data['peak_price_2hr']     = $price_2hr;
		$data['off_peak_price_3hr'] = $price_3hr;
		$data['peak_price_3hr']     = $price_3hr;
	}

	$data['sort_order'] = isset( $_POST[ $pfx . 'sort_order' ] ) ? absint( $_POST[ $pfx . 'sort_order' ] ) : 0;
	$data['status']     = isset( $_POST[ $pfx . 'status' ] ) && 'inactive' === $_POST[ $pfx . 'status' ] ? 'inactive' : 'active';
	$data['updated_at'] = current_time( 'mysql' );

	if ( ! $data['title'] || ! $event_type_id ) {
		return;
	}

	global $wpdb;
	$tbl = PGVXBE_Utilities::table( $table );
	if ( $id ) {
		$wpdb->update( $tbl, $data, array( 'id' => $id ) );
	} else {
		$data['created_at'] = current_time( 'mysql' );
		$wpdb->insert( $tbl, $data );
	}

	wp_safe_redirect( PGVXBE_Utilities::admin_url( $page, array( 'event_type_id' => $event_type_id, 'saved' => 1 ) ) );
	exit;
}
