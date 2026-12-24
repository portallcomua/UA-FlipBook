# UA FlipBook for WordPress

WordPress PDF catalog manager and responsive flipbook reader.

Development branch: feature/wordpress-flipbook-v1

## Features

- Recursive scan of PDF files in selected folders below the WordPress root.
- Upload multiple PDFs directly into the WordPress Media Library, scan the site-wide PDF collection, select individual files and combine several folders/files into one catalog.
- Interactive PDF cover preview with page selection while editing a catalog.
- One-click catalog creation from folders containing PDFs.
- Editable catalog title/description and per-document display titles.
- Add external HTTPS PDF URLs one per line, including large lists (for example, 300 books); custom titles can be entered for each URL.
- External PDFs stay on their original servers. A signed same-origin proxy handles reader requests and HTTP byte ranges, so the remote host does not need browser CORS headers.
- External PDF files are fetched only into temporary system files for text extraction; temporary files are removed after processing and are never copied into WordPress uploads or the Media Library.
- External PDF full-text indexing is queued through WP-Cron and publishes extracted text in the public `uafb_document` post type for WordPress search and search-engine discovery. Text-based PDFs are supported; image-only scans need OCR, which is not included.
- Select a PDF cover and preview page.
- 2–6 columns and Cards, Magazine or List layouts.
- Responsive PDF reader with page navigation, keyboard arrows, touch swipe, zoom, fullscreen and direct download.
- Save last reading page in the visitor's browser.
- CSV catalog import and export.
- WordPress public document post type for native search and search-engine discovery; text is extracted from local and remote PDFs using the bundled PDF parser.
- Free/PRO status and domain whitelist check through the UA Project Manager / PayBox public `/upb/v1/status` endpoint; no separate license settings screen.
- Admin plan summary with catalog usage, remaining Free quota and a purchase link loaded from the configured UA Project Manager service.
- PayBox-hosted checkout link plus Privat Envelope request flow (identity/domain, optional Crimea confirmation, payment instructions and activation request). No Freemius SDK is embedded.
- UA Project Manager footer advertisement.
- GitHub Releases updater.
- Translation-ready Ukrainian and English text domain.

## Shortcodes

- [ua_flipbook] — all published catalogs.
- [ua_flipbook id="3"] — one catalog.
- [ua_flipbook id="3" columns="4"] — one catalog with a column override.

## Free and PRO

Free: 2 catalogs and 10 PDFs per catalog.
PRO: unlimited catalogs and PDFs, verified through UA Project Manager / PayBox.

The PayBox service slug is `ua-flipbook`; the matching UAPM project slug must also be `ua-flipbook` for footer ads and payment requests. Configure the service, payment mode, whitelist and checkout in UA Project Manager before testing PRO. The plugin uses PayBox endpoints; it does not embed Freemius SDK or payment credentials.

## File safety

Folder paths are relative to the WordPress root. Path traversal, symlinks and paths outside the installation are rejected. Core and private build folders are excluded from scanning. Removing a catalog never removes the physical PDF files.

## Packaging

GitHub Actions builds an installable ZIP on manual workflow dispatch. The package includes Composer dependencies and a local PDF.js runtime. Publishing a GitHub Release is a separate explicit workflow input.

## Shortcodes

- `[ua_flipbook_catalogs]` or `[ua_flipbook]`: show all published catalogs with the same cover-preview cards as the Joomla component.
- `[ua_flipbook id="1"]`: embed one catalog and automatically open its selected PDF in the full-screen StPageFlip reader.
