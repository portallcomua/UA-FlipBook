<?php
declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('uafb_license_email');
delete_option('uafb_license_key');
delete_option('uafb_license_last_pro');
delete_option('uafb_project_config_stale');
delete_transient('uafb_project_config');
delete_transient('uafb_github_update_info');
delete_transient('uafb_srv_uk_ua');
delete_transient('uafb_srv_en_us');

// Uploaded PDFs and catalog records are preserved by default unless explicitly opted out.
if (get_option('uafb_remove_data_on_uninstall') === '1') {
    global $wpdb;
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}uaflipbook_catalogs");
    delete_option('uafb_remove_data_on_uninstall');
}
