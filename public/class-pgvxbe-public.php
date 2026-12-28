<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Public {

	public function enqueue_assets() {
		global $post;
		$has_shortcode = $post && has_shortcode( $post->post_content, 'pgvxbe_booking_form' );
		$is_lounge     = isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( wp_unslash( $_SERVER['REQUEST_URI'] ), '/lounge/' );
		if ( ! $has_shortcode && ! $is_lounge && ! apply_filters( 'pgvxbe_force_enqueue', false ) ) {
			return;
		}

		$css_ver = (string) filemtime( PGVXBE_PLUGIN_DIR . 'assets/css/pgvxbe-public.css' );
		$js_ver  = (string) filemtime( PGVXBE_PLUGIN_DIR . 'assets/js/pgvxbe-public.js' );

		wp_enqueue_style( 'pgvxbe-public', PGVXBE_PLUGIN_URL . 'assets/css/pgvxbe-public.css', array(), $css_ver ? $css_ver : PGVXBE_VERSION );
		$script_deps = array( 'jquery' );
		if ( PGVXBE_Square::application_id() ) {
			wp_enqueue_script( 'square-web-payments', PGVXBE_Square::sdk_url(), array(), null, true );
			$script_deps[] = 'square-web-payments';
		}
		wp_enqueue_script( 'pgvxbe-public', PGVXBE_PLUGIN_URL . 'assets/js/pgvxbe-public.js', $script_deps, $js_ver ? $js_ver : PGVXBE_VERSION, true );
		$wallets = PGVXBE_Square::wallets();
		wp_localize_script(
			'pgvxbe-public',
			'pgvxbePublic',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'pgvxbe_public_nonce' ),
				'pluginUrl' => PGVXBE_PLUGIN_URL,
				'currentUrl'=> get_permalink(),
				'square'    => array(
					'applicationId' => PGVXBE_Square::application_id(),
					'environment'   => PGVXBE_Square::environment(),
					'currency'      => PGVXBE_Square::currency(),
					'applePay'      => $wallets['apple_pay'],
					'googlePay'     => $wallets['google_pay'],
					'cashApp'       => $wallets['cash_app'],
				),
			)
		);
	}
}
