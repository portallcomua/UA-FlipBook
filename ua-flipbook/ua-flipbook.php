<?php
/**
 * Plugin Name:       UA FlipBook
 * Plugin URI:        https://github.com/portallcomua/UA-FlipBook
 * Description:       Interactive PDF catalogs with realistic page-turning viewer, auto-generated covers, CSV import/export, PDF full-text search, bilingual Ukrainian/English UI, and UA Project Manager licensing & updates.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            UAServer
 * Author URI:        https://uaserver.pp.ua/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ua-flipbook
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

define('UAFB_VERSION', '1.1.0');
define('UAFB_PLUGIN_FILE', __FILE__);
define('UAFB_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('UAFB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('UAFB_PLUGIN_URL', plugin_dir_url(__FILE__));

require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-i18n.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-db.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-license.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-project.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-search.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-updater.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-frontend.php';
require_once UAFB_PLUGIN_DIR . 'includes/class-uafb-admin.php';

register_activation_hook(__FILE__, static function (): void {
    UAFB_DB::install();
    UAFB_Frontend::register_rewrite();
    flush_rewrite_rules();
});

register_deactivation_hook(__FILE__, static function (): void {
    flush_rewrite_rules();
});

add_action('plugins_loaded', static function (): void {
    UAFB_Updater::init();
    UAFB_Frontend::init();
    if (is_admin()) {
        UAFB_Admin::init();
    }
});
