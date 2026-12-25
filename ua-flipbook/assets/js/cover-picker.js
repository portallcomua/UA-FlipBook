import { loadPdfDocument, loadPdfLibrary } from './pdf-loader.js';

(() => {
    'use strict';

    const pageInput = document.querySelector('[data-cover-page]');
    const canvas = document.querySelector('[data-cover-canvas]');
    const urlInput = document.querySelector('[data-cover-pdf-url]');
    const status = document.querySelector('[data-cover-status]');
    const fileSelect = document.querySelector('[data-cover-file-select]');

    if (!pageInput || !canvas || !urlInput || !status) return;

    let pdf = null;
    let renderToken = 0;

    const preview = async () => {
        const token = ++renderToken;
        const url = urlInput.value.trim();
        if (!url) {
            canvas.width = 0;
            canvas.height = 0;
            status.textContent = status.dataset.selectLabel || 'Select a PDF file.';
            return;
        }
        const requested = Math.max(1, Number.parseInt(pageInput.value || '1', 10) || 1);
        pageInput.value = String(requested);
        status.textContent = status.dataset.loadingLabel || 'Loading page…';

        try {
            if (!pdf) {
                const lib = await loadPdfLibrary();
                pdf = await loadPdfDocument(lib, url);
            }
            if (token !== renderToken) return;
            const number = Math.min(requested, pdf.numPages);
            pageInput.max = String(pdf.numPages);
            if (number !== requested) pageInput.value = String(number);
            const page = await pdf.getPage(number);
            const base = page.getViewport({ scale: 1 });
            const viewport = page.getViewport({ scale: Math.min(0.75, 280 / base.width, 360 / base.height) });
            canvas.width = Math.ceil(viewport.width);
            canvas.height = Math.ceil(viewport.height);
            await page.render({
                canvasContext: canvas.getContext('2d', { alpha: false }),
                viewport,
                background: '#ffffff',
            }).promise;
            page.cleanup();
            if (token === renderToken) {
                status.textContent = (status.dataset.pageLabel || 'Page') + ' ' + number + ' / ' + pdf.numPages;
            }
        } catch (err) {
            if (token === renderToken) {
                status.textContent = (status.dataset.errorLabel || 'Could not render PDF page.') + ' ' + (err?.message || err);
            }
            console.error('UA FlipBook cover preview:', err);
        }
    };

    const changePdf = () => {
        renderToken++;
        if (pdf?.destroy) void pdf.destroy();
        pdf = null;
        const option = fileSelect?.selectedOptions?.[0];
        const first = fileSelect?.querySelector('option[data-pdf-url]');
        urlInput.value = option?.dataset.pdfUrl || first?.dataset.pdfUrl || '';
        pageInput.value = '1';
        void preview();
    };

    document.querySelector('[data-cover-preview]')?.addEventListener('click', () => void preview());
    document.querySelector('[data-cover-prev]')?.addEventListener('click', () => {
        pageInput.value = String(Math.max(1, Number(pageInput.value || 1) - 1));
        void preview();
    });
    document.querySelector('[data-cover-next]')?.addEventListener('click', () => {
        pageInput.value = String(Math.min(Number(pageInput.max || 999), Number(pageInput.value || 1) + 1));
        void preview();
    });
    pageInput.addEventListener('change', () => void preview());
    fileSelect?.addEventListener('change', changePdf);

    if (urlInput.value.trim()) {
        void preview();
    } else {
        status.textContent = status.dataset.selectLabel || 'Select a PDF file to configure the cover.';
    }
})();
