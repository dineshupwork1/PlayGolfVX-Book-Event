<?php
/**
 * Plugin Name:       PlayGolfVX Book Event
 * Plugin URI:        https://playgolfvx.com
 * Description:       Multi-step event booking form with location-based packages, Square payments, and admin management.
 * Version:           1.1.0
 * Author:            PlayGolfVX
 * Author URI:        https://playgolfvx.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       playgolfvx-book-event
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PGVXBE_VERSION', '1.1.0' );
define( 'PGVXBE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PGVXBE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PGVXBE_PLUGIN_FILE', __FILE__ );
define( 'PGVXBE_DB_VERSION', '1.2.0' );
define( 'PGVXBE_TABLE_PREFIX', 'pgvxbe_' );

require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-loader.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-activator.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-deactivator.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-encryption.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-utilities.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-square.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-square-oauth.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-square-checkout.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-square-webhook.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-square-cron.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-emails.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-ajax.php';
require_once PGVXBE_PLUGIN_DIR . 'includes/class-pgvxbe-shortcode.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-admin.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-settings.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-locations.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-event-types.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-food-packages.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-bev-packages.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-hours.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-timing.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-square-admin.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-entries.php';
require_once PGVXBE_PLUGIN_DIR . 'admin/class-pgvxbe-logs.php';
require_once PGVXBE_PLUGIN_DIR . 'public/class-pgvxbe-public.php';

register_activation_hook( __FILE__, array( 'PGVXBE_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PGVXBE_Deactivator', 'deactivate' ) );

class PGVXBE_Plugin {

	protected $loader;

	public function __construct() {
		$this->loader = new PGVXBE_Loader();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	private function define_admin_hooks() {
		$admin    = new PGVXBE_Admin();
		$settings = new PGVXBE_Settings();
		$ajax     = new PGVXBE_Ajax();

		$this->loader->add_action( 'admin_menu', $admin, 'register_menus' );
		$this->loader->add_action( 'admin_enqueue_scripts', $admin, 'enqueue_assets' );
		$square = new PGVXBE_Square_Admin();

		$this->loader->add_action( 'admin_init', $settings, 'handle_save' );
		$this->loader->add_action( 'admin_init', $square, 'handle_save' );
		$this->loader->add_action( 'admin_post_pgvxbe_square_connect', $square, 'connect' );
		$this->loader->add_action( 'admin_post_pgvxbe_square_disconnect', $square, 'disconnect' );
		$this->loader->add_action( 'admin_post_pgvxbe_square_pick_location', $square, 'pick_location' );
		$this->loader->add_action( 'admin_post_pgvxbe_square_refund', $square, 'refund' );
		$this->loader->add_action( 'rest_api_init', 'PGVXBE_Square_Webhook', 'register' );
		$this->loader->add_action( 'init', 'PGVXBE_Square_Cron', 'register' );
		$this->loader->add_action( 'admin_init', new PGVXBE_Locations(), 'handle_save' );
		$this->loader->add_action( 'admin_init', new PGVXBE_Event_Types(), 'handle_save' );
		$this->loader->add_action( 'admin_init', new PGVXBE_Food_Packages(), 'handle_save' );
		$this->loader->add_action( 'admin_init', new PGVXBE_Bev_Packages(), 'handle_save' );
		$ajax->register_hooks();
	}

	private function define_public_hooks() {
		$public    = new PGVXBE_Public();
		$shortcode = new PGVXBE_Shortcode();

		$this->loader->add_action( 'plugins_loaded', 'PGVXBE_Activator', 'maybe_upgrade' );
		$this->loader->add_action( 'wp_enqueue_scripts', $public, 'enqueue_assets' );
		$this->loader->add_action( 'init', $shortcode, 'register' );
	}

	public function run() {
		$this->loader->run();
	}
}

function pgvxbe_run() {
	$plugin = new PGVXBE_Plugin();
	$plugin->run();
}

pgvxbe_run();
