<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Settings {

	public function handle_save() {
		if ( ! isset( $_POST['pgvxbe_save_settings'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'pgvxbe_save_settings' );

		$plain = array( 'pgvxbe_book_a_call_url', 'pgvxbe_home_url', 'pgvxbe_view_packages_url', 'pgvxbe_inquire_url' );
		foreach ( $plain as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				update_option( $field, esc_url_raw( wp_unslash( $_POST[ $field ] ) ) );
			}
		}

		$pdf_id = isset( $_POST['pgvxbe_menu_pdf_id'] ) ? absint( $_POST['pgvxbe_menu_pdf_id'] ) : 0;
		if ( $pdf_id && 'application/pdf' !== get_post_mime_type( $pdf_id ) ) {
			$pdf_id = 0;
		}
		update_option( 'pgvxbe_menu_pdf_id', $pdf_id );

		add_action(
			'admin_notices',
			function () {
				PGVXBE_Admin::notice( 'Settings saved successfully.' );
			}
		);
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		include PGVXBE_PLUGIN_DIR . 'admin/partials/settings-page.php';
	}

	public static function menu_pdf_url() {
		$pdf_id = absint( get_option( 'pgvxbe_menu_pdf_id', 0 ) );
		if ( ! $pdf_id ) {
			return '';
		}
		$url = wp_get_attachment_url( $pdf_id );
		return $url ? $url : '';
	}

	public static function masked( $option ) {
		$value = PGVXBE_Utilities::option_encrypted( $option );
		if ( ! $value ) {
			return '';
		}
		$tail = substr( $value, -4 );
		return str_repeat( '•', 24 ) . $tail;
	}
}
