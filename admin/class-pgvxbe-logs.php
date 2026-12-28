<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Logs {

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/logs-page.php';
	}
}
