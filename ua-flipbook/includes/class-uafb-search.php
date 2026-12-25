<?php
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

/**
 * Full-text PDF search indexer using bundled smalot/pdfparser.
 */
final class UAFB_Search
{
    private const MAX_PDF_BYTES = 16777216; // 16 MB per PDF safety limit for indexing.
    private const MAX_INDEX_CHARS = 180000;

    public static function index_catalog(int $catalog_id): bool
    {
        $catalog = UAFB_DB::get($catalog_id);
        if (!$catalog) {
            return false;
        }

        $autoload = UAFB_PLUGIN_DIR . 'vendor/autoload.php';
        if (!is_file($autoload)) {
            return false;
        }
        require_once $autoload;

        $files = json_decode((string) $catalog->files, true) ?: [];
        $folders = json_decode((string) ($catalog->folders ?? ''), true) ?: [];
        $titles = json_decode((string) ($catalog->pdf_titles ?? ''), true) ?: [];
        $pdfs = array_slice(UAFB_DB::collect_pdfs($files, $folders, $titles), 0, 200);

        $config = new Config();
        $config->setDecodeMemoryLimit(64 * 1024 * 1024);
        $parser = new Parser([], $config);

        $chunks = [];
        $total = 0;
        foreach ($pdfs as $pdf) {
            $temp_file = '';
            $real = '';
            try {
                if (!empty($pdf['remote'])) {
                    $fetched = UAFB_DB::fetch_remote_pdf_temp((string) $pdf['path'], self::MAX_PDF_BYTES);
                    $temp_file = (string) $fetched['path'];
                    $real = $temp_file;
                } else {
                    $real = UAFB_DB::resolve_safe_pdf((string) $pdf['path']);
                    if ($real === '' || (int) filesize($real) > self::MAX_PDF_BYTES) {
                        continue;
                    }
                }
                $doc = $parser->parseFile($real);
                $text = trim((string) preg_replace('/\s+/u', ' ', (string) $doc->getText()));
                if ($text === '') {
                    continue;
                }
                $chunks[] = $pdf['title'] . '. ' . $text;
                $total += mb_strlen($text);
                if ($total >= self::MAX_INDEX_CHARS) {
                    break;
                }
            } catch (\Throwable $e) {
                // Skip unreachable, oversized, encrypted or malformed PDFs without aborting the catalog index.
            } finally {
                if ($temp_file !== '' && is_file($temp_file)) {
                    @unlink($temp_file);
                }
            }
        }

        $combined = mb_substr(implode("\n", $chunks), 0, self::MAX_INDEX_CHARS);

        global $wpdb;
        $wpdb->update(
            UAFB_DB::table_name(),
            ['indexed_text' => $combined],
            ['id' => $catalog_id],
            ['%s'],
            ['%d']
        );
        return true;
    }

    public static function reindex_all(): int
    {
        $catalogs = UAFB_DB::get_all(false);
        $count = 0;
        foreach ($catalogs as $cat) {
            if (self::index_catalog((int) $cat->id)) {
                $count++;
            }
        }
        return $count;
    }

    public static function search(string $query, int $limit = 20): array
    {
        global $wpdb;
        $q = trim($query);
        if ($q === '' || mb_strlen($q) < 2) {
            return [];
        }
        $table = UAFB_DB::table_name();
        $like = '%' . $wpdb->esc_like($q) . '%';
        $sql = $wpdb->prepare(
            "SELECT id, title, description, indexed_text FROM {$table}
             WHERE published = 1
               AND (title LIKE %s OR description LIKE %s OR indexed_text LIKE %s)
             ORDER BY title ASC
             LIMIT %d",
            $like,
            $like,
            $like,
            $limit
        );
        $rows = (array) $wpdb->get_results($sql);

        $results = [];
        foreach ($rows as $row) {
            $snippet = '';
            $source = (string) ($row->indexed_text ?? '');
            if ($source !== '') {
                $pos = mb_stripos($source, $q);
                if ($pos !== false) {
                    $start = max(0, $pos - 90);
                    $snippet = trim(mb_substr($source, $start, 240));
                    if ($start > 0) {
                        $snippet = '…' . $snippet;
                    }
                    if ($start + 240 < mb_strlen($source)) {
                        $snippet .= '…';
                    }
                }
            }
            if ($snippet === '') {
                $snippet = wp_trim_words(wp_strip_all_tags((string) $row->description), 28);
            }
            $results[] = [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'snippet' => $snippet,
                'url' => UAFB_Frontend::catalog_url((int) $row->id),
            ];
        }
        return $results;
    }
}
