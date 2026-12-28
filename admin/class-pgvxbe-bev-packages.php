<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Bev_Packages {

	public function handle_save() {
		pgvxbe_handle_package_save( 'bev' );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		if ( in_array( $action, array( 'add', 'edit' ), true ) ) {
			include PGVXBE_PLUGIN_DIR . 'admin/partials/bev-packages-form.php';
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/bev-packages-list.php';
	}
}
