<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class UAFB_Project
{
    private const BASE = 'https://uaserver.pp.ua/wp-json/uapm/v1/';
    private const SLUG = 'ua-flipbook';
    private const TRANSIENT = 'uafb_project_config';
    private const OPTION_STALE = 'uafb_project_config_stale';

    public static function data(bool $force = false): array
    {
        if (!$force) {
            $cached = get_transient(self::TRANSIENT);
            if (is_array($cached) && $cached) {
                return $cached;
            }
        }

        $result = [];
        foreach (['project-config', 'ad'] as $endpoint) {
            $response = wp_remote_get(self::BASE . $endpoint . '/' . self::SLUG, [
                'timeout' => is_admin() ? 3 : 2,
                'headers' => ['Accept' => 'application/json'],
            ]);
            if (is_wp_error($response)) {
                continue;
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            $json = json_decode((string) wp_remote_retrieve_body($response), true);
            if ($code >= 200 && $code < 300 && is_array($json)) {
                $result = array_merge($result, $json);
            }
        }

        if ($result) {
            set_transient(self::TRANSIENT, $result, 1800);
            update_option(self::OPTION_STALE, $result, false);
            return $result;
        }

        $stale = get_option(self::OPTION_STALE, []);
        return is_array($stale) ? $stale : [];
    }

    public static function banner_html(): string
    {
        $data = self::data();
        $html = trim((string) ($data['project_banner_html'] ?? ''));
        if ($html === '') {
            $html = trim((string) ($data['banner_html'] ?? ''));
        }
        if ($html === '') {
            $html = trim((string) ($data['html'] ?? ''));
        }
        if ($html === '') {
            return '';
        }

        $allowed = [
            'a' => [
                'href' => true,
                'title' => true,
                'class' => true,
                'target' => true,
                'rel' => true,
            ],
            'div' => ['class' => true],
            'span' => ['class' => true],
            'p' => ['class' => true],
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'small' => [],
            'img' => [
                'src' => true,
                'alt' => true,
                'title' => true,
                'class' => true,
                'width' => true,
                'height' => true,
                'loading' => true,
            ],
        ];
        $clean = wp_kses($html, $allowed, ['http', 'https', 'mailto']);
        // Force safe rel attributes on links opening in new tabs.
        return (string) preg_replace_callback('/<a\b[^>]*target=["\']_blank["\'][^>]*>/i', static function (array $m): string {
            $tag = $m[0];
            if (preg_match('/\brel\s*=/i', $tag)) {
                return (string) preg_replace('/\brel\s*=\s*(["\'])(.*?)\1/i', 'rel="noopener noreferrer"', $tag, 1);
            }
            return substr($tag, 0, -1) . ' rel="noopener noreferrer">';
        }, $clean);
    }

    public static function all_projects_url(): string
    {
        $data = self::data();
        $url = (string) ($data['all_projects_url'] ?? 'https://uaserver.pp.ua/');
        return str_starts_with(strtolower($url), 'https://') ? $url : 'https://uaserver.pp.ua/';
    }
}
