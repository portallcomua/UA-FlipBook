<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

final class UAFB_Frontend
{
    public static function init(): void
    {
        add_action('init', [self::class, 'register_rewrite']);
        add_filter('query_vars', [self::class, 'register_query_vars']);
        add_action('template_redirect', [self::class, 'maybe_stream_remote_proxy'], 5);
        add_action('template_redirect', [self::class, 'maybe_render_standalone_reader']);
        add_filter('script_loader_tag', [self::class, 'add_module_type'], 10, 3);
        add_shortcode('uaflipbook_catalogs', [self::class, 'shortcode_catalogs']);
        add_shortcode('uaflipbook', [self::class, 'shortcode_catalog']);
        add_shortcode('uaflipbook_search', [self::class, 'shortcode_search']);
        add_action('loop_end', [self::class, 'maybe_append_wp_search_results']);
    }

    public static function register_rewrite(): void
    {
        add_rewrite_rule('^uaflipbook/([0-9]+)/?$', 'index.php?uaflipbook_view=catalog&uaflipbook_id=$matches[1]', 'top');
    }

    public static function register_query_vars(array $vars): array
    {
        $vars[] = 'uaflipbook_view';
        $vars[] = 'uaflipbook_id';
        $vars[] = 'uafb_embed';
        $vars[] = 'uaflipbook_proxy';
        $vars[] = 'uafb_id';
        $vars[] = 'uafb_idx';
        return $vars;
    }

    public static function catalog_url(int $id, bool $embed = false): string
    {
        $args = [
            'uaflipbook_view' => 'catalog',
            'uaflipbook_id' => $id,
        ];
        if ($embed) {
            $args['uafb_embed'] = '1';
        }
        return add_query_arg($args, home_url('/'));
    }

    public static function add_module_type(string $tag, string $handle, string $src): string
    {
        if (in_array($handle, ['uafb-viewer-js', 'uafb-covers-js', 'uafb-cover-picker-js'], true)) {
            return '<script type="module" defer src="' . esc_url($src) . '" id="' . esc_attr($handle) . '-js"></script>' . "\n";
        }
        return $tag;
    }

    public static function enqueue_assets(bool $with_covers = false, bool $with_viewer = false): void
    {
        $css_ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/css/flipbook.css') ?: UAFB_VERSION);
        wp_enqueue_style('uafb-flipbook', UAFB_PLUGIN_URL . 'assets/css/flipbook.css', [], $css_ver);

        if ($with_covers) {
            $ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/js/catalog-covers.js') ?: UAFB_VERSION);
            wp_enqueue_script('uafb-covers-js', UAFB_PLUGIN_URL . 'assets/js/catalog-covers.js', [], $ver, true);
        }
        if ($with_viewer) {
            $ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/js/flipbook.js') ?: UAFB_VERSION);
            wp_enqueue_script('uafb-viewer-js', UAFB_PLUGIN_URL . 'assets/js/flipbook.js', [], $ver, true);
        }
    }

    public static function render_footer_ad(): string
    {
        $banner = UAFB_Project::banner_html();
        $url = UAFB_Project::all_projects_url();
        ob_start();
        ?>
        <footer class="uafb-footer-ad">
            <?php if ($banner !== ''): ?>
                <?php echo $banner; // Sanitized via wp_kses in UAFB_Project::banner_html(). ?>
            <?php else: ?>
                <a href="<?php echo esc_url($url); ?>" rel="noopener noreferrer" target="_blank">
                    <?php echo esc_html(UAFB_I18n::t('more_tools')); ?>
                </a>
            <?php endif; ?>
        </footer>
        <?php
        return (string) ob_get_clean();
    }

    public static function maybe_stream_remote_proxy(): void
    {
        if (empty($_GET['uaflipbook_proxy']) && get_query_var('uaflipbook_proxy') !== '1') {
            return;
        }
        $id = isset($_GET['uafb_id']) ? max(0, (int) $_GET['uafb_id']) : max(0, (int) get_query_var('uafb_id'));
        $idx = isset($_GET['uafb_idx']) ? max(0, (int) $_GET['uafb_idx']) : max(0, (int) get_query_var('uafb_idx'));
        $catalog = UAFB_DB::get($id);
        if (!$catalog || (int) $catalog->published !== 1) {
            status_header(404);
            exit('Catalog not found.');
        }
        $files = json_decode((string) $catalog->files, true) ?: [];
        $folders = json_decode((string) ($catalog->folders ?? ''), true) ?: [];
        $titles = json_decode((string) ($catalog->pdf_titles ?? ''), true) ?: [];
        $cover_file = trim((string) ($catalog->cover_file ?? ''));
        $preview_page = max(1, (int) ($catalog->preview_page ?? 1));
        $pdfs = UAFB_DB::collect_pdfs($files, $folders, $titles, $cover_file, $preview_page, 0);
        $entry = $pdfs[$idx] ?? null;
        if (!$entry || empty($entry['remote']) || empty($entry['path'])) {
            status_header(404);
            exit('PDF not found.');
        }
        UAFB_DB::stream_remote_pdf((string) $entry['path'], true);
    }

