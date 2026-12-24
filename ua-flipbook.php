<?php
/**
 * Plugin Name: UA FlipBook
 * Plugin URI: https://uaserver.pp.ua/
 * Description: PDF catalog manager and responsive page-turn reader for WordPress.
 * Version: 1.0.1
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: UAServer
 * Author URI: https://uaserver.pp.ua/
 * License: GPL-2.0-or-later
 * Text Domain: ua-flipbook
 * Domain Path: /languages
 */
if (!defined('ABSPATH')) { exit; }
define('UAFB_VERSION', '1.0.1');
define('UAFB_FILE', __FILE__);
define('UAFB_PATH', plugin_dir_path(__FILE__));
define('UAFB_URL', plugin_dir_url(__FILE__));
define('UAFB_BASENAME', plugin_basename(__FILE__));
require_once UAFB_PATH . 'includes/class-uafb-importer.php';
require_once UAFB_PATH . 'includes/class-uafb-plugin.php';
register_activation_hook(__FILE__, array('UAFB_Plugin', 'activate'));
register_deactivation_hook(__FILE__, array('UAFB_Plugin', 'deactivate'));
add_action('plugins_loaded', array('UAFB_Plugin', 'instance'));
