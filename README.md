# UA FlipBook for WordPress

WordPress PDF catalog manager and responsive flipbook reader.

Development branch: feature/wordpress-flipbook-v1

## Features

- Recursive scan of PDF files in selected folders below the WordPress root.
- Select individual PDF files and combine several folders/files into one catalog.
- One-click catalog creation from folders containing PDFs.
- Editable catalog title/description and per-document display titles.
- Import remote PDFs from HTTPS URLs with DNS/IP validation, redirect blocking and a 50 MB limit.
- Select a PDF cover and preview page.
- 2–6 columns and Cards, Magazine or List layouts.
- Responsive PDF reader with page navigation, keyboard arrows, touch swipe, zoom, fullscreen and direct download.
- Save last reading page in the visitor's browser.
- CSV catalog import and export.
- WordPress public document post type for native search and Google discovery; PDF text is extracted using the bundled PDF parser when available.
- UA Project Manager / PayBox license status and domain whitelist check. No Freemius SDK.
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

The WordPress service slug is ua-flipbook. The service must be configured in UA Project Manager before PRO checkout and whitelist activation can work.

## File safety

Folder paths are relative to the WordPress root. Path traversal, symlinks and paths outside the installation are rejected. Core and private build folders are excluded from scanning. Removing a catalog never removes the physical PDF files.

## Packaging

GitHub Actions builds an installable ZIP on manual workflow dispatch. The package includes Composer dependencies and a local PDF.js runtime. Publishing a GitHub Release is a separate explicit workflow input.
