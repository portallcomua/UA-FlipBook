import { loadPdfDocument, loadPdfLibrary } from './pdf-loader.js';

(() => {
    'use strict';

    const canvases = [...document.querySelectorAll('canvas[data-cover-url]')];
    if (!canvases.length) return;

    const renderCover = async (canvas, lib) => {
        let pdf;
        try {
            pdf = await loadPdfDocument(lib, canvas.dataset.coverUrl);
            const requested = Math.max(1, Number.parseInt(canvas.dataset.coverPage || '1', 10) || 1);
            const number = Math.min(requested, pdf.numPages);
            const page = await pdf.getPage(number);
            const base = page.getViewport({ scale: 1 });
            const viewport = page.getViewport({ scale: Math.min(0.9, 260 / base.width, 360 / base.height) });
            canvas.width = Math.ceil(viewport.width);
            canvas.height = Math.ceil(viewport.height);
            await page.render({
                canvasContext: canvas.getContext('2d', { alpha: false }),
                viewport,
                background: '#ffffff',
            }).promise;
            page.cleanup();
            canvas.dataset.coverRendered = '1';
        } catch (err) {
            canvas.parentElement.textContent = canvas.dataset.coverError || 'Unable to render PDF cover';
            console.error('UA FlipBook cover error:', err);
        } finally {
            if (pdf?.destroy) await pdf.destroy();
        }
    };

    (async () => {
        try {
            const lib = await loadPdfLibrary();
            let next = 0;
            const worker = async () => {
                while (next < canvases.length) {
                    await renderCover(canvases[next++], lib);
                }
            };
            await Promise.all([worker(), worker()]);
        } catch (err) {
            canvases.forEach((canvas) => {
                canvas.parentElement.textContent = canvas.dataset.coverLoadError || 'Unable to load PDF';
            });
            console.error('UA FlipBook PDF.js error:', err);
        }
    })();
})();
