<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Entries {

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : 'list';
		if ( 'view' === $action ) {
			include PGVXBE_PLUGIN_DIR . 'admin/partials/entry-detail.php';
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/entries-list.php';
	}
}
