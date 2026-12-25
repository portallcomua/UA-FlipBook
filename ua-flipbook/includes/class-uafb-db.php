<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class UAFB_DB
{
    public static function table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'uaflipbook_catalogs';
    }

    public static function install(): void
    {
        global $wpdb;
        $table = self::table_name();
        $charset = $wpdb->get_charset_collate();

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(190) NOT NULL,
            description text NULL,
            folders mediumtext NOT NULL,
            files mediumtext NOT NULL,
            preview_page int(10) unsigned NOT NULL DEFAULT 1,
            pdf_titles mediumtext NULL,
            columns_count tinyint(3) unsigned NOT NULL DEFAULT 3,
            display_mode varchar(20) NOT NULL DEFAULT 'grid',
            cover_file varchar(500) NULL,
            published tinyint(1) NOT NULL DEFAULT 1,
            indexed_text longtext NULL,
            created datetime NOT NULL,
            modified datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY published (published)
        ) {$charset};";

        dbDelta($sql);
    }

    public static function get_all(bool $published_only = false): array
    {
        global $wpdb;
        $table = self::table_name();
        if ($published_only) {
            return (array) $wpdb->get_results("SELECT * FROM {$table} WHERE published = 1 ORDER BY title ASC");
        }
        return (array) $wpdb->get_results("SELECT * FROM {$table} ORDER BY title ASC");
    }

    public static function get(int $id): ?object
    {
        global $wpdb;
        if ($id < 1) {
            return null;
        }
        $table = self::table_name();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
        return is_object($row) ? $row : null;
    }

    public static function count_all(): int
    {
        global $wpdb;
        $table = self::table_name();
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    public static function is_remote_url(string $value): bool
    {
        return (bool) preg_match('#^https://#i', trim($value));
    }

    public static function validate_remote_url(string $url): array
    {
        $url = trim($url);
        $parts = wp_parse_url($url);
        if (
            !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new \RuntimeException(UAFB_I18n::t('import_https_only'));
        }
        $port = isset($parts['port']) ? (int) $parts['port'] : 443;
        if ($port !== 443) {
            throw new \RuntimeException(UAFB_I18n::t('import_https_only'));
        }
        $host = strtolower(trim((string) $parts['host'], '.'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new \RuntimeException(UAFB_I18n::t('import_private_host'));
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                throw new \RuntimeException(UAFB_I18n::t('import_ipv4_required'));
            }
            $ip = $host;
        } else {
            $records = function_exists('dns_get_record') ? @dns_get_record($host, DNS_A) : false;
            $ips = [];
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip']) && is_string($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    }
                }
            }
            if (!$ips) {
                $resolved = gethostbynamel($host);
                if (is_array($resolved)) {
                    $ips = $resolved;
                }
            }
            if (!$ips) {
                throw new \RuntimeException(UAFB_I18n::t('import_dns_failed'));
            }
            $ip = '';
            foreach ($ips as $candidate) {
                if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    $ip = $candidate;
                    break;
                }
            }
            if ($ip === '') {
                throw new \RuntimeException(UAFB_I18n::t('import_private_host'));
            }
        }

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException(UAFB_I18n::t('import_private_host'));
        }

        return ['url' => $url, 'host' => $host, 'port' => 443, 'ip' => $ip, 'parts' => $parts];
    }

    public static function normalize_redirect_url(string $next, array $current_parts, string $host): string
    {
        $next = trim($next);
        if (str_starts_with($next, '//')) {
            return 'https:' . $next;
        }
        if (str_starts_with($next, '/')) {
            return 'https://' . $host . $next;
        }
        if (!preg_match('#^https?://#i', $next)) {
            $base_dir = dirname((string) ($current_parts['path'] ?? '/'));
            return 'https://' . $host . rtrim(str_replace('\\', '/', $base_dir), '/') . '/' . ltrim($next, '/');
        }
        return $next;
    }

    public static function remote_pdf_title(string $url): string
    {
        $path = rawurldecode((string) (wp_parse_url($url, PHP_URL_PATH) ?: ''));
        $base = pathinfo($path, PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[-_]+/', ' ', $base));
        return $base !== '' ? $base : 'External PDF';
    }

    public static function proxy_url_for_catalog(int $catalog_id, int $pdf_index): string
    {
        return add_query_arg([
            'uaflipbook_proxy' => '1',
            'uafb_id' => max(1, $catalog_id),
            'uafb_idx' => max(0, $pdf_index),
        ], home_url('/'));
    }

    public static function admin_proxy_url(string $remote_url): string
    {
        return wp_nonce_url(
            add_query_arg([
                'action' => 'uafb_pdf_proxy',
                'url' => $remote_url,
            ], admin_url('admin-ajax.php')),
            'uafb_pdf_proxy'
        );
    }

    public static function sanitize_paths(string $input, bool $pdf_only): array
    {
        $paths = [];
        foreach (preg_split('/[\r\n]+/', $input) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if ($pdf_only && self::is_remote_url($line)) {
                $parts = wp_parse_url($line);
                if (is_array($parts) && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) {
                    $paths[] = esc_url_raw($line, ['https']);
                }
                continue;
            }
            foreach (preg_split('/[,;]+/', $line) ?: [] as $path) {
                $path = trim(str_replace('\\', '/', trim($path)));
                if (!$path || str_contains($path, '..') || str_starts_with($path, '/') || preg_match('/^[a-z]:/i', $path)) {
                    continue;
                }
                if ($pdf_only && strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'pdf') {
                    continue;
                }
                $paths[] = trim($path, '/');
            }
        }
        return array_values(array_unique(array_filter($paths)));
    }

    public static function root_path(): string
    {
        $root = realpath(ABSPATH);
        return $root ? rtrim($root, DIRECTORY_SEPARATOR) : '';
    }

    public static function resolve_safe_pdf(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', trim($relative)), '/');
        if ($relative === '' || str_contains($relative, '..') || strtolower(pathinfo($relative, PATHINFO_EXTENSION)) !== 'pdf') {
            return '';
        }
        $root = self::root_path();
        if ($root === '') {
            return '';
        }
        $real = realpath(ABSPATH . $relative);
        if (!$real || !str_starts_with($real, $root . DIRECTORY_SEPARATOR) || !is_file($real) || !is_readable($real)) {
            return '';
        }
        return $real;
    }

    public static function path_to_url(string $relative): string
    {
        $relative = ltrim(str_replace('\\', '/', $relative), '/');
        $segments = array_map('rawurlencode', explode('/', $relative));
        return rtrim(site_url('/'), '/') . '/' . implode('/', $segments);
    }

    public static function upload_dir(): array
    {
        $uploads = wp_upload_dir();
        $dir = trailingslashit($uploads['basedir']) . 'ua-flipbook';
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
        $root = self::root_path();
        $real_dir = realpath($dir);
        $rel = ($root !== '' && $real_dir && str_starts_with($real_dir, $root . DIRECTORY_SEPARATOR))
            ? ltrim(str_replace('\\', '/', substr($real_dir, strlen($root))), '/')
            : 'wp-content/uploads/ua-flipbook';
        return [
            'dir' => $dir,
            'rel' => $rel,
            'url' => trailingslashit($uploads['baseurl']) . 'ua-flipbook',
        ];
    }

    public static function scan_site_pdfs(int $limit = 2000): array
    {
        $root = self::root_path();
        if ($root === '') {
            return [];
        }
        $excluded = ['wp-admin', 'wp-includes', 'cache', 'logs', '.git', 'vendor', 'node_modules', 'plugins', 'themes'];
        $found = [];
        try {
            $directory = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
            $filter = new \RecursiveCallbackFilterIterator($directory, static function ($current) use ($root, $excluded): bool {
                if ($current->isLink()) {
                    return false;
                }
                if ($current->isDir()) {
                    $real = $current->getRealPath();
                    if (!$real || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                        return false;
                    }
                    $relative = ltrim(substr($real, strlen($root)), DIRECTORY_SEPARATOR);
                    $parts = explode(DIRECTORY_SEPARATOR, strtolower($relative));
                    if (in_array($parts[0] ?? '', $excluded, true)) {
                        return false;
                    }
                    // Skip wp-content/plugins, themes, cache, mu-plugins, upgrade
                    if (($parts[0] ?? '') === 'wp-content' && isset($parts[1]) && in_array($parts[1], ['plugins', 'themes', 'cache', 'mu-plugins', 'upgrade', 'languages'], true)) {
                        return false;
                    }
                    return true;
                }
                return $current->isFile() && strtolower($current->getExtension()) === 'pdf';
            });
            $iterator = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::LEAVES_ONLY);
            foreach ($iterator as $file) {
                $real = $file->getRealPath();
                if ($real && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                    $rel = ltrim(str_replace('\\', '/', substr($real, strlen($root))), '/');
                    $found[] = $rel;
                }
                if (count($found) >= $limit) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            // Keep admin usable even if a folder is unreadable.
        }
        sort($found, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values(array_unique($found));
    }

    public static function collect_pdfs(array $files, array $folders, array $titles = [], string $cover_file = '', int $preview_page = 1, int $catalog_id = 0): array
    {
        $root = self::root_path();
        $found = [];

        $add = static function (string $path) use (&$found, $root, $titles, $cover_file, $preview_page): void {
            $raw = trim($path);
            if ($raw === '') {
                return;
            }
            if (self::is_remote_url($raw)) {
                $custom_title = trim((string) ($titles[$raw] ?? ''));
                $found[$raw] = [
                    'path' => $raw,
                    'remote' => true,
                    'url' => $raw,
                    'directUrl' => $raw,
                    'title' => $custom_title !== '' ? $custom_title : self::remote_pdf_title($raw),
                    'size' => 0,
                    'coverPage' => $raw === $cover_file ? max(1, $preview_page) : 1,
                ];
                return;
            }
            $path = ltrim(str_replace('\\', '/', $raw), '/');
            $real = self::resolve_safe_pdf($path);
            if ($real === '' || $root === '') {
                return;
            }
            $custom_title = trim((string) ($titles[$path] ?? ''));
            $found[$path] = [
                'path' => $path,
                'remote' => false,
                'url' => self::path_to_url($path),
                'directUrl' => self::path_to_url($path),
                'title' => $custom_title !== '' ? $custom_title : pathinfo($path, PATHINFO_FILENAME),
                'size' => (int) filesize($real),
                'coverPage' => $path === $cover_file ? max(1, $preview_page) : 1,
            ];
        };

        if ($cover_file !== '') {
            $add($cover_file);
        }
        foreach ($files as $file) {
            $add((string) $file);
        }
        foreach ($folders as $folder) {
            $folder = trim(str_replace('\\', '/', (string) $folder), '/');
            if ($folder === '' || str_contains($folder, '..')) {
                continue;
            }
            $base = realpath(ABSPATH . $folder);
            if (!$base || $root === '' || !str_starts_with($base, $root . DIRECTORY_SEPARATOR) || !is_dir($base)) {
                continue;
            }
            try {
                $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS));
                foreach ($it as $entry) {
                    if ($entry->isFile() && !$entry->isLink() && strtolower($entry->getExtension()) === 'pdf') {
                        $real = $entry->getRealPath();
                        if ($real && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                            $rel = ltrim(str_replace('\\', '/', substr($real, strlen($root))), '/');
                            $add($rel);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Ignore unreadable folder.
            }
        }

        if ($cover_file !== '' && isset($found[$cover_file])) {
            $primary = $found[$cover_file];
            unset($found[$cover_file]);
            uksort($found, 'strnatcasecmp');
            $found = [$cover_file => $primary] + $found;
        } else {
            uksort($found, 'strnatcasecmp');
        }

        $list = array_values($found);
        if ($catalog_id > 0) {
            foreach ($list as $idx => &$item) {
                if (!empty($item['remote'])) {
                    $item['url'] = self::proxy_url_for_catalog($catalog_id, $idx);
                }
            }
            unset($item);
        }
        return $list;
    }

    public static function count_pdfs(array $files, array $folders): int
    {
        return count(self::collect_pdfs($files, $folders));
    }

    /**
     * Download a remote HTTPS PDF into a temporary file (caller MUST unlink).
     * Hardened with IPv4 pinning, redirect revalidation, and size/magic-byte checks.
     */
    public static function fetch_remote_pdf_temp(string $url, int $max_bytes = 52428800): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException(UAFB_I18n::t('import_curl_required'));
        }
        $current_url = trim($url);
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            $meta = self::validate_remote_url($current_url);
            $temp = wp_tempnam('uafb_pdf_');
            if (!$temp) {
                throw new \RuntimeException(UAFB_I18n::t('import_temp_failed'));
            }
            $handle = @fopen($temp, 'wb');
            if ($handle === false) {
                @unlink($temp);
                throw new \RuntimeException(UAFB_I18n::t('import_temp_failed'));
            }
            $headers = [];
            $too_large = false;
            $ch = curl_init($current_url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_USERAGENT => 'UA-FlipBook/1.1 (+https://uaserver.pp.ua/)',
                CURLOPT_RESOLVE => [$meta['host'] . ':443:' . $meta['ip']],
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                    $pos = strpos($line, ':');
                    if ($pos !== false) {
                        $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use ($handle, $max_bytes, &$too_large): int {
                    $pos = ftell($handle);
                    if ($pos === false || $pos + strlen($chunk) > $max_bytes) {
                        $too_large = true;
                        return 0;
                    }
                    return fwrite($handle, $chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_error($ch);
            curl_close($ch);
            fclose($handle);

            if ($status >= 300 && $status < 400 && !empty($headers['location'])) {
                @unlink($temp);
                if ($redirect === 3) {
                    throw new \RuntimeException(UAFB_I18n::t('import_too_many_redirects'));
                }
                $current_url = self::normalize_redirect_url($headers['location'], $meta['parts'], $meta['host']);
                continue;
            }
            if ($too_large) {
                @unlink($temp);
                throw new \RuntimeException(UAFB_I18n::t('import_too_large'));
            }
            if ($ok === false || $status !== 200) {
                @unlink($temp);
                throw new \RuntimeException(UAFB_I18n::t('import_download_failed', $status, $error));
            }
            $size = (int) filesize($temp);
            $sig = file_get_contents($temp, false, null, 0, 5);
            $mime = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
            if ($size < 5 || $size > $max_bytes || $sig !== '%PDF-' || !in_array($mime, ['application/pdf', 'application/octet-stream', 'binary/octet-stream', ''], true)) {
                @unlink($temp);
                throw new \RuntimeException(UAFB_I18n::t('import_invalid_pdf'));
            }
            return ['path' => $temp, 'final_url' => $current_url, 'size' => $size];
        }
        throw new \RuntimeException(UAFB_I18n::t('import_failed'));
    }

    /**
     * Stream a remote HTTPS PDF directly to the browser without saving to hosting disk.
     */
    public static function stream_remote_pdf(string $url, bool $cache_public = false, int $max_bytes = 52428800): void
    {
        if (!function_exists('curl_init')) {
            status_header(503);
            exit('cURL required.');
        }
        $current_url = trim($url);
        for ($redirect = 0; $redirect <= 3; $redirect++) {
            try {
                $meta = self::validate_remote_url($current_url);
            } catch (\Throwable $e) {
                status_header(400);
                exit(esc_html($e->getMessage()));
            }
            $headers = [];
            $sent_headers = false;
            $bytes_sent = 0;
            $prefix = '';
            $invalid = false;
            $too_large = false;
            $redirect_loc = '';

            if (ob_get_length()) {
                @ob_end_clean();
            }

            $ch = curl_init($current_url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 45,
                CURLOPT_USERAGENT => 'UA-FlipBook/1.1 (+https://uaserver.pp.ua/)',
                CURLOPT_RESOLVE => [$meta['host'] . ':443:' . $meta['ip']],
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers, &$redirect_loc): int {
                    $pos = strpos($line, ':');
                    if ($pos !== false) {
                        $k = strtolower(trim(substr($line, 0, $pos)));
                        $v = trim(substr($line, $pos + 1));
                        $headers[$k] = $v;
                        if ($k === 'location') {
                            $redirect_loc = $v;
                        }
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$sent_headers, &$bytes_sent, &$prefix, &$invalid, &$too_large, $max_bytes, $cache_public, &$headers): int {
                    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                    if ($status >= 300 && $status < 400) {
                        return strlen($chunk);
                    }
                    if ($status !== 200) {
                        return 0;
                    }
                    if ($bytes_sent + strlen($chunk) > $max_bytes) {
                        $too_large = true;
                        return 0;
                    }
                    if (!$sent_headers) {
                        $prefix .= $chunk;
                        if (strlen($prefix) < 5) {
                            return strlen($chunk);
                        }
                        $mime = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
                        if (!str_starts_with($prefix, '%PDF-') || !in_array($mime, ['application/pdf', 'application/octet-stream', 'binary/octet-stream', ''], true)) {
                            $invalid = true;
                            return 0;
                        }
                        status_header(200);
                        header('Content-Type: application/pdf');
                        header('X-Content-Type-Options: nosniff');
                        header('Cache-Control: ' . ($cache_public ? 'public, max-age=3600' : 'private, max-age=600'));
                        if (!empty($headers['content-length']) && ctype_digit((string) $headers['content-length'])) {
                            header('Content-Length: ' . $headers['content-length']);
                        }
                        $sent_headers = true;
                        echo $prefix;
                        $bytes_sent += strlen($prefix);
                        $prefix = '';
                        flush();
                        return strlen($chunk);
                    }
                    echo $chunk;
                    $bytes_sent += strlen($chunk);
                    return strlen($chunk);
                },
            ]);
            curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);

            if ($status >= 300 && $status < 400 && $redirect_loc !== '') {
                if ($redirect === 3) {
                    status_header(502);
                    exit('Too many redirects.');
                }
                $current_url = self::normalize_redirect_url($redirect_loc, $meta['parts'], $meta['host']);
                continue;
            }
            if ($sent_headers) {
                exit;
            }
            if ($too_large) {
                status_header(413);
                exit('Remote PDF exceeds maximum allowed size.');
            }
            if ($invalid) {
                status_header(415);
                exit('Remote file is not a valid PDF.');
            }
            status_header(502);
            exit('Could not load remote PDF.');
        }
        status_header(502);
        exit('Could not load remote PDF.');
    }

    /**
     * Import a remote PDF into wp-content/uploads/ua-flipbook.
     * Enforces HTTPS-only, revalidates redirects, and pins cURL to a public IPv4 address.
     */
    public static function download_external_pdf(string $url): string
    {
        $fetched = self::fetch_remote_pdf_temp($url, 52428800);
        $temp = (string) $fetched['path'];
        $current_url = (string) $fetched['final_url'];
        $upload = self::upload_dir();
        if (!is_dir($upload['dir']) && !wp_mkdir_p($upload['dir'])) {
            @unlink($temp);
            throw new \RuntimeException(UAFB_I18n::t('import_folder_failed'));
        }
        $url_path = rawurldecode((string) (wp_parse_url($current_url, PHP_URL_PATH) ?: 'catalog.pdf'));
        $base_name = trim((string) preg_replace('/[^a-zA-Z0-9._-]+/', '-', basename($url_path)), '.-_');
        if ($base_name === '' || strtolower(pathinfo($base_name, PATHINFO_EXTENSION)) !== 'pdf') {
            $base_name = ($base_name !== '' ? $base_name : 'external-catalog') . '.pdf';
        }
        $base_name = substr($base_name, 0, 100);
        $filename = substr(hash('sha256', $url), 0, 12) . '-' . $base_name;
        $dest = trailingslashit($upload['dir']) . $filename;
        if (!is_file($dest) && !@rename($temp, $dest)) {
            @unlink($temp);
            throw new \RuntimeException(UAFB_I18n::t('import_save_failed'));
        }
        if (is_file($temp)) {
            @unlink($temp);
        }
        return trailingslashit($upload['rel']) . $filename;
    }
}