    public static function maybe_render_standalone_reader(): void
    {
        $view = (string) get_query_var('uaflipbook_view');
        if ($view !== 'catalog') {
            return;
        }
        $id = max(0, (int) get_query_var('uaflipbook_id'));
        $catalog = UAFB_DB::get($id);
        if (!$catalog || (int) $catalog->published !== 1) {
            status_header(404);
            wp_die(esc_html(UAFB_I18n::t('catalog_not_found')), esc_html(UAFB_I18n::t('catalog_not_found')), ['response' => 404]);
        }

        $embed = get_query_var('uafb_embed') === '1';
        $css_ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/css/flipbook.css') ?: UAFB_VERSION);
        $js_ver = (string) (@filemtime(UAFB_PLUGIN_DIR . 'assets/js/flipbook.js') ?: UAFB_VERSION);
        $markup = self::render_catalog_reader($catalog, !$embed);

        header('Content-Type: text/html; charset=UTF-8');
        ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html((string) $catalog->title); ?> — <?php bloginfo('name'); ?></title>
    <?php if (trim((string) $catalog->description) !== ''): ?>
        <meta name="description" content="<?php echo esc_attr(wp_strip_all_tags((string) $catalog->description)); ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?php echo esc_url(UAFB_PLUGIN_URL . 'assets/css/flipbook.css?ver=' . $css_ver); ?>">
</head>
<body style="margin:0;background:<?php echo $embed ? '#0f172a' : '#f8fafc'; ?>;">
    <?php echo $markup; ?>
    <script type="module" defer src="<?php echo esc_url(UAFB_PLUGIN_URL . 'assets/js/flipbook.js?ver=' . $js_ver); ?>"></script>
</body>
</html>
        <?php
        exit;
    }

