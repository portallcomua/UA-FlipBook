=== UA FlipBook ===
Contributors: portallcomua
Tags: pdf, flipbook, pdf-catalog, document-viewer, pdf-reader
Requires at least: 6.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create PDF catalogs from files on your WordPress site and display them in a responsive page-turn reader.

== Description ==

UA FlipBook scans PDF files, groups them into catalogs and displays responsive previews with a PDF reader.

Features:
* Scan folders and select individual PDF files.
* Create catalogs automatically from folders.
* Edit catalog names, descriptions and document titles.
* Add external PDF HTTPS URLs in bulk, one URL per line, without copying the files to WordPress hosting.
* Read external PDFs through a signed same-origin HTTP Range proxy; remote hosts do not need browser CORS support.
* Extract and index text from external PDFs using temporary files that are deleted after processing.
* Choose a cover PDF and preview page.
* Display catalogs in Cards, Magazine or List layouts.
* Set 2–6 columns.
* Read PDFs with page navigation, touch gestures, keyboard controls, zoom and fullscreen.
* Download the original PDF.
* Remember the last reading page in the visitor's browser.
* Import and export catalog data as CSV.
* Index extracted PDF text as public WordPress documents for WordPress search and search engines.
* Optional PRO limits are managed through UA Project Manager / PayBox.

Free version: up to 2 catalogs and 10 PDFs per catalog. PRO removes these limits.

The PayBox service slug is <code>ua-flipbook</code>. Configure the matching service and project in UA Project Manager to enable PRO checkout, Privat Envelope payments, domain whitelist activation and footer advertising.

== Installation ==

1. Upload the <code>ua-flipbook</code> folder to `/wp-content/plugins/` or install the ZIP through Plugins → Add New → Upload Plugin.
2. Activate UA FlipBook.
3. Open UA FlipBook in the WordPress admin menu.
4. Create a catalog, choose folders or PDF files, and save.
5. Add <code>[ua_flipbook]</code> to a page. Use <code>[ua_flipbook id="3"]</code> to display one catalog.

== Frequently Asked Questions ==

= Does deleting a catalog delete the original PDFs? =

No. Deleting a catalog removes its catalog record and search-index entries. Original PDF files remain on the server.

= Can I import PDFs from another server? =

Yes. Add one public HTTPS PDF URL per line. The original PDF stays on its remote server; the reader uses a signed proxy and indexing uses temporary files only. Private-network addresses and files larger than 50 MB are rejected. Text-based PDFs are indexed; scanned image-only PDFs require OCR.

= Does the plugin include the Freemius SDK? =

No. Checkout, license status and domain whitelist checks are handled by UA Project Manager / PayBox.

= How do updates work? =

The plugin checks GitHub Releases through the standard WordPress plugin update mechanism. A published release must include the installable <code>ua-flipbook.zip</code> asset.

= What external services are used? =

* UA Project Manager / PayBox at uaserver.pp.ua: checks the service status using the site domain and, if supplied, the purchaser email or legacy license key; retrieves checkout configuration; and handles Privat Envelope payment requests. A Privat request sends the purchaser identity, optional email and the required confirmation response to PayBox.
* UA Project Manager advertising endpoint at uaserver.pp.ua: retrieves the optional footer advertisement for the <code>ua-flipbook</code> project.
* GitHub API: checks the public UA-FlipBook repository for the latest release and update package.
* For external PDFs, the plugin requests the administrator-provided HTTPS URL through a secure proxy and downloads temporary copies only for text extraction; it does not save external PDF files to WordPress uploads.

No payment credentials or Freemius SDK are embedded in this plugin.

== Changelog ==

= 1.0.2 =
* Keep external PDFs on their original servers; add a signed same-origin range proxy.
* Queue full-text extraction from temporary external PDF downloads.
* Add bulk external URL input and preserve custom titles.
* Initial WordPress implementation of UA FlipBook.
* PDF catalogs, scanning, CSV import/export and responsive reader.
* PayBox license, checkout and Privat Envelope integration.
* GitHub Releases updater and Ukrainian translation.
