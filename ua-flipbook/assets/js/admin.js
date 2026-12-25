(() => {
    'use strict';

    // Select-all checkboxes & custom PDF title rows
    const selectAll = document.querySelector('[data-uafb-select-all]');
    const boxes = Array.from(document.querySelectorAll('[data-uafb-pdf]'));
    const hiddenTitles = document.querySelector('[data-uafb-titles-json]');
    const titleRows = document.querySelector('[data-uafb-title-rows]');

    if (hiddenTitles && titleRows) {
        let titles = {};
        try {
            titles = JSON.parse(hiddenTitles.value || '{}') || {};
        } catch (err) {
            titles = {};
        }

        const syncTitleRows = () => {
            titleRows.replaceChildren();
            const selected = boxes.filter((box) => box.checked);
            selected.forEach((box) => {
                const file = box.value;
                const row = document.createElement('div');
                row.className = 'uafb-title-row';

                const label = document.createElement('label');
                label.textContent = file;

                const input = document.createElement('input');
                input.type = 'text';
                input.className = 'regular-text';
                input.value = titles[file] || '';
                input.placeholder = file.split('/').pop()?.replace(/\.pdf$/i, '') || '';
                input.addEventListener('input', () => {
                    if (input.value.trim()) titles[file] = input.value;
                    else delete titles[file];
                    hiddenTitles.value = JSON.stringify(titles);
                });

                row.append(label, input);
                titleRows.append(row);
            });
            hiddenTitles.value = JSON.stringify(titles);
            if (selectAll) {
                selectAll.checked = boxes.length > 0 && selected.length === boxes.length;
                selectAll.indeterminate = selected.length > 0 && selected.length < boxes.length;
            }
        };

        boxes.forEach((box) => box.addEventListener('change', syncTitleRows));
        selectAll?.addEventListener('change', () => {
            boxes.forEach((box) => {
                box.checked = selectAll.checked;
            });
            syncTitleRows();
        });
        syncTitleRows();
    }

    // Copy shortcode buttons with fallback + visual feedback
    document.querySelectorAll('[data-uafb-copy]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const text = btn.dataset.uafbCopy || '';
            const original = btn.textContent;
            const copiedLabel = btn.dataset.copiedLabel || 'Copied!';
            let ok = false;
            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                    ok = true;
                }
            } catch (err) {
                ok = false;
            }
            if (!ok) {
                const temp = document.createElement('textarea');
                temp.value = text;
                temp.style.position = 'fixed';
                temp.style.opacity = '0';
                document.body.appendChild(temp);
                temp.select();
                try { ok = document.execCommand('copy'); } catch (err) {}
                temp.remove();
            }
            if (ok) {
                btn.textContent = copiedLabel;
                setTimeout(() => { btn.textContent = original; }, 1600);
            }
        });
    });

    // Confirm before deleting a catalog
    document.querySelectorAll('form[data-uafb-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.uafbConfirm || 'Are you sure?')) {
                event.preventDefault();
            }
        });
    });
})();
