<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class UAFB_Admin
{
    private const PAGE_SLUG = 'ua-flipbook';
    private const FREE_MAX_CATALOGS = 2;
    private const FREE_MAX_PDFS = 10;

    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'register_menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_assets']);
        add_action('admin_init', [self::class, 'handle_actions']);
        add_filter('plugin_action_links_' . UAFB_PLUGIN_BASENAME, [self::class, 'plugin_action_links']);
        add_action('wp_ajax_uafb_pdf_proxy', [self::class, 'handle_admin_pdf_proxy']);
    }

    public static function handle_admin_pdf_proxy(): void
    {
        if (!current_user_can('manage_options')) {
            status_header(403);
            exit('Forbidden.');
        }
        check_admin_referer('uafb_pdf_proxy');
        $url = isset($_GET['url']) ? trim((string) wp_unslash($_GET['url'])) : '';
        if (!UAFB_DB::is_remote_url($url)) {
            status_header(400);
            exit('Invalid URL.');
        }
        UAFB_DB::stream_remote_pdf($url, false);
    }

    public static function register_menu(): void
    {
        add_menu_page(
            UAFB_I18n::t('admin_title'),
            UAFB_I18n::t('menu_title'),
            'manage_options',
            self::PAGE_SLUG,
            [self::class, 'render_dashboard'],
            'dashicons-book-alt',
            26
        );
    }

    public static function plugin_action_links(array $links): array
    {
        $settings_url = admin_url('admin.php?page=' . self::PAGE_SLUG);
        $check_url = wp_nonce_url(
            add_query_arg(['page' => self::PAGE_SLUG, 'uafb_action' => 'check_updates'], admin_url('admin.php')),
            'uafb_check_updates'
        );

        array_unshift(
            $links,
            '<a href="' . esc_url($settings_url) . '">' . esc_html(UAFB_I18n::t('menu_title')) . '</a>',
            '<a href="' . esc_url($check_url) . '">' . esc_html(UAFB_I18n::t('update_check_link')) . '</a>'
        );

        return $links;
    }

    public static function enqueue_assets(string $hook): void
    {
        if ($hook !== 'toplevel_page_' . self::PAGE_SLUG) {
            return;
        }

        $css_ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/css/admin.css') ?: UAFB_VERSION);
        $js_ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/js/admin.js') ?: UAFB_VERSION);
        $picker_ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/js/cover-picker.js') ?: UAFB_VERSION);

        wp_enqueue_style('uafb-admin', UAFB_PLUGIN_URL . 'assets/css/admin.css', [], $css_ver);
        wp_enqueue_script('uafb-admin', UAFB_PLUGIN_URL . 'assets/js/admin.js', [], $js_ver, true);
        wp_enqueue_script('uafb-cover-picker-js', UAFB_PLUGIN_URL . 'assets/js/cover-picker.js', [], $picker_ver, true);
    }

    private static function notice_key(): string
    {
        return 'uafb_notice_' . get_current_user_id();
    }

    private static function add_notice(string $type, string $message): void
    {
        $notices = get_transient(self::notice_key());
        if (!is_array($notices)) {
            $notices = [];
        }
        $notices[] = [
            'type' => in_array($type, ['success', 'error', 'warning', 'info'], true) ? $type : 'info',
            'message' => $message,
        ];
        set_transient(self::notice_key(), $notices, 60);
    }

    private static function consume_notices(): array
    {
        $key = self::notice_key();
        $notices = get_transient($key);
        if (is_array($notices)) {
            delete_transient($key);
            return $notices;
        }
        return [];
    }

    private static function redirect_back(array $extra = []): void
    {
        $url = add_query_arg(array_merge(['page' => self::PAGE_SLUG], $extra), admin_url('admin.php'));
        wp_safe_redirect($url);
        exit;
    }

    private static function csv_cell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    private static function parse_json_array(string $raw): array
    {
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    public static function handle_actions(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        // GET action: check for updates from Plugins row
        if (isset($_GET['page'], $_GET['uafb_action']) && $_GET['page'] === self::PAGE_SLUG && $_GET['uafb_action'] === 'check_updates') {
            check_admin_referer('uafb_check_updates');
            delete_site_transient('update_plugins');
            $remote = UAFB_Updater::fetch_remote(true);
            if ($remote && !empty($remote['version'])) {
                $remote_ver = ltrim((string) $remote['version'], 'vV');
                $msg = version_compare(UAFB_VERSION, $remote_ver, '<')
                    ? UAFB_I18n::t('update_available', $remote_ver)
                    : UAFB_I18n::t('update_latest', UAFB_VERSION);
                self::add_notice('info', $msg);
            } else {
                self::add_notice('warning', UAFB_I18n::t('update_failed'));
            }
            self::redirect_back();
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['uafb_action'])) {
            return;
        }

        $action = sanitize_key((string) wp_unslash($_POST['uafb_action']));

        switch ($action) {
            case 'export_csv':
                check_admin_referer('uafb_export_csv');
                self::handle_export_csv();
                break;

            case 'import_csv':
                check_admin_referer('uafb_import_csv');
                self::handle_import_csv();
                break;

            case 'save_catalog':
                check_admin_referer('uafb_save_catalog');
                self::handle_save_catalog();
                break;

            case 'delete_catalog':
                check_admin_referer('uafb_delete_catalog');
                self::handle_delete_catalog();
                break;

            case 'upload_pdfs':
                check_admin_referer('uafb_upload_pdfs');
                self::handle_upload_pdfs();
                break;

            case 'save_license':
                check_admin_referer('uafb_save_license');
                self::handle_save_license();
                break;

            case 'refresh_license':
                check_admin_referer('uafb_refresh_license');
                self::handle_refresh_license();
                break;

            case 'reindex':
                check_admin_referer('uafb_reindex');
                self::handle_reindex();
                break;
        }
    }

    private static function handle_export_csv(): void
    {
        $items = UAFB_DB::get_all(false);

        if (ob_get_length()) {
            ob_end_clean();
        }

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="ua-flipbook-catalogs-' . gmdate('Y-m-d') . '.csv"');

        $out = fopen('php://output', 'w');
        if ($out === false) {
            exit;
        }

        // UTF-8 BOM for Microsoft Excel compatibility.
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, [
            'id',
            'title',
            'description',
            'published',
            'columns_count',
            'display_mode',
            'cover_file',
            'preview_page',
            'folders',
            'files',
            'pdf_titles',
        ]);

        foreach ($items as $item) {
            $folders = self::parse_json_array((string) $item->folders);
            $files = self::parse_json_array((string) $item->files);
            $pdf_titles = self::parse_json_array((string) ($item->pdf_titles ?? ''));

            fputcsv($out, [
                (int) $item->id,
                self::csv_cell((string) $item->title),
                self::csv_cell((string) ($item->description ?? '')),
                (int) ($item->published ?? 1),
                (int) ($item->columns_count ?? 3),
                self::csv_cell((string) ($item->display_mode ?? 'grid')),
                self::csv_cell((string) ($item->cover_file ?? '')),
                max(1, (int) ($item->preview_page ?? 1)),
                self::csv_cell(implode('|', $folders)),
                self::csv_cell(implode('|', $files)),
                self::csv_cell((string) wp_json_encode($pdf_titles, JSON_UNESCAPED_UNICODE)),
            ]);
        }

        fclose($out);
        exit;
    }

    private static function handle_import_csv(): void
    {
        if (empty($_FILES['csv_file']) || !is_array($_FILES['csv_file']) || (int) ($_FILES['csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            self::add_notice('error', UAFB_I18n::t('csv_upload_error'));
            self::redirect_back();
        }

        $tmp = (string) ($_FILES['csv_file']['tmp_name'] ?? '');
        $name = (string) ($_FILES['csv_file']['name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp) || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'csv') {
            self::add_notice('error', UAFB_I18n::t('csv_format_error'));
            self::redirect_back();
        }

        $content = file_get_contents($tmp);
        if ($content === false || trim($content) === '') {
            self::add_notice('error', UAFB_I18n::t('csv_format_error'));
            self::redirect_back();
        }

        // Strip UTF-8 BOM if present.
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $first_line = strtok($content, "\r\n") ?: '';
        $delimiter = substr_count($first_line, ';') > substr_count($first_line, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            self::add_notice('error', UAFB_I18n::t('csv_format_error'));
            self::redirect_back();
        }
        fwrite($stream, $content);
        rewind($stream);

        $header = fgetcsv($stream, 0, $delimiter);
        if (!is_array($header) || !$header) {
            fclose($stream);
            self::add_notice('error', UAFB_I18n::t('csv_format_error'));
            self::redirect_back();
        }

        $header = array_map(static fn($h): string => strtolower(trim((string) $h)), $header);
        if (!in_array('title', $header, true)) {
            fclose($stream);
            self::add_notice('error', UAFB_I18n::t('csv_format_error'));
            self::redirect_back();
        }

        global $wpdb;
        $table = UAFB_DB::table_name();
        $is_pro = UAFB_License::is_pro();
        $created = 0;
        $updated = 0;
        $added_pdfs = 0;
        $skipped = 0;
        $now = current_time('mysql');

        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            if (!is_array($row) || count(array_filter($row, static fn($v): bool => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($header as $idx => $col) {
                $assoc[$col] = isset($row[$idx]) ? trim((string) $row[$idx]) : '';
            }

            $title = sanitize_text_field($assoc['title'] ?? '');
            if ($title === '') {
                $skipped++;
                continue;
            }

            $id = isset($assoc['id']) ? max(0, (int) $assoc['id']) : 0;
            $existing = $id > 0 ? UAFB_DB::get($id) : null;
            if (!$existing) {
                $found = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE title = %s LIMIT 1", $title));
                $existing = is_object($found) ? $found : null;
            }

            if (!$existing && !$is_pro && UAFB_DB::count_all() >= self::FREE_MAX_CATALOGS) {
                $skipped++;
                continue;
            }

            $folders_raw = str_replace('|', "\n", (string) ($assoc['folders'] ?? ''));
            $files_raw = str_replace('|', "\n", (string) ($assoc['files'] ?? ''));
            $folders = UAFB_DB::sanitize_paths($folders_raw, false);
            $files = UAFB_DB::sanitize_paths($files_raw, true);

            $pdf_titles = [];
            if (!empty($assoc['pdf_titles'])) {
                $decoded = json_decode($assoc['pdf_titles'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $k => $v) {
                        $safe_key = ltrim(str_replace('\\', '/', sanitize_text_field((string) $k)), '/');
                        $safe_val = sanitize_text_field((string) $v);
                        if ($safe_key !== '' && $safe_val !== '') {
                            $pdf_titles[$safe_key] = $safe_val;
                        }
                    }
                }
            }

            if ($existing) {
                $prev_files = self::parse_json_array((string) $existing->files);
                $merged_files = array_values(array_unique(array_merge($prev_files, $files)));
                $prev_folders = self::parse_json_array((string) $existing->folders);
                $merged_folders = array_values(array_unique(array_merge($prev_folders, $folders)));
                if (!$is_pro && UAFB_DB::count_pdfs($merged_files, $merged_folders) > self::FREE_MAX_PDFS) {
                    $skipped++;
                    continue;
                }
                $prev_titles = self::parse_json_array((string) ($existing->pdf_titles ?? ''));
                $merged_titles = array_merge($prev_titles, $pdf_titles);
                $new_count = max(0, count($merged_files) - count($prev_files));

                $data = [
                    'description' => sanitize_textarea_field($assoc['description'] ?? (string) ($existing->description ?? '')),
                    'published' => isset($assoc['published']) && $assoc['published'] !== '' ? ((int) $assoc['published'] === 1 ? 1 : 0) : (int) ($existing->published ?? 1),
                    'columns_count' => isset($assoc['columns_count']) && $assoc['columns_count'] !== '' ? min(6, max(2, (int) $assoc['columns_count'])) : (int) ($existing->columns_count ?? 3),
                    'display_mode' => in_array($assoc['display_mode'] ?? '', ['grid', 'list', 'magazine'], true) ? $assoc['display_mode'] : (string) ($existing->display_mode ?? 'grid'),
                    'cover_file' => sanitize_text_field($assoc['cover_file'] ?? (string) ($existing->cover_file ?? '')),
                    'preview_page' => isset($assoc['preview_page']) && $assoc['preview_page'] !== '' ? max(1, (int) $assoc['preview_page']) : max(1, (int) ($existing->preview_page ?? 1)),
                    'folders' => (string) wp_json_encode($merged_folders, JSON_UNESCAPED_UNICODE),
                    'files' => (string) wp_json_encode($merged_files, JSON_UNESCAPED_UNICODE),
                    'pdf_titles' => (string) wp_json_encode($merged_titles, JSON_UNESCAPED_UNICODE),
                    'modified' => $now,
                ];
                $wpdb->update($table, $data, ['id' => (int) $existing->id]);
                UAFB_Search::index_catalog((int) $existing->id);
                $updated++;
                $added_pdfs += $new_count;
            } else {
                if (!$is_pro && UAFB_DB::count_pdfs($files, $folders) > self::FREE_MAX_PDFS) {
                    $skipped++;
                    continue;
                }
                $data = [
                    'title' => $title,
                    'description' => sanitize_textarea_field($assoc['description'] ?? ''),
                    'published' => isset($assoc['published']) && $assoc['published'] !== '' ? ((int) $assoc['published'] === 1 ? 1 : 0) : 1,
                    'columns_count' => isset($assoc['columns_count']) && $assoc['columns_count'] !== '' ? min(6, max(2, (int) $assoc['columns_count'])) : 3,
                    'display_mode' => in_array($assoc['display_mode'] ?? '', ['grid', 'list', 'magazine'], true) ? $assoc['display_mode'] : 'grid',
                    'cover_file' => sanitize_text_field($assoc['cover_file'] ?? ''),
                    'preview_page' => isset($assoc['preview_page']) && $assoc['preview_page'] !== '' ? max(1, (int) $assoc['preview_page']) : 1,
                    'folders' => (string) wp_json_encode($folders, JSON_UNESCAPED_UNICODE),
                    'files' => (string) wp_json_encode($files, JSON_UNESCAPED_UNICODE),
                    'pdf_titles' => (string) wp_json_encode($pdf_titles, JSON_UNESCAPED_UNICODE),
                    'created' => $now,
                    'modified' => $now,
                ];
                $wpdb->insert($table, $data);
                $new_id = (int) $wpdb->insert_id;
                if ($new_id > 0) {
                    UAFB_Search::index_catalog($new_id);
                }
                $created++;
                $added_pdfs += count($files);
            }
        }

        fclose($stream);
        self::add_notice('success', UAFB_I18n::t('csv_import_result', $created, $updated, $added_pdfs, $skipped));
        self::redirect_back();
    }

    private static function handle_save_catalog(): void
    {
        global $wpdb;
        $table = UAFB_DB::table_name();
        $id = isset($_POST['catalog_id']) ? max(0, (int) $_POST['catalog_id']) : 0;
        $is_pro = UAFB_License::is_pro();

        if ($id === 0 && !$is_pro && UAFB_DB::count_all() >= self::FREE_MAX_CATALOGS) {
            self::add_notice('error', UAFB_I18n::t('free_catalog_limit'));
            self::redirect_back();
        }

        $title = sanitize_text_field((string) wp_unslash($_POST['title'] ?? ''));
        if ($title === '') {
            self::add_notice('error', UAFB_I18n::t('title_required'));
            self::redirect_back($id > 0 ? ['edit' => $id] : []);
        }

        $description = sanitize_textarea_field((string) wp_unslash($_POST['description'] ?? ''));
        $published = isset($_POST['published']) && (int) $_POST['published'] === 0 ? 0 : 1;
        $columns_count = min(6, max(2, (int) ($_POST['columns_count'] ?? 3)));
        $display_mode = sanitize_key((string) wp_unslash($_POST['display_mode'] ?? 'grid'));
        if (!in_array($display_mode, ['grid', 'list', 'magazine'], true)) {
            $display_mode = 'grid';
        }
        $preview_page = max(1, (int) ($_POST['preview_page'] ?? 1));

        $folders = UAFB_DB::sanitize_paths((string) wp_unslash($_POST['folders'] ?? ''), false);
        $manual_files = UAFB_DB::sanitize_paths((string) wp_unslash($_POST['manual_files'] ?? ''), true);

        $selected_files = [];
        if (isset($_POST['selected_files']) && is_array($_POST['selected_files'])) {
            foreach ($_POST['selected_files'] as $raw_file) {
                $clean = UAFB_DB::sanitize_paths((string) wp_unslash($raw_file), true);
                if ($clean) {
                    $selected_files[] = $clean[0];
                }
            }
        }

        $files = array_values(array_unique(array_merge($selected_files, $manual_files)));

        // External HTTPS PDFs: keep as remote link by default (no hosting disk usage).
        $keep_remote = !empty($_POST['external_keep_remote']);
        $external_raw = (string) wp_unslash($_POST['external_urls'] ?? '');
        $external_lines = preg_split('/\R+/', trim($external_raw)) ?: [];
        foreach ($external_lines as $line) {
            $url = trim($line);
            if ($url === '') {
                continue;
            }
            try {
                if ($keep_remote) {
                    UAFB_DB::validate_remote_url($url);
                    $files[] = esc_url_raw($url, ['https']);
                } else {
                    $downloaded = UAFB_DB::download_external_pdf($url);
                    if ($downloaded !== '') {
                        $files[] = $downloaded;
                    }
                }
            } catch (\Throwable $e) {
                self::add_notice('warning', UAFB_I18n::t('external_import_failed', esc_url_raw($url), $e->getMessage()));
            }
        }
        $files = array_values(array_unique($files));

        if (!$is_pro && UAFB_DB::count_pdfs($files, $folders) > self::FREE_MAX_PDFS) {
            self::add_notice('error', UAFB_I18n::t('free_pdf_limit_error'));
            self::redirect_back($id > 0 ? ['edit' => $id] : []);
        }

        $cover_raw = (string) wp_unslash($_POST['cover_file'] ?? '');
        $cover_arr = $cover_raw !== '' ? UAFB_DB::sanitize_paths($cover_raw, true) : [];
        $cover_file = $cover_arr[0] ?? ($files[0] ?? '');

        $pdf_titles = [];
        $titles_json = (string) wp_unslash($_POST['pdf_titles_json'] ?? '');
        if ($titles_json !== '') {
            $decoded = json_decode($titles_json, true);
            if (is_array($decoded)) {
                foreach ($decoded as $file_key => $custom_title) {
                    $clean_keys = UAFB_DB::sanitize_paths((string) $file_key, true);
                    $clean_title = sanitize_text_field((string) $custom_title);
                    if ($clean_keys && $clean_title !== '') {
                        $pdf_titles[$clean_keys[0]] = $clean_title;
                    }
                }
            }
        }

        $now = current_time('mysql');
        $data = [
            'title' => $title,
            'description' => $description,
            'published' => $published,
            'columns_count' => $columns_count,
            'display_mode' => $display_mode,
            'cover_file' => $cover_file,
            'preview_page' => $preview_page,
            'folders' => (string) wp_json_encode($folders, JSON_UNESCAPED_UNICODE),
            'files' => (string) wp_json_encode($files, JSON_UNESCAPED_UNICODE),
            'pdf_titles' => (string) wp_json_encode($pdf_titles, JSON_UNESCAPED_UNICODE),
            'modified' => $now,
        ];

        if ($id > 0 && UAFB_DB::get($id)) {
            $wpdb->update($table, $data, ['id' => $id]);
            $saved_id = $id;
        } else {
            $data['created'] = $now;
            $wpdb->insert($table, $data);
            $saved_id = (int) $wpdb->insert_id;
        }

        if ($saved_id > 0) {
            UAFB_Search::index_catalog($saved_id);
        }

        self::add_notice('success', UAFB_I18n::t('catalog_saved'));
        self::redirect_back();
    }

    private static function handle_delete_catalog(): void
    {
        global $wpdb;
        $id = isset($_POST['catalog_id']) ? max(0, (int) $_POST['catalog_id']) : 0;
        if ($id > 0) {
            $wpdb->delete(UAFB_DB::table_name(), ['id' => $id], ['%d']);
            self::add_notice('success', UAFB_I18n::t('catalog_deleted'));
        }
        self::redirect_back();
    }

    private static function handle_upload_pdfs(): void
    {
        if (empty($_FILES['pdf_files']) || !is_array($_FILES['pdf_files']['name'] ?? null)) {
            self::redirect_back();
        }

        $upload_info = UAFB_DB::upload_dir();
        $target_dir = rtrim((string) ($upload_info['dir'] ?? ''), '/\\');
        if ($target_dir === '' || (!is_dir($target_dir) && !wp_mkdir_p($target_dir))) {
            self::add_notice('error', UAFB_I18n::t('import_folder_failed'));
            self::redirect_back();
        }

        $names = (array) $_FILES['pdf_files']['name'];
        $tmps = (array) $_FILES['pdf_files']['tmp_name'];
        $errors = (array) $_FILES['pdf_files']['error'];
        $uploaded = 0;

        foreach ($names as $idx => $orig_name) {
            if ((int) ($errors[$idx] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }
            $tmp = (string) ($tmps[$idx] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                continue;
            }
            $orig = sanitize_file_name((string) $orig_name);
            if (strtolower(pathinfo($orig, PATHINFO_EXTENSION)) !== 'pdf') {
                continue;
            }
            $checked = wp_check_filetype($orig, ['pdf' => 'application/pdf']);
            if (empty($checked['ext']) || $checked['ext'] !== 'pdf') {
                continue;
            }

            // Verify actual PDF magic header bytes.
            $fh = @fopen($tmp, 'rb');
            $header = $fh ? (string) fread($fh, 5) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($header !== '%PDF-') {
                continue;
            }

            $dest_name = wp_unique_filename($target_dir, $orig);
            $dest_path = $target_dir . '/' . $dest_name;
            if (@move_uploaded_file($tmp, $dest_path)) {
                @chmod($dest_path, 0644);
                $uploaded++;
            }
        }

        self::add_notice($uploaded > 0 ? 'success' : 'warning', UAFB_I18n::t('upload_complete', $uploaded));
        self::redirect_back();
    }

    private static function handle_save_license(): void
    {
        $email = sanitize_email((string) wp_unslash($_POST['license_email'] ?? ''));
        $key = sanitize_text_field((string) wp_unslash($_POST['license_key'] ?? ''));

        if ($email !== '' && !is_email($email)) {
            self::add_notice('error', UAFB_I18n::t('invalid_email'));
            self::redirect_back();
        }

        UAFB_License::save_credentials($email, $key);
        $status = UAFB_License::status(true);
        self::add_notice(
            !empty($status['valid']) ? 'success' : 'info',
            !empty($status['valid']) ? UAFB_I18n::t('pro_active') : UAFB_I18n::t('license_checked')
        );
        self::redirect_back();
    }

    private static function handle_refresh_license(): void
    {
        UAFB_License::clear_cache();
        $status = UAFB_License::status(true);
        self::add_notice(
            !empty($status['valid']) ? 'success' : 'info',
            !empty($status['valid']) ? UAFB_I18n::t('pro_active') : UAFB_I18n::t('pro_not_active')
        );
        self::redirect_back();
    }

    private static function handle_reindex(): void
    {
        $count = UAFB_Search::reindex_all();
        self::add_notice('success', UAFB_I18n::t('reindex_done', $count));
        self::redirect_back();
    }

    public static function render_dashboard(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $notices = self::consume_notices();
        $license = UAFB_License::status();
        $pro = !empty($license['valid']);
        $creds = UAFB_License::credentials();
        $checkout_url = UAFB_License::checkout_url();
        $privat_url = UAFB_License::privat_url();
        $price = UAFB_License::price();

        $catalogs = UAFB_DB::get_all(false);
        $catalog_count = count($catalogs);
        $free_remaining = max(0, self::FREE_MAX_CATALOGS - $catalog_count);

        $edit_id = isset($_GET['edit']) ? max(0, (int) $_GET['edit']) : 0;
        $edit = $edit_id > 0 ? UAFB_DB::get($edit_id) : null;

        $folders = $edit ? self::parse_json_array((string) $edit->folders) : [];
        $files = $edit ? self::parse_json_array((string) $edit->files) : [];
        $pdf_titles = $edit ? self::parse_json_array((string) ($edit->pdf_titles ?? '')) : [];
        $cover_file = $edit ? (string) ($edit->cover_file ?? ($files[0] ?? '')) : '';
        $preview_page = $edit ? max(1, (int) ($edit->preview_page ?? 1)) : 1;
        $published = $edit ? (int) ($edit->published ?? 1) : 1;
        $columns_count = $edit ? min(6, max(2, (int) ($edit->columns_count ?? 3))) : 3;
        $display_mode = $edit && in_array((string) $edit->display_mode, ['grid', 'list', 'magazine'], true)
            ? (string) $edit->display_mode
            : 'grid';

        $available_files = UAFB_DB::scan_site_pdfs();
        $first_preview = $cover_file !== '' ? $cover_file : ($files[0] ?? '');
        $preview_pdf_url = $first_preview !== ''
            ? (UAFB_DB::is_remote_url($first_preview) ? UAFB_DB::admin_proxy_url($first_preview) : UAFB_DB::path_to_url($first_preview))
            : '';

        $total_pdfs = 0;
        $counts_by_id = [];
        foreach ($catalogs as $item) {
            $item_files = self::parse_json_array((string) $item->files);
            $item_folders = self::parse_json_array((string) $item->folders);
            $cnt = UAFB_DB::count_pdfs($item_files, $item_folders);
            $counts_by_id[(int) $item->id] = $cnt;
            $total_pdfs += $cnt;
        }

        $banner_html = UAFB_Project::banner_html();
        $all_projects_url = UAFB_Project::all_projects_url();
        $page_url = admin_url('admin.php?page=' . self::PAGE_SLUG);
        ?>
        <div class="wrap uafb-admin">
            <h1><?php echo esc_html(UAFB_I18n::t('admin_title')); ?></h1>
            <p class="description"><?php echo esc_html(UAFB_I18n::t('version_label', UAFB_VERSION)); ?></p>

            <?php foreach ($notices as $notice): ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?> is-dismissible">
                    <p><?php echo esc_html($notice['message']); ?></p>
                </div>
            <?php endforeach; ?>

            <!-- CSV Export / Import -->
            <div class="uafb-admin-card">
                <h2><?php echo esc_html(UAFB_I18n::t('csv_heading')); ?></h2>
                <div class="uafb-grid-2">
                    <div>
                        <p><?php echo esc_html(UAFB_I18n::t('csv_desc')); ?></p>
                        <form method="post" action="<?php echo esc_url($page_url); ?>">
                            <?php wp_nonce_field('uafb_export_csv'); ?>
                            <input type="hidden" name="uafb_action" value="export_csv">
                            <button type="submit" class="button"><?php echo esc_html(UAFB_I18n::t('csv_export')); ?></button>
                        </form>
                    </div>
                    <form method="post" enctype="multipart/form-data" action="<?php echo esc_url($page_url); ?>">
                        <?php wp_nonce_field('uafb_import_csv'); ?>
                        <input type="hidden" name="uafb_action" value="import_csv">
                        <div class="uafb-field">
                            <label for="uafb-csv-file"><?php echo esc_html(UAFB_I18n::t('csv_import_label')); ?></label>
                            <input id="uafb-csv-file" type="file" name="csv_file" accept=".csv,text/csv" required>
                        </div>
                        <button type="submit" class="button button-primary"><?php echo esc_html(UAFB_I18n::t('csv_import')); ?></button>
                    </form>
                </div>
            </div>

            <!-- License Status (FREE / PRO) -->
            <div class="uafb-status <?php echo $pro ? 'uafb-status-pro' : 'uafb-status-free'; ?>">
                <p>
                    <strong><?php echo esc_html(UAFB_I18n::t('status')); ?>:</strong>
                    <?php echo esc_html($pro ? 'PRO' : UAFB_I18n::t('free_status')); ?>
                </p>
                <?php if (!$pro): ?>
                    <p><?php echo esc_html(UAFB_I18n::t('free_remaining', $free_remaining)); ?></p>
                    <p><?php echo esc_html(UAFB_I18n::t('free_pdf_limit')); ?></p>
                <?php endif; ?>
                <p><?php echo esc_html(UAFB_I18n::t('pdf_count_total', $total_pdfs)); ?></p>

                <div class="uafb-actions-row">
                    <?php if (!$pro && $checkout_url !== ''): ?>
                        <a class="button uafb-btn-accent" href="<?php echo esc_url($checkout_url); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html(UAFB_I18n::t('buy_pro_freemius') . ($price !== '' ? ' · ' . $price : '')); ?>
                        </a>
                    <?php endif; ?>
                    <?php if (!$pro && $privat_url !== ''): ?>
                        <a class="button" href="<?php echo esc_url($privat_url); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html(UAFB_I18n::t('buy_pro_privat')); ?>
                        </a>
                    <?php endif; ?>
                    <?php if (!$pro && $checkout_url === '' && $privat_url === ''): ?>
                        <span><?php echo esc_html(UAFB_I18n::t('payment_unavailable')); ?></span>
                    <?php endif; ?>

                    <form method="post" action="<?php echo esc_url($page_url); ?>" style="display:inline;">
                        <?php wp_nonce_field('uafb_refresh_license'); ?>
                        <input type="hidden" name="uafb_action" value="refresh_license">
                        <button type="submit" class="button"><?php echo esc_html(UAFB_I18n::t('check_pro')); ?></button>
                    </form>
                </div>
            </div>

            <!-- License Credentials -->
            <div class="uafb-admin-card">
                <details>
                    <summary><?php echo esc_html(UAFB_I18n::t('license_settings')); ?></summary>
                    <form method="post" action="<?php echo esc_url($page_url); ?>" style="margin-top:14px;">
                        <?php wp_nonce_field('uafb_save_license'); ?>
                        <input type="hidden" name="uafb_action" value="save_license">
                        <div class="uafb-grid-2">
                            <div class="uafb-field">
                                <label for="uafb-license-email"><?php echo esc_html(UAFB_I18n::t('license_email')); ?></label>
                                <input id="uafb-license-email" type="email" name="license_email" value="<?php echo esc_attr($creds['email']); ?>" autocomplete="email">
                            </div>
                            <div class="uafb-field">
                                <label for="uafb-license-key"><?php echo esc_html(UAFB_I18n::t('license_key')); ?></label>
                                <input id="uafb-license-key" type="password" name="license_key" value="<?php echo esc_attr($creds['key']); ?>" autocomplete="off">
                            </div>
                        </div>
                        <button type="submit" class="button button-primary"><?php echo esc_html(UAFB_I18n::t('save_license')); ?></button>
                    </form>
                </details>
            </div>

            <!-- Create / Edit Catalog Form -->
            <div class="uafb-admin-card">
                <h2><?php echo esc_html($edit ? UAFB_I18n::t('edit_catalog') : UAFB_I18n::t('create_catalog')); ?></h2>
                <form method="post" action="<?php echo esc_url($page_url); ?>">
                    <?php wp_nonce_field('uafb_save_catalog'); ?>
                    <input type="hidden" name="uafb_action" value="save_catalog">
                    <input type="hidden" name="catalog_id" value="<?php echo (int) ($edit->id ?? 0); ?>">
                    <input type="hidden" data-cover-pdf-url value="<?php echo esc_attr($preview_pdf_url); ?>">
                    <input type="hidden" name="pdf_titles_json" data-uafb-titles-json value="<?php echo esc_attr((string) wp_json_encode($pdf_titles, JSON_UNESCAPED_UNICODE)); ?>">

                    <div class="uafb-field">
                        <label for="uafb-title"><?php echo esc_html(UAFB_I18n::t('title')); ?></label>
                        <input id="uafb-title" type="text" name="title" required value="<?php echo esc_attr((string) ($edit->title ?? '')); ?>">
                    </div>

                    <div class="uafb-field">
                        <label for="uafb-description"><?php echo esc_html(UAFB_I18n::t('description')); ?></label>
                        <textarea id="uafb-description" name="description" rows="2"><?php echo esc_textarea((string) ($edit->description ?? '')); ?></textarea>
                    </div>

                    <div class="uafb-field">
                        <label for="uafb-published"><?php echo esc_html(UAFB_I18n::t('published')); ?></label>
                        <select id="uafb-published" name="published">
                            <option value="1" <?php selected($published, 1); ?>><?php echo esc_html(UAFB_I18n::t('published')); ?></option>
                            <option value="0" <?php selected($published, 0); ?>><?php echo esc_html(UAFB_I18n::t('unpublished')); ?></option>
                        </select>
                    </div>

                    <h3><?php echo esc_html(UAFB_I18n::t('layout_heading')); ?></h3>
                    <div class="uafb-grid-3">
                        <div class="uafb-field">
                            <label for="uafb-columns"><?php echo esc_html(UAFB_I18n::t('columns')); ?></label>
                            <select id="uafb-columns" name="columns_count">
                                <?php for ($c = 2; $c <= 6; $c++): ?>
                                    <option value="<?php echo $c; ?>" <?php selected($columns_count, $c); ?>><?php echo $c; ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="uafb-field">
                            <label for="uafb-display-mode"><?php echo esc_html(UAFB_I18n::t('display_mode')); ?></label>
                            <select id="uafb-display-mode" name="display_mode">
                                <option value="grid" <?php selected($display_mode, 'grid'); ?>><?php echo esc_html(UAFB_I18n::t('mode_grid')); ?></option>
                                <option value="list" <?php selected($display_mode, 'list'); ?>><?php echo esc_html(UAFB_I18n::t('mode_list')); ?></option>
                                <option value="magazine" <?php selected($display_mode, 'magazine'); ?>><?php echo esc_html(UAFB_I18n::t('mode_magazine')); ?></option>
                            </select>
                        </div>

                        <div class="uafb-field">
                            <label for="uafb-cover-file"><?php echo esc_html(UAFB_I18n::t('cover_file')); ?></label>
                            <select id="uafb-cover-file" name="cover_file" data-cover-file-select>
                                <option value=""><?php echo esc_html(UAFB_I18n::t('first_pdf_cover')); ?></option>
                                <?php
                                $cover_options = array_values(array_unique(array_merge($files, $available_files)));
                                foreach ($cover_options as $rel):
                                    $url = UAFB_DB::is_remote_url($rel) ? UAFB_DB::admin_proxy_url($rel) : UAFB_DB::path_to_url($rel);
                                    ?>
                                    <option value="<?php echo esc_attr($rel); ?>" data-pdf-url="<?php echo esc_attr($url); ?>" <?php selected($cover_file, $rel); ?>>
                                        <?php echo esc_html($rel); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="uafb-grid-2" style="margin: 12px 0;">
                        <div>
                            <div class="uafb-field">
                                <label for="uafb-preview-page"><?php echo esc_html(UAFB_I18n::t('cover_page')); ?></label>
                                <input id="uafb-preview-page" type="number" name="preview_page" min="1" max="999" value="<?php echo $preview_page; ?>" data-cover-page>
                                <p class="description"><?php echo esc_html(UAFB_I18n::t('cover_page_help')); ?></p>
                            </div>
                            <div class="uafb-actions-row">
                                <button type="button" class="button" data-cover-prev>‹</button>
                                <button type="button" class="button" data-cover-next>›</button>
                                <button type="button" class="button button-primary" data-cover-preview><?php echo esc_html(UAFB_I18n::t('preview_cover')); ?></button>
                            </div>
                        </div>
                        <div class="uafb-cover-box">
                            <canvas data-cover-canvas></canvas>
                            <div class="description" data-cover-status
                                 data-select-label="<?php echo esc_attr(UAFB_I18n::t('cover_preview_no_pdf')); ?>"
                                 data-loading-label="<?php echo esc_attr(UAFB_I18n::t('cover_loading')); ?>"
                                 data-page-label="<?php echo esc_attr(UAFB_I18n::t('page')); ?>"
                                 data-error-label="<?php echo esc_attr(UAFB_I18n::t('cover_load_error')); ?>">
                                <?php echo esc_html(UAFB_I18n::t('cover_preview_hint')); ?>
                            </div>
                        </div>
                    </div>

                    <details open style="margin:12px 0;">
                        <summary><?php echo esc_html(UAFB_I18n::t('advanced_sources')); ?></summary>
                        <div style="margin-top:10px;">
                            <div class="uafb-field">
                                <label for="uafb-folders"><?php echo esc_html(UAFB_I18n::t('folders')); ?></label>
                                <textarea id="uafb-folders" name="folders" rows="2" placeholder="wp-content/uploads/catalogs"><?php echo esc_textarea(implode("\n", $folders)); ?></textarea>
                                <p class="description"><?php echo esc_html(UAFB_I18n::t('folders_help')); ?></p>
                            </div>
                            <div class="uafb-field">
                                <label for="uafb-external-urls"><?php echo esc_html(UAFB_I18n::t('external_urls')); ?></label>
                                <textarea id="uafb-external-urls" name="external_urls" rows="2" placeholder="https://example.com/catalog.pdf"></textarea>
                                <p class="description"><?php echo esc_html(UAFB_I18n::t('external_urls_help')); ?></p>
                            </div>
                            <div class="uafb-field">
                                <label style="font-weight:500;">
                                    <input type="checkbox" name="external_keep_remote" value="1" checked>
                                    <?php echo esc_html(UAFB_I18n::t('external_keep_remote')); ?>
                                </label>
                                <p class="description"><?php echo esc_html(UAFB_I18n::t('external_keep_remote_help')); ?></p>
                            </div>
                        </div>
                    </details>

                    <div class="uafb-actions-row" style="margin:10px 0;">
                        <a class="button" href="<?php echo esc_url($edit ? add_query_arg('edit', (int) $edit->id, $page_url) : $page_url); ?>">
                            <?php echo esc_html(UAFB_I18n::t('rescan_pdfs')); ?>
                        </a>
                        <span class="description"><?php echo esc_html(UAFB_I18n::t('found_pdfs', count($available_files))); ?></span>
                    </div>

                    <details style="margin:12px 0;">
                        <summary><?php echo esc_html(UAFB_I18n::t('manual_files')); ?></summary>
                        <div class="uafb-field" style="margin-top:10px;">
                            <textarea name="manual_files" rows="3" placeholder="wp-content/uploads/catalogs/book.pdf&#10;https://example.com/catalog.pdf"><?php echo esc_textarea(implode("\n", $files)); ?></textarea>
                            <p class="description"><?php echo esc_html(UAFB_I18n::t('manual_files_help')); ?></p>
                        </div>
                    </details>

                    <details open style="margin:12px 0;">
                        <summary><?php echo esc_html(UAFB_I18n::t('select_files')); ?> (<?php echo count($available_files); ?>)</summary>
                        <p class="description">
                            <label><input type="checkbox" data-uafb-select-all> <strong><?php echo esc_html(UAFB_I18n::t('select_all')); ?></strong></label>
                            &nbsp;<?php echo esc_html(UAFB_I18n::t('select_hint')); ?>
                        </p>
                        <div class="uafb-file-scroll">
                            <?php if (!$available_files): ?>
                                <p class="description"><?php echo esc_html(UAFB_I18n::t('no_pdfs')); ?></p>
                            <?php endif; ?>
                            <?php foreach ($available_files as $rel): ?>
                                <label>
                                    <input type="checkbox" name="selected_files[]" value="<?php echo esc_attr($rel); ?>" data-uafb-pdf <?php checked(in_array($rel, $files, true)); ?>>
                                    <?php echo esc_html($rel); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </details>

                    <div class="uafb-field">
                        <label><?php echo esc_html(UAFB_I18n::t('custom_pdf_titles')); ?></label>
                        <p class="description"><?php echo esc_html(UAFB_I18n::t('custom_pdf_titles_help')); ?></p>
                        <div data-uafb-title-rows></div>
                    </div>

                    <div class="uafb-actions-row">
                        <button type="submit" class="button button-primary">
                            <?php echo esc_html($edit ? UAFB_I18n::t('save_changes') : UAFB_I18n::t('create_catalog')); ?>
                        </button>
                        <?php if ($edit): ?>
                            <a class="button" href="<?php echo esc_url($page_url); ?>"><?php echo esc_html(UAFB_I18n::t('cancel')); ?></a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Upload PDF files -->
            <div class="uafb-admin-card">
                <h2><?php echo esc_html(UAFB_I18n::t('upload_pdfs')); ?></h2>
                <form method="post" enctype="multipart/form-data" action="<?php echo esc_url($page_url); ?>" class="uafb-actions-row">
                    <?php wp_nonce_field('uafb_upload_pdfs'); ?>
                    <input type="hidden" name="uafb_action" value="upload_pdfs">
                    <input type="file" name="pdf_files[]" accept=".pdf,application/pdf" multiple required>
                    <button type="submit" class="button button-primary"><?php echo esc_html(UAFB_I18n::t('upload')); ?></button>
                </form>
            </div>

            <!-- Publish Shortcodes & Search Reindex -->
            <div class="uafb-admin-card">
                <p><?php echo esc_html(UAFB_I18n::t('publish_help')); ?></p>
                <form method="post" action="<?php echo esc_url($page_url); ?>" class="uafb-actions-row">
                    <?php wp_nonce_field('uafb_reindex'); ?>
                    <input type="hidden" name="uafb_action" value="reindex">
                    <button type="submit" class="button"><?php echo esc_html(UAFB_I18n::t('reindex_btn')); ?></button>
                    <button type="button" class="button" data-uafb-copy="[uaflipbook_catalogs]" data-copied-label="<?php echo esc_attr(UAFB_I18n::t('copied')); ?>">
                        <?php echo esc_html(UAFB_I18n::t('copy_code')); ?> [uaflipbook_catalogs]
                    </button>
                    <button type="button" class="button" data-uafb-copy="[uaflipbook_search]" data-copied-label="<?php echo esc_attr(UAFB_I18n::t('copied')); ?>">
                        <?php echo esc_html(UAFB_I18n::t('copy_code')); ?> [uaflipbook_search]
                    </button>
                </form>
            </div>

            <!-- Existing Catalogs Table -->
            <div class="uafb-admin-card">
                <h2><?php echo esc_html(UAFB_I18n::t('your_catalogs')); ?></h2>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php echo esc_html(UAFB_I18n::t('title')); ?></th>
                            <th><?php echo esc_html(UAFB_I18n::t('published')); ?></th>
                            <th><?php echo esc_html(UAFB_I18n::t('folders')); ?></th>
                            <th><?php echo esc_html(UAFB_I18n::t('pdf_count')); ?></th>
                            <th><?php echo esc_html(UAFB_I18n::t('created')); ?></th>
                            <th><?php echo esc_html(UAFB_I18n::t('actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$catalogs): ?>
                            <tr>
                                <td colspan="6"><?php echo esc_html(UAFB_I18n::t('no_catalogs')); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($catalogs as $item):
                            $item_id = (int) $item->id;
                            $item_folders = self::parse_json_array((string) $item->folders);
                            $item_pub = (int) ($item->published ?? 1) === 1;
                            $pdf_cnt = $counts_by_id[$item_id] ?? 0;
                            $shortcode = '[uaflipbook id=' . $item_id . ']';
                            ?>
                            <tr>
                                <td><strong><?php echo esc_html((string) $item->title); ?></strong></td>
                                <td>
                                    <span class="<?php echo $item_pub ? 'uafb-badge-pub' : 'uafb-badge-unpub'; ?>">
                                        <?php echo esc_html($item_pub ? UAFB_I18n::t('published') : UAFB_I18n::t('unpublished')); ?>
                                    </span>
                                </td>
                                <td><?php echo esc_html($item_folders ? implode(', ', $item_folders) : '—'); ?></td>
                                <td>
                                    <?php
                                    echo esc_html($pro
                                        ? UAFB_I18n::t('pdf_used_pro', $pdf_cnt)
                                        : UAFB_I18n::t('pdf_remaining', max(0, self::FREE_MAX_PDFS - $pdf_cnt), $pdf_cnt));
                                    ?>
                                </td>
                                <td><?php echo esc_html((string) $item->created); ?></td>
                                <td>
                                    <div class="uafb-actions-row" style="margin-top:0;">
                                        <a class="button button-small" href="<?php echo esc_url(add_query_arg('edit', $item_id, $page_url)); ?>">
                                            <?php echo esc_html(UAFB_I18n::t('edit')); ?>
                                        </a>
                                        <a class="button button-small" href="<?php echo esc_url(UAFB_Frontend::catalog_url($item_id)); ?>" target="_blank" rel="noopener noreferrer">
                                            <?php echo esc_html(UAFB_I18n::t('preview')); ?>
                                        </a>
                                        <button type="button" class="button button-small" data-uafb-copy="<?php echo esc_attr($shortcode); ?>" data-copied-label="<?php echo esc_attr(UAFB_I18n::t('copied')); ?>">
                                            <?php echo esc_html(UAFB_I18n::t('copy_code')); ?>
                                        </button>
                                        <form method="post" action="<?php echo esc_url($page_url); ?>" data-uafb-confirm="<?php echo esc_attr(UAFB_I18n::t('delete_confirm')); ?>" style="display:inline;">
                                            <?php wp_nonce_field('uafb_delete_catalog'); ?>
                                            <input type="hidden" name="uafb_action" value="delete_catalog">
                                            <input type="hidden" name="catalog_id" value="<?php echo $item_id; ?>">
                                            <button type="submit" class="button button-small button-link-delete">
                                                <?php echo esc_html(UAFB_I18n::t('delete')); ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- UA Project Manager Footer Ad -->
            <div class="uafb-footer-ad-admin">
                <a href="<?php echo esc_url($all_projects_url); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html(UAFB_I18n::t('more_tools')); ?>
                </a>
                <?php if ($banner_html !== ''): ?>
                    <div><?php echo $banner_html; // Already sanitized via wp_kses in UAFB_Project::banner_html(). ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}
