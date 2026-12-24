# UA FlipBook for WordPress

WordPress PDF catalog manager and responsive flipbook reader.

Development branch: feature/wordpress-flipbook-v1

## Features

- Recursive scan of PDF files in selected folders below the WordPress root.
- Upload multiple PDFs directly into the WordPress Media Library, scan the site-wide PDF collection, select individual files and combine several folders/files into one catalog.
- Interactive PDF cover preview with page selection while editing a catalog.
- One-click catalog creation from folders containing PDFs.
- Editable catalog title/description and per-document display titles.
- Import external HTTPS PDFs into the local WordPress uploads directory when saving a catalog, following the Joomla component's behavior. Redirects are validated and limited; private/reserved hosts and non-PDF responses are rejected.
- Previously saved external URLs are migrated to local storage automatically after updating the plugin, avoiding browser CORS failures.
- Imported external PDFs and local PDFs use the same cover preview, page-flip reader, download and text-indexing pipeline.
- Select a PDF cover and preview page.
- 2–6 columns and Cards, Magazine or List layouts.
- Responsive PDF reader with page navigation, keyboard arrows, touch swipe, zoom, fullscreen and direct download.
- Save last reading page in the visitor's browser.
- CSV catalog import and export.
- WordPress public document post type for native search and Google discovery; PDF text is extracted using the bundled PDF parser when available.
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
