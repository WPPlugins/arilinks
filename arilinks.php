<?php
/**
 * Plugin Name:       AriLinks
 * Plugin URI:        https://www.arihub.com/arilinks/
 * Description:       Turns your keywords into internal links across your content, suggests links from post titles and SEO focus keywords, and finds orphan pages that nothing links to.
 * Version:           1.6.3
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            AriHub
 * Author URI:        https://www.arihub.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       arilinks
 *
 * @package AriLinks
 */

defined( 'ABSPATH' ) || exit;

define( 'ARILINKS_VERSION', '1.6.3' );
define( 'ARILINKS_FILE', __FILE__ );
define( 'ARILINKS_PATH', plugin_dir_path( __FILE__ ) );
define( 'ARILINKS_URL', plugin_dir_url( __FILE__ ) );

require_once ARILINKS_PATH . 'includes/class-arilinks-db.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-settings.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-linker.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-reach.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-conflicts.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-ideas.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-variants.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-frontend.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-report.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-generator.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-importer.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-editor.php';
require_once ARILINKS_PATH . 'includes/class-arilinks-admin.php';

register_activation_hook( __FILE__, array( 'AriLinks_DB', 'install' ) );
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'arilinks_rescan' );
	}
);

add_action(
	'plugins_loaded',
	function () {
		AriLinks_DB::maybe_upgrade();
		AriLinks_Frontend::init();
		AriLinks_Report::init();
		add_action( 'rest_api_init', array( 'AriLinks_Editor', 'register_rest' ) );
		if ( is_admin() ) {
			AriLinks_Editor::init();
			AriLinks_Admin::init();
		}
	}
);
