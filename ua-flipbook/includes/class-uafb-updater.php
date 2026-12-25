<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Self-hosted GitHub release updater reading version.json from UA-FlipBook main branch.
 */
final class UAFB_Updater
{
    private const VERSION_JSON_URL = 'https://raw.githubusercontent.com/portallcomua/UA-FlipBook/main/version.json';
    private const REPO_URL = 'https://github.com/portallcomua/UA-FlipBook';
    private const TRANSIENT = 'uafb_github_update_info';

    public static function init(): void
    {
        add_filter('pre_set_site_transient_update_plugins', [self::class, 'check_for_update']);
        add_filter('plugins_api', [self::class, 'plugin_info'], 20, 3);
        add_filter('upgrader_post_install', [self::class, 'after_install'], 10, 3);
        add_action('upgrader_process_complete', [self::class, 'clear_cache'], 10, 2);
    }

    public static function fetch_remote(bool $force = false): ?array
    {
        if (!$force) {
            $cached = get_transient(self::TRANSIENT);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $response = wp_remote_get(self::VERSION_JSON_URL, [
            'timeout' => 5,
            'headers' => ['Accept' => 'application/json'],
        ]);
        if (is_wp_error($response)) {
            return null;
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($data) || empty($data['version']) || empty($data['package'])) {
            return null;
        }

        $package = (string) $data['package'];
        if (!str_starts_with(strtolower($package), 'https://github.com/portallcomua/ua-flipbook/')) {
            return null;
        }

        set_transient(self::TRANSIENT, $data, 6 * HOUR_IN_SECONDS);
        return $data;
    }

    public static function check_for_update($transient)
    {
        if (!is_object($transient) || empty($transient->checked)) {
            return $transient;
        }

        $remote = self::fetch_remote();
        if (!$remote) {
            return $transient;
        }

        $remote_version = ltrim((string) $remote['version'], 'vV');
        if (version_compare(UAFB_VERSION, $remote_version, '<')) {
            $item = (object) [
                'id' => UAFB_PLUGIN_BASENAME,
                'slug' => 'ua-flipbook',
                'plugin' => UAFB_PLUGIN_BASENAME,
                'new_version' => $remote_version,
                'url' => self::REPO_URL,
                'package' => (string) $remote['package'],
                'tested' => (string) ($remote['tested'] ?? '6.7'),
                'requires_php' => (string) ($remote['requires_php'] ?? '8.1'),
                'icons' => [],
            ];
            $transient->response[UAFB_PLUGIN_BASENAME] = $item;
        }

        return $transient;
    }

    public static function plugin_info($result, string $action, $args)
    {
        if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== 'ua-flipbook') {
            return $result;
        }

        $remote = self::fetch_remote();
        if (!$remote) {
            return $result;
        }

        return (object) [
            'name' => 'UA FlipBook',
            'slug' => 'ua-flipbook',
            'version' => ltrim((string) $remote['version'], 'vV'),
            'author' => '<a href="https://uaserver.pp.ua/">UAServer</a>',
            'homepage' => self::REPO_URL,
            'download_link' => (string) $remote['package'],
            'requires' => (string) ($remote['requires'] ?? '6.0'),
            'tested' => (string) ($remote['tested'] ?? '6.7'),
            'requires_php' => (string) ($remote['requires_php'] ?? '8.1'),
            'sections' => [
                'description' => 'Interactive PDF catalogs and realistic page-turn viewer for WordPress with auto covers, CSV import/export, PDF full-text search, and Ukrainian/English localization.',
                'changelog' => esc_html((string) ($remote['changelog'] ?? 'See GitHub Releases for full changelog.')),
            ],
        ];
    }

    public static function after_install($response, array $hook_extra, array $result)
    {
        if (empty($hook_extra['plugin']) || $hook_extra['plugin'] !== UAFB_PLUGIN_BASENAME) {
            return $result;
        }
        if (class_exists('UAFB_DB')) {
            UAFB_DB::install();
        }
        return $result;
    }

    public static function clear_cache($upgrader, array $options): void
    {
        if (($options['action'] ?? '') === 'update' && ($options['type'] ?? '') === 'plugin') {
            delete_transient(self::TRANSIENT);
        }
    }
}
