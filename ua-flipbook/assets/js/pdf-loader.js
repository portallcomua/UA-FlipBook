export function loadPdfLibrary() {
    const workerUrl = new URL('../vendor/pdfjs/pdf.worker.js', import.meta.url).href;
    if (window.pdfjsLib) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;
        return Promise.resolve(window.pdfjsLib);
    }
    if (window.__uafbPdfJsPromise) {
        return window.__uafbPdfJsPromise;
    }
    window.__uafbPdfJsPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = new URL('../vendor/pdfjs/pdf.js', import.meta.url).href;
        script.async = true;
        script.onload = () => {
            const lib = window.pdfjsLib;
            if (!lib) {
                reject(new Error('PDF.js library did not expose pdfjsLib'));
                return;
            }
            lib.GlobalWorkerOptions.workerSrc = workerUrl;
            resolve(lib);
        };
        script.onerror = () => reject(new Error('PDF.js script could not be loaded: ' + script.src));
        document.head.append(script);
    });
    return window.__uafbPdfJsPromise;
}

export async function loadPdfDocument(lib, url) {
    try {
        return await lib.getDocument({
            url,
            isEvalSupported: false,
            disableRange: true,
            disableStream: true,
            useWorkerFetch: false,
        }).promise;
    } catch (firstError) {
        const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store' });
        if (!response.ok) {
            throw new Error('PDF HTTP ' + response.status + ': ' + (firstError?.message || firstError));
        }
        const data = await response.arrayBuffer();
        if (data.byteLength < 5 || new TextDecoder().decode(data.slice(0, 5)) !== '%PDF-') {
            throw new Error('The selected file is not a valid PDF document');
        }
        return lib.getDocument({ data: new Uint8Array(data), isEvalSupported: false }).promise;
    }
}
