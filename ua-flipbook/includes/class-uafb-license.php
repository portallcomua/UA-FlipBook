<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class UAFB_License
{
    public const API = 'https://uaserver.pp.ua/wp-json/upb/v1';
    public const SERVICE = 'ua-flipbook';
    private const OPTION_EMAIL = 'uafb_license_email';
    private const OPTION_KEY = 'uafb_license_key';
    private const OPTION_LAST_PRO = 'uafb_license_last_pro';

    public static function credentials(): array
    {
        return [
            'email' => strtolower(trim((string) get_option(self::OPTION_EMAIL, ''))),
            'key' => trim((string) get_option(self::OPTION_KEY, '')),
        ];
    }

    public static function save_credentials(string $email, string $key): void
    {
        update_option(self::OPTION_EMAIL, strtolower(trim($email)), false);
        update_option(self::OPTION_KEY, trim($key), false);
        self::clear_cache();
    }

    public static function clear_cache(): void
    {
        $domain = self::domain();
        $creds = self::credentials();
        $hash = substr(hash('sha256', $creds['email'] . '|' . $creds['key'] . '|' . $domain), 0, 16);
        delete_transient('uafb_lic_' . $hash);
        delete_transient('uafb_srv_uk_ua');
        delete_transient('uafb_srv_en_us');
    }

    private static function domain(): string
    {
        $host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        return (string) preg_replace('/^www\./', '', $host);
    }

    private static function safe_url(string $url): string
    {
        return str_starts_with(strtolower($url), 'https://') ? $url : '';
    }

    public static function service_data(bool $force = false): array
    {
        $locale = UAFB_I18n::api_locale();
        $key = 'uafb_srv_' . strtolower($locale);
        if (!$force) {
            $cached = get_transient($key);
            if (is_array($cached) && $cached) {
                return $cached;
            }
        }

        $url = add_query_arg(
            [
                'service' => self::SERVICE,
                'locale' => $locale,
            ],
            self::API . '/service'
        );
        $response = wp_remote_get($url, [
            'timeout' => 4,
            'headers' => ['Accept' => 'application/json'],
        ]);

        if (!is_wp_error($response)) {
            $code = (int) wp_remote_retrieve_response_code($response);
            $data = json_decode((string) wp_remote_retrieve_body($response), true);
            if ($code >= 200 && $code < 300 && is_array($data)) {
                set_transient($key, $data, 1800);
                return $data;
            }
        }

        return [];
    }

    public static function status(bool $force = false): array
    {
        $creds = self::credentials();
        $domain = self::domain();
        $hash = substr(hash('sha256', $creds['email'] . '|' . $creds['key'] . '|' . $domain), 0, 16);
        $transient_key = 'uafb_lic_' . $hash;

        if (!$force) {
            $cached = get_transient($transient_key);
            if (is_array($cached) && isset($cached['valid'])) {
                return $cached;
            }
        }

        $body = ['service' => self::SERVICE];
        if ($creds['email'] !== '') {
            $body['email'] = $creds['email'];
            $body['domain'] = $domain;
        } elseif ($creds['key'] !== '') {
            $body['license_key'] = $creds['key'];
        } else {
            $body['domain'] = $domain;
        }

        $response = wp_remote_post(self::API . '/license/status', [
            'timeout' => is_admin() ? 5 : 2,
            'headers' => ['Accept' => 'application/json'],
            'body' => $body,
        ]);

        if (!is_wp_error($response)) {
            $code = (int) wp_remote_retrieve_response_code($response);
            $data = json_decode((string) wp_remote_retrieve_body($response), true);
            if ($code >= 200 && $code < 300 && is_array($data)) {
                $environment = strtolower(trim((string) ($data['environment'] ?? 'production')));
                $allowed = ['', '0', 'production', 'live', 'whitelist', 'manual', 'gift', 'privat_konvert', 'privat'];
                $state = strtolower((string) ($data['state'] ?? $data['status'] ?? ''));
                $special_env = in_array($environment, ['whitelist', 'manual', 'gift', 'privat_konvert', 'privat'], true);
                $active_state = in_array($state, ['active', 'valid', 'paid', 'premium', 'unlimited', 'expiring', 'whitelist', 'manual', 'gift', 'privat_konvert'], true);
                $valid = in_array($environment, $allowed, true)
                    && (!empty($data['premium']) || !empty($data['valid']) || $active_state || $special_env);

                $result = [
                    'valid' => $valid,
                    'status' => $state !== '' ? $state : ($valid ? 'active' : 'free'),
                    'environment' => $environment,
                    'email' => $creds['email'],
                    'domain' => $domain,
                    'checked' => time(),
                ];
                set_transient($transient_key, $result, 1800);
                if ($valid) {
                    update_option(self::OPTION_LAST_PRO, $result, false);
                }
                return $result;
            }
        }

        // Preserve verified PRO state for 30 days during a temporary network/API outage.
        $last = get_option(self::OPTION_LAST_PRO, []);
        if (
            is_array($last)
            && !empty($last['valid'])
            && ($last['domain'] ?? '') === $domain
            && ($last['email'] ?? '') === $creds['email']
            && (int) ($last['checked'] ?? 0) > time() - 30 * DAY_IN_SECONDS
        ) {
            return $last;
        }

        $fallback = ['valid' => false, 'status' => 'unverified', 'checked' => time()];
        set_transient($transient_key, $fallback, 300);
        return $fallback;
    }

    public static function is_pro(): bool
    {
        return !empty(self::status()['valid']);
    }

    public static function checkout_url(): string
    {
        $service = self::service_data();
        $url = self::safe_url((string) ($service['checkout_url'] ?? $service['url'] ?? ''));
        if ($url === '') {
            return '';
        }
        $creds = self::credentials();
        $args = ['cancel_url' => admin_url('admin.php?page=ua-flipbook')];
        if ($creds['email'] !== '') {
            $args['user_email'] = $creds['email'];
            $args['readonly_user'] = 'true';
        }
        return self::safe_url(add_query_arg($args, $url));
    }

    public static function privat_url(): string
    {
        $service = self::service_data();
        return !empty($service['privat_enabled']) ? self::safe_url((string) ($service['privat_url'] ?? '')) : '';
    }

    public static function price(): string
    {
        return (string) (self::service_data()['price'] ?? '');
    }
}