    public static function render_catalog_reader(object $catalog, bool $show_back_link = false): string
    {
        $files = json_decode((string) $catalog->files, true) ?: [];
        $folders = json_decode((string) ($catalog->folders ?? ''), true) ?: [];
        $titles = json_decode((string) ($catalog->pdf_titles ?? ''), true) ?: [];
        $cover_file = trim((string) ($catalog->cover_file ?? ''));
        $preview_page = max(1, (int) ($catalog->preview_page ?? 1));

        $pdfs = UAFB_DB::collect_pdfs($files, $folders, $titles, $cover_file, $preview_page, (int) $catalog->id);
        if (!UAFB_License::is_pro()) {
            $pdfs = array_slice($pdfs, 0, 10);
        }
        $primary = $pdfs[0] ?? null;
        $pdf_json = wp_json_encode($pdfs, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

        ob_start();
        ?>
        <div class="uaflipbook-catalog uafb-direct-reader" data-uaflipbook
             data-auto-open="<?php echo $primary ? '1' : '0'; ?>"
             data-pages-label="<?php echo esc_attr(UAFB_I18n::t('pages')); ?>"
             data-pdf-label="<?php echo esc_attr(UAFB_I18n::t('pdf_label')); ?>"
             data-pdf-error="<?php echo esc_attr(UAFB_I18n::t('pdf_load_error')); ?>"
             data-loading-label="<?php echo esc_attr(UAFB_I18n::t('loading')); ?>"
             data-page-label="<?php echo esc_attr(UAFB_I18n::t('page')); ?>">
            <?php if ($show_back_link): ?>
                <a class="uafb-back-link" href="<?php echo esc_url(wp_get_referer() ?: home_url('/')); ?>">
                    <?php echo esc_html(UAFB_I18n::t('back_to_catalogs')); ?>
                </a>
            <?php endif; ?>
            <header class="uafb-heading">
                <div>
                    <h1><?php echo esc_html((string) $catalog->title); ?></h1>
                    <?php if (trim((string) $catalog->description) !== ''): ?>
                        <p><?php echo nl2br(esc_html((string) $catalog->description)); ?></p>
                    <?php endif; ?>
                </div>
            </header>
            <div data-grid hidden></div>
            <script type="application/json" data-pdfs><?php echo $pdf_json; ?></script>
            <div class="uafb-reader-fallback" data-reader-fallback <?php echo $primary ? '' : 'hidden'; ?>>
                <?php if ($primary): ?>
                    <p><?php echo esc_html(UAFB_I18n::t('reader_fallback')); ?></p>
                    <a href="<?php echo esc_url((string) $primary['url']); ?>" target="_blank" rel="noopener">
                        <?php echo esc_html((string) $primary['title']); ?>
                    </a>
                <?php else: ?>
                    <p><?php echo esc_html(UAFB_I18n::t('no_pdf_available')); ?></p>
                <?php endif; ?>
            </div>
            <div class="uafb-viewer" data-viewer hidden role="dialog" aria-modal="true" aria-label="<?php echo esc_attr(UAFB_I18n::t('reader_label')); ?>">
                <div class="uafb-toolbar">
                    <strong data-book-title></strong>
                    <button type="button" data-zoom-out aria-label="<?php echo esc_attr(UAFB_I18n::t('zoom_out')); ?>">−</button>
                    <button type="button" data-zoom-in aria-label="<?php echo esc_attr(UAFB_I18n::t('zoom_in')); ?>">+</button>
                    <span data-page-count></span>
                    <a class="uafb-download" data-download-pdf href="#" download hidden><?php echo esc_html(UAFB_I18n::t('download_pdf')); ?></a>
                    <button type="button" data-fullscreen aria-label="<?php echo esc_attr(UAFB_I18n::t('fullscreen')); ?>">⛶</button>
                    <button type="button" data-close aria-label="<?php echo esc_attr(UAFB_I18n::t('close')); ?>">×</button>
                </div>
                <div class="uafb-stage">
                    <button type="button" data-prev aria-label="<?php echo esc_attr(UAFB_I18n::t('previous')); ?>">‹</button>
                    <div class="uafb-book-host" data-book-host></div>
                    <button type="button" data-next aria-label="<?php echo esc_attr(UAFB_I18n::t('next')); ?>">›</button>
                </div>
                <p class="uafb-book-loading" data-book-loading><?php echo esc_html(UAFB_I18n::t('loading')); ?></p>
                <p class="uafb-error" data-viewer-error role="alert" hidden></p>
                <div class="uafb-bottom">
                    <span data-page-label><?php echo esc_html(UAFB_I18n::t('page')); ?> 1</span>
                    <input type="range" min="1" value="1" data-page-range aria-label="<?php echo esc_attr(UAFB_I18n::t('page')); ?>">
                </div>
            </div>
        </div>
        <?php
        $seo_text = trim((string) ($catalog->indexed_text ?? ''));
        if ($seo_text !== ''):
            ?>
            <details class="uafb-seo-text">
                <summary><?php echo esc_html(UAFB_I18n::t('seo_text_heading')); ?></summary>
                <div class="uafb-seo-text-body"><?php echo esc_html($seo_text); ?></div>
            </details>
        <?php endif; ?>
        <?php echo self::render_footer_ad(); ?>
        <?php
        return (string) ob_get_clean();
    }

    public static function shortcode_catalogs($atts): string
    {
        $atts = shortcode_atts(['columns' => '3'], (array) $atts);
        $columns = max(2, min(6, (int) $atts['columns']));
        $items = UAFB_DB::get_all(true);
        if (!UAFB_License::is_pro()) {
            $items = array_slice($items, 0, 2);
        }

        self::enqueue_assets(true, false);

        ob_start();
        ?>
        <div class="uaflipbook-catalog uafb-category-list">
            <header class="uafb-heading">
                <h1><?php echo esc_html(UAFB_I18n::t('all_catalogs')); ?></h1>
            </header>
            <div class="uafb-category-grid" style="--uafb-columns:<?php echo (int) $columns; ?>;">
                <?php foreach ($items as $item): ?>
                    <?php
                    $files = json_decode((string) $item->files, true) ?: [];
                    $folders = json_decode((string) ($item->folders ?? ''), true) ?: [];
                    $cover_file = trim((string) ($item->cover_file ?? ''));
                    $preview_page = max(1, (int) ($item->preview_page ?? 1));
                    $pdfs = UAFB_DB::collect_pdfs($files, $folders, [], $cover_file, $preview_page, (int) $item->id);
                    $preview_url = $pdfs[0]['url'] ?? '';
                    $url = self::catalog_url((int) $item->id);
                    ?>
                    <article class="uafb-category-card">
                        <a class="uafb-category-link" href="<?php echo esc_url($url); ?>" aria-label="<?php echo esc_attr((string) $item->title); ?>">
                            <div class="uafb-category-cover">
                                <?php if ($preview_url !== ''): ?>
                                    <canvas data-cover-url="<?php echo esc_url((string) $preview_url); ?>"
                                            data-cover-page="<?php echo (int) $preview_page; ?>"
                                            data-cover-error="<?php echo esc_attr(UAFB_I18n::t('cover_error')); ?>"
                                            data-cover-load-error="<?php echo esc_attr(UAFB_I18n::t('cover_load_error')); ?>"
                                            aria-label="<?php echo esc_attr((string) $item->title); ?>"></canvas>
                                <?php else: ?>
                                    <span aria-hidden="true">PDF</span>
                                <?php endif; ?>
                            </div>
                            <h2><?php echo esc_html((string) $item->title); ?></h2>
                        </a>
                        <?php if (trim((string) $item->description) !== ''): ?>
                            <p><?php echo esc_html((string) $item->description); ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <?php if (!$items): ?>
                    <p><?php echo esc_html(UAFB_I18n::t('no_catalogs')); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php echo self::render_footer_ad(); ?>
        <?php
        return (string) ob_get_clean();
    }

    public static function shortcode_catalog($atts): string
    {
        $atts = shortcode_atts(['id' => '0', 'mode' => 'iframe'], (array) $atts);
        $id = max(0, (int) $atts['id']);
        $catalog = UAFB_DB::get($id);
        if (!$catalog || (int) $catalog->published !== 1) {
            return '<p class="uafb-reader-fallback">' . esc_html(UAFB_I18n::t('catalog_not_found')) . '</p>';
        }

        if ($atts['mode'] === 'inline') {
            self::enqueue_assets(false, true);
            return self::render_catalog_reader($catalog, false);
        }

        $src = self::catalog_url($id, true);
        return '<div class="uaflipbook-embed" style="width:100%;max-width:100%;margin:1.5rem 0;">'
            . '<iframe class="uafb-embed-frame" src="' . esc_url($src) . '" title="' . esc_attr((string) $catalog->title) . '" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>'
            . '</div>';
    }

    public static function shortcode_search(): string
    {
        self::enqueue_assets(false, false);
        $query = isset($_GET['uafb_q']) ? sanitize_text_field(wp_unslash((string) $_GET['uafb_q'])) : '';
        $hits = $query !== '' ? UAFB_Search::search($query) : [];

        ob_start();
        ?>
        <section class="uafb-search-results">
            <h3><?php echo esc_html(UAFB_I18n::t('search_title')); ?></h3>
            <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
                <input type="search" name="uafb_q" value="<?php echo esc_attr($query); ?>" placeholder="<?php echo esc_attr(UAFB_I18n::t('search_placeholder')); ?>" style="flex:1;min-width:200px;padding:8px 12px;border:1px solid #cbd5e1;border-radius:8px;">
                <button type="submit" style="padding:8px 18px;border:0;border-radius:8px;background:#4338ca;color:#fff;font-weight:700;cursor:pointer;">
                    <?php echo esc_html(UAFB_I18n::t('search_button')); ?>
                </button>
            </form>
            <?php if ($query !== ''): ?>
                <?php if ($hits): ?>
                    <?php foreach ($hits as $hit): ?>
                        <div class="uafb-search-hit">
                            <a href="<?php echo esc_url((string) $hit['url']); ?>"><?php echo esc_html((string) $hit['title']); ?></a>
                            <?php if ($hit['snippet'] !== ''): ?>
                                <p><?php echo esc_html((string) $hit['snippet']); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p><?php echo esc_html(UAFB_I18n::t('search_no_results')); ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    public static function maybe_append_wp_search_results($query): void
    {
        if (is_admin() || !($query instanceof \WP_Query) || !$query->is_main_query() || !$query->is_search()) {
            return;
        }
        $term = trim((string) $query->get('s'));
        if ($term === '') {
            return;
        }
        $hits = UAFB_Search::search($term, 10);
        if (!$hits) {
            return;
        }
        self::enqueue_assets(false, false);
        echo '<section class="uafb-search-results">';
        echo '<h3>' . esc_html(UAFB_I18n::t('search_title')) . '</h3>';
        foreach ($hits as $hit) {
            echo '<div class="uafb-search-hit">';
            echo '<a href="' . esc_url((string) $hit['url']) . '">' . esc_html((string) $hit['title']) . '</a>';
            if ($hit['snippet'] !== '') {
                echo '<p>' . esc_html((string) $hit['snippet']) . '</p>';
            }
            echo '</div>';
        }
        echo '</section>';
    }
}
