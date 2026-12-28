<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Shortcode {

	public function register() {
		add_shortcode( 'pgvxbe_booking_form', array( $this, 'render_booking_form' ) );
	}

	public function render_booking_form( $atts ) {
		ob_start();
		include PGVXBE_PLUGIN_DIR . 'public/partials/booking-form.php';
		return ob_get_clean();
	}
}
