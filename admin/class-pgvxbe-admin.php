<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PGVXBE_Admin {

	public function register_menus() {
		add_menu_page(
			'PlayGolfVX Book Event',
			'PlayGolfVX Book Event',
			'manage_options',
			'pgvxbe-locations',
			array( $this, 'render_locations' ),
			'dashicons-tickets-alt',
			26
		);

		add_submenu_page( 'pgvxbe-locations', 'Locations', 'Locations', 'manage_options', 'pgvxbe-locations', array( $this, 'render_locations' ) );
		add_submenu_page( 'pgvxbe-locations', 'Entries', 'Entries', 'manage_options', 'pgvxbe-entries', array( $this, 'render_entries' ) );
		add_submenu_page( 'pgvxbe-locations', 'Settings', 'Settings', 'manage_options', 'pgvxbe-settings', array( $this, 'render_settings' ) );
		add_submenu_page( 'pgvxbe-locations', 'Square', 'Square', 'manage_options', 'pgvxbe-square', array( $this, 'render_square' ) );
		add_submenu_page( 'pgvxbe-locations', 'Logs', 'Logs', 'manage_options', 'pgvxbe-logs', array( $this, 'render_logs' ) );

		add_submenu_page( null, 'Event Types', 'Event Types', 'manage_options', 'pgvxbe-event-types', array( $this, 'render_event_types' ) );
		add_submenu_page( null, 'Food Packages', 'Food Packages', 'manage_options', 'pgvxbe-food-packages', array( $this, 'render_food_packages' ) );
		add_submenu_page( null, 'Beverage Packages', 'Beverage Packages', 'manage_options', 'pgvxbe-bev-packages', array( $this, 'render_bev_packages' ) );
	}

	public function enqueue_assets( $hook ) {
		$pages = array(
			'toplevel_page_pgvxbe-locations',
			'playgolfvx-book-event_page_pgvxbe-entries',
			'playgolfvx-book-event_page_pgvxbe-settings',
			'playgolfvx-book-event_page_pgvxbe-square',
			'playgolfvx-book-event_page_pgvxbe-logs',
			'admin_page_pgvxbe-event-types',
			'admin_page_pgvxbe-food-packages',
			'admin_page_pgvxbe-bev-packages',
		);

		$is_plugin = false !== strpos( $hook, 'pgvxbe' );
		if ( ! $is_plugin && ! in_array( $hook, $pages, true ) ) {
			return;
		}

		wp_enqueue_media();

		$css_ver = (string) filemtime( PGVXBE_PLUGIN_DIR . 'assets/css/pgvxbe-admin.css' );
		$js_ver  = (string) filemtime( PGVXBE_PLUGIN_DIR . 'assets/js/pgvxbe-admin.js' );

		wp_enqueue_style( 'pgvxbe-admin', PGVXBE_PLUGIN_URL . 'assets/css/pgvxbe-admin.css', array(), $css_ver ? $css_ver : PGVXBE_VERSION );
		wp_enqueue_script( 'pgvxbe-admin', PGVXBE_PLUGIN_URL . 'assets/js/pgvxbe-admin.js', array( 'jquery' ), $js_ver ? $js_ver : PGVXBE_VERSION, true );
		wp_localize_script(
			'pgvxbe-admin',
			'pgvxbeAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( 'pgvxbe_admin_nonce' ),
				'pluginUrl' => PGVXBE_PLUGIN_URL,
			)
		);
	}

	public function render_locations() {
		( new PGVXBE_Locations() )->render();
	}

	public function render_entries() {
		( new PGVXBE_Entries() )->render();
	}

	public function render_settings() {
		( new PGVXBE_Settings() )->render();
	}

	public function render_logs() {
		( new PGVXBE_Logs() )->render();
	}

	public function render_event_types() {
		( new PGVXBE_Event_Types() )->render();
	}

	public function render_food_packages() {
		( new PGVXBE_Food_Packages() )->render();
	}

	public function render_bev_packages() {
		( new PGVXBE_Bev_Packages() )->render();
	}

	public function render_square() {
		( new PGVXBE_Square_Admin() )->render();
	}

	public static function notice( $message, $type = 'success' ) {
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}
}
