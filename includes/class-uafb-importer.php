<?php
if (!defined('ABSPATH')) { exit; }

final class UAFB_Importer {
    public static function validate_remote_url($url) {
        $url = trim((string) $url);
        $cache_key = 'uafb_remote_pdf_' . md5($url);
        if (function_exists('get_transient') && get_transient($cache_key) === $url) { return $url; }
        $parts = wp_parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)
            || !empty($parts['fragment'])) {
            throw new RuntimeException(__('Only direct HTTPS PDF URLs on port 443 are allowed.', 'ua-flipbook'));
        }
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        $path = (string) ($parts['path'] ?? '');
        if (!$host || strpos($host, '%') !== false || !preg_match('/\.pdf$/i', $path) || filter_var($host, FILTER_VALIDATE_IP)) {
            throw new RuntimeException(__('Enter a public hostname and a direct URL ending in .pdf.', 'ua-flipbook'));
        }
        if (function_exists('wp_http_validate_url') && !wp_http_validate_url($url)) {
            throw new RuntimeException(__('This external PDF URL is not allowed by WordPress URL safety checks.', 'ua-flipbook'));
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!$records) {
            throw new RuntimeException(__('The external PDF hostname could not be resolved.', 'ua-flipbook'));
        }
        $found = false;
        foreach ($records as $record) {
            $address = $record['ip'] ?? ($record['ipv6'] ?? '');
            if (!$address) { continue; }
            $found = true;
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException(__('External PDF host resolves to a private or reserved address.', 'ua-flipbook'));
            }
        }
        if (!$found) {
            throw new RuntimeException(__('External PDF host has no public IP address.', 'ua-flipbook'));
        }
        $safe_url = esc_url_raw($url, array('https'));
        if (function_exists('set_transient')) { set_transient($cache_key, $safe_url, 6 * HOUR_IN_SECONDS); }
        return $safe_url;
    }

    public static function download($url) {
        if (!function_exists('curl_init')) {
            throw new RuntimeException(__('The cURL extension is required to import external PDFs.', 'ua-flipbook'));
        }
        $url = trim((string) $url);
        $parts = wp_parse_url($url);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int) $parts['port'] !== 443)) {
            throw new RuntimeException(__('Only public HTTPS PDF URLs on port 443 are allowed.', 'ua-flipbook'));
        }
        $rawHost = strtolower((string) $parts['host']);
        $host = rtrim($rawHost, '.');
        if ($rawHost !== $host || strpos($host, '%') !== false) {
            throw new RuntimeException(__('Invalid remote hostname.', 'ua-flipbook'));
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            throw new RuntimeException(__('Use a hostname instead of an IP address.', 'ua-flipbook'));
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (!$records) {
            throw new RuntimeException(__('The remote hostname could not be resolved.', 'ua-flipbook'));
        }
        $ipv4 = array();
        foreach ($records as $record) {
            $address = $record['ip'] ?? ($record['ipv6'] ?? '');
            if (!$address) { continue; }
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new RuntimeException(__('The remote host resolves to a private or reserved address.', 'ua-flipbook'));
            }
            if (isset($record['ip'])) { $ipv4[] = $address; }
        }
        if (!$ipv4) {
            throw new RuntimeException(__('The remote host must have a public IPv4 address.', 'ua-flipbook'));
        }

        $temp = tempnam(sys_get_temp_dir(), 'uafb-');
        if (!$temp) { throw new RuntimeException(__('Could not create a temporary PDF file.', 'ua-flipbook')); }
        $out = fopen($temp, 'wb');
        if (!$out) { @unlink($temp); throw new RuntimeException(__('Could not open the temporary PDF file.', 'ua-flipbook')); }
        $headers = array();
        $tooLarge = false;
        $maxBytes = 50 * 1024 * 1024;
        $ch = curl_init($url);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_RESOLVE => array($host . ':443:' . $ipv4[0]),
            CURLOPT_USERAGENT => 'UA-FlipBook-PDF-Importer/1.0',
            CURLOPT_HEADERFUNCTION => static function($curl, $line) use (&$headers) {
                $length = strlen($line);
                if (preg_match('/^HTTP\//i', $line)) { $headers = array(); }
                elseif (strpos($line, ':') !== false) {
                    list($name, $value) = explode(':', $line, 2);
                    $headers[strtolower(trim($name))] = trim($value);
                }
                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function($curl, $chunk) use ($out, $maxBytes, &$tooLarge) {
                $current = ftell($out);
                if ($current === false || $current + strlen($chunk) > $maxBytes) { $tooLarge = true; return 0; }
                return fwrite($out, $chunk);
            },
        ));
        $ok = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        fclose($out);

        if ($tooLarge) { @unlink($temp); throw new RuntimeException(__('The remote PDF exceeds the 50 MB import limit.', 'ua-flipbook')); }
        if ($status >= 300 && $status < 400) { @unlink($temp); throw new RuntimeException(__('Redirected PDF URLs are not accepted. Use the final HTTPS file URL.', 'ua-flipbook')); }
        if ($ok === false || $status !== 200) { @unlink($temp); throw new RuntimeException(sprintf(__('PDF download failed (HTTP %1$d): %2$s', 'ua-flipbook'), $status, $error)); }

        $size = (int) @filesize($temp);
        $signature = file_get_contents($temp, false, null, 0, 5);
        $mime = strtolower(trim(explode(';', (string) ($headers['content-type'] ?? ''))[0]));
        if ($size < 5 || $size > $maxBytes || $signature !== '%PDF-' || !in_array($mime, array('application/pdf', 'application/octet-stream', 'binary/octet-stream'), true)) {
            @unlink($temp);
            throw new RuntimeException(__('The remote response is not a valid PDF file.', 'ua-flipbook'));
        }

        $uploads = wp_upload_dir();
        if (!empty($uploads['error']) || empty($uploads['basedir'])) { @unlink($temp); throw new RuntimeException(__('WordPress uploads directory is unavailable.', 'ua-flipbook')); }
        $root = realpath(ABSPATH);
        $base = realpath($uploads['basedir']);
        if (!$root || !$base || strpos($base, $root . DIRECTORY_SEPARATOR) !== 0) {
            @unlink($temp);
            throw new RuntimeException(__('The uploads directory must be inside the WordPress installation for safe PDF imports.', 'ua-flipbook'));
        }
        $directory = trailingslashit($uploads['basedir']) . 'ua-flipbook-imports';
        if (!wp_mkdir_p($directory)) { @unlink($temp); throw new RuntimeException(__('Could not create the PDF import folder.', 'ua-flipbook')); }
        $realDirectory = realpath($directory);
        if (!$realDirectory || strpos($realDirectory, $root . DIRECTORY_SEPARATOR) !== 0) { @unlink($temp); throw new RuntimeException(__('The PDF import folder is outside the WordPress installation.', 'ua-flipbook')); }

        $remotePath = rawurldecode((string) ($parts['path'] ?? 'catalog.pdf'));
        $name = sanitize_file_name(basename($remotePath));
        if (!$name || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'pdf') { $name = 'external-catalog.pdf'; }
        $name = substr($name, 0, 100);
        $filename = substr(hash('sha256', $url), 0, 12) . '-' . $name;
        $destination = trailingslashit($realDirectory) . $filename;
        if (!is_file($destination) && !@rename($temp, $destination)) { @unlink($temp); throw new RuntimeException(__('Could not save the imported PDF.', 'ua-flipbook')); }
        if (is_file($temp)) { @unlink($temp); }
        return str_replace(DIRECTORY_SEPARATOR, '/', substr($destination, strlen($root) + 1));
    }
}
