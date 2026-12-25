import { loadPdfDocument, loadPdfLibrary } from './pdf-loader.js';

(() => {
    'use strict';

    const roots = Array.from(document.querySelectorAll('[data-uaflipbook]'));
    if (!roots.length) return;

    let flipLibPromise = null;
    const loadPageFlipLibrary = () => {
        if (flipLibPromise) return flipLibPromise;
        flipLibPromise = new Promise((resolve, reject) => {
            if (window.St?.PageFlip) {
                resolve(window.St.PageFlip);
                return;
            }
            const script = document.createElement('script');
            script.src = new URL('../vendor/pageflip/page-flip.browser.js', import.meta.url).href;
            script.async = true;
            script.onload = () => {
                if (window.St?.PageFlip) {
                    resolve(window.St.PageFlip);
                } else {
                    reject(new Error('PageFlip engine unavailable'));
                }
            };
            script.onerror = () => reject(new Error('PageFlip engine failed to load'));
            document.head.append(script);
        });
        return flipLibPromise;
    };

    const initRoot = (root) => {
        let docs = [];
        try {
            docs = JSON.parse(root.querySelector('[data-pdfs]')?.textContent || '[]');
        } catch (err) {
            console.error('UA FlipBook: invalid PDF list', err);
            return;
        }

        const grid = root.querySelector('[data-grid]');
        const viewer = root.querySelector('[data-viewer]');
        if (!viewer) return;

        const host = viewer.querySelector('[data-book-host]');
        const errorBox = viewer.querySelector('[data-viewer-error]');
        const fallback = root.querySelector('[data-reader-fallback]');
        const loading = viewer.querySelector('[data-book-loading]');
        const range = viewer.querySelector('[data-page-range]');
        const pageLabel = viewer.querySelector('[data-page-label]');
        const pageCount = viewer.querySelector('[data-page-count]');
        const titleEl = viewer.querySelector('[data-book-title]');
        const downloadBtn = viewer.querySelector('[data-download-pdf]');

        let pdf = null;
        let pageFlip = null;
        let currentDoc = null;
        let zoom = 1;
        let renderToken = 0;
        let pages = [];
        let renderJobs = new Map();
        let fallbackIndex = 0;

        const label = (key, fallbackText) => root.dataset[key] || fallbackText;

        const showError = (message) => {
            if (!errorBox) return;
            errorBox.textContent = message;
            errorBox.hidden = false;
        };

        const clearError = () => {
            if (!errorBox) return;
            errorBox.textContent = '';
            errorBox.hidden = true;
        };

        const updateMeta = (index) => {
            if (!pdf) return;
            const total = pdf.numPages;
            const current = Math.max(0, Math.min(total - 1, index));
            if (range) {
                range.max = String(total);
                range.value = String(current + 1);
            }
            if (pageLabel) {
                pageLabel.textContent = (current + 1) + ' / ' + total;
            }
            if (pageCount) {
                pageCount.textContent = total + ' ' + label('pagesLabel', 'pages');
            }
        };

        const renderPage = async (index, token) => {
            if (!pdf || index < 0 || index >= pdf.numPages) return;
            const el = pages[index];
            if (!el || el.dataset.rendered === '1' || renderJobs.has(index)) return;
            const canvas = el.querySelector('canvas');
            if (!canvas) return;

            const job = (async () => {
                const page = await pdf.getPage(index + 1);
                if (token !== renderToken) return;
                const base = page.getViewport({ scale: 1 });
                const scale = Math.min(1.6, 820 / base.width, 1120 / base.height);
                const viewport = page.getViewport({ scale });
                canvas.width = Math.ceil(viewport.width);
                canvas.height = Math.ceil(viewport.height);
                await page.render({
                    canvasContext: canvas.getContext('2d', { alpha: false }),
                    viewport,
                    background: '#ffffff',
                }).promise;
                page.cleanup();
                if (token === renderToken) {
                    el.dataset.rendered = '1';
                }
            })()
                .catch((err) => console.error('UA FlipBook page render error:', err))
                .finally(() => renderJobs.delete(index));

            renderJobs.set(index, job);
            await job;
        };

        const renderAround = (index, token) => {
            [index - 1, index, index + 1, index + 2].forEach((n) => {
                if (n >= 0 && n < pages.length) {
                    void renderPage(n, token);
                }
            });
        };

        const setFallbackPage = (index) => {
            if (!pdf) return;
            fallbackIndex = Math.max(0, Math.min(pdf.numPages - 1, index));
            pages.forEach((el, idx) => {
                el.hidden = idx !== fallbackIndex;
            });
            updateMeta(fallbackIndex);
            renderAround(fallbackIndex, renderToken);
        };

        const teardown = () => {
            renderToken++;
            renderJobs = new Map();
            if (pageFlip) {
                try { pageFlip.destroy(); } catch (e) {}
                pageFlip = null;
            }
            if (pdf) {
                try { void pdf.destroy(); } catch (e) {}
                pdf = null;
            }
            pages = [];
            if (host) {
                host.innerHTML = '';
                host.style.transform = '';
                host.classList.remove('uafb-simple-reader');
            }
            zoom = 1;
        };

        const closeViewer = () => {
            teardown();
            viewer.hidden = true;
            document.documentElement.classList.remove('uafb-lock');
            if (fallback) fallback.hidden = false;
            if (document.fullscreenElement === viewer) {
                document.exitFullscreen?.();
            }
        };

        const openBook = async (doc) => {
            if (!doc?.url) return;
            teardown();
            const token = renderToken;
            currentDoc = doc;
            clearError();

            viewer.hidden = false;
            document.documentElement.classList.add('uafb-lock');
            if (fallback) fallback.hidden = true;
            if (loading) {
                loading.textContent = label('loadingLabel', 'Preparing book…');
                loading.hidden = false;
            }
            if (titleEl) titleEl.textContent = doc.title || '';
            if (downloadBtn) {
                downloadBtn.href = doc.url;
                downloadBtn.setAttribute('download', '');
                downloadBtn.hidden = false;
            }

            try {
                const lib = await loadPdfLibrary();
                if (token !== renderToken) return;
                pdf = await loadPdfDocument(lib, doc.url);
                if (token !== renderToken) return;

                const count = pdf.numPages;
                const firstPage = await pdf.getPage(1);
                if (token !== renderToken) return;
                const base = firstPage.getViewport({ scale: 1 });
                firstPage.cleanup();

                const pageWidth = Math.max(260, Math.min(540, Math.round(base.width)));
                const pageHeight = Math.max(340, Math.min(760, Math.round(pageWidth * (base.height / base.width))));

                pages = [];
                host.innerHTML = '';
                for (let i = 0; i < count; i++) {
                    const pageEl = document.createElement('div');
                    pageEl.className = 'uafb-book-page';
                    const canvas = document.createElement('canvas');
                    pageEl.appendChild(canvas);
                    host.appendChild(pageEl);
                    pages.push(pageEl);
                }

                await renderPage(0, token);
                if (token !== renderToken) return;
                renderAround(0, token);

                try {
                    const PageFlip = await loadPageFlipLibrary();
                    if (token !== renderToken) return;
                    const singleMode = window.innerWidth <= 680;
                    pageFlip = new PageFlip(host, {
                        width: pageWidth,
                        height: pageHeight,
                        size: 'stretch',
                        minWidth: 240,
                        maxWidth: 640,
                        minHeight: 300,
                        maxHeight: 820,
                        maxShadowOpacity: 0.45,
                        showCover: true,
                        mobileScrollSupport: false,
                        usePortrait: singleMode,
                        flippingTime: 650,
                    });
                    pageFlip.loadFromHTML(host.querySelectorAll('.uafb-book-page'));
                    pageFlip.on('flip', (event) => {
                        const idx = Number(event.data || 0);
                        updateMeta(idx);
                        renderAround(idx, token);
                    });
                    updateMeta(0);
                } catch (flipErr) {
                    console.warn('UA FlipBook: PageFlip unavailable, using simple reader', flipErr);
                    host.classList.add('uafb-simple-reader');
                    setFallbackPage(0);
                }
            } catch (err) {
                console.error('UA FlipBook open error:', err);
                showError(label('pdfError', 'Could not open PDF file.') + ' ' + (err?.message || ''));
            } finally {
                if (loading && token === renderToken) {
                    loading.hidden = true;
                }
            }
        };

        viewer.querySelector('[data-close]')?.addEventListener('click', closeViewer);
        viewer.querySelector('[data-prev]')?.addEventListener('click', () => {
            if (pageFlip) pageFlip.flipPrev('bottom');
            else setFallbackPage(fallbackIndex - 1);
        });
        viewer.querySelector('[data-next]')?.addEventListener('click', () => {
            if (pageFlip) pageFlip.flipNext('bottom');
            else setFallbackPage(fallbackIndex + 1);
        });
        viewer.querySelector('[data-zoom-in]')?.addEventListener('click', () => {
            zoom = Math.min(1.5, Number((zoom + 0.1).toFixed(2)));
            host.style.transform = 'scale(' + zoom + ')';
        });
        viewer.querySelector('[data-zoom-out]')?.addEventListener('click', () => {
            zoom = Math.max(0.7, Number((zoom - 0.1).toFixed(2)));
            host.style.transform = 'scale(' + zoom + ')';
        });
        viewer.querySelector('[data-fullscreen]')?.addEventListener('click', () => {
            if (document.fullscreenElement) document.exitFullscreen?.();
            else viewer.requestFullscreen?.();
        });
        range?.addEventListener('input', () => {
            const n = Math.max(0, Number(range.value) - 1);
            if (pageFlip) pageFlip.turnToPage(n);
            else setFallbackPage(n);
        });
        downloadBtn?.addEventListener('click', (event) => {
            if (!currentDoc?.url) event.preventDefault();
        });

        document.addEventListener('keydown', (event) => {
            if (viewer.hidden) return;
            if (event.key === 'Escape' && !document.fullscreenElement) closeViewer();
            if (event.key === 'ArrowRight') {
                if (pageFlip) pageFlip.flipNext('bottom');
                else setFallbackPage(fallbackIndex + 1);
            }
            if (event.key === 'ArrowLeft') {
                if (pageFlip) pageFlip.flipPrev('bottom');
                else setFallbackPage(fallbackIndex - 1);
            }
        });

        if (grid) {
            grid.querySelectorAll('[data-open-index]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const idx = Number(btn.dataset.openIndex || 0);
                    if (docs[idx]) void openBook(docs[idx]);
                });
            });
        }

        if (root.dataset.autoOpen === '1' && docs[0]) {
            requestAnimationFrame(() => void openBook(docs[0]));
        } else if (fallback) {
            fallback.hidden = false;
        }
    };

    roots.forEach(initRoot);
})();
