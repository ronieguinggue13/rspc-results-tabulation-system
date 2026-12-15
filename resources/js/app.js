

import Alpine from 'alpinejs';
import QRCode from 'qrcode';

window.Alpine = Alpine;

Alpine.start();

document.querySelectorAll('[data-contestant-row]').forEach((row) => {
    const inputs = row.querySelectorAll('[data-criterion-input]');
    const total = row.querySelector('[data-weighted-total]');

    if (!total) return;

    const recompute = () => {
        let weighted = 0;

        inputs.forEach((input) => {
            const value = input.value.trim();
            const raw = Number(value);
            const max = Number(input.dataset.max);
            const weight = Number(input.dataset.weight);

            if (value !== '' && Number.isFinite(raw) && Number.isFinite(max) && max > 0) {
                weighted += (raw / max) * weight;
            }
        });

        total.textContent = weighted.toFixed(2);
    };

    inputs.forEach((input) => input.addEventListener('input', recompute));
    recompute();
});

const renderQrCards = () => {
    const renders = [...document.querySelectorAll('canvas[data-qr-payload]')].map((canvas) => {
        return QRCode.toCanvas(canvas, canvas.dataset.qrPayload, {
            width: 92,
            margin: 1,
            errorCorrectionLevel: 'M',
            color: {
                dark: canvas.dataset.qrColor,
                light: '#ffffff',
            },
        }).catch(() => {
            canvas.replaceWith(Object.assign(document.createElement('span'), {
                textContent: 'QR unavailable',
            }));
        });
    });

    window.qrCardsReady = Promise.all(renders);
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderQrCards);
} else {
    renderQrCards();
}

const enhanceTables = () => {
    document.querySelectorAll('table:not([data-list-enhanced])').forEach((table) => {
        table.dataset.listEnhanced = 'true';

        const parent = table.parentElement;
        if (!parent || parent.querySelector('[data-table-filter]')) {
            return;
        }

        const filterWrap = document.createElement('div');
        filterWrap.className = 'border-b border-gray-200 px-6 py-3';
        filterWrap.innerHTML = '<label class="sr-only">Filter table</label><input type="search" data-table-filter placeholder="Filter this list..." class="block w-full max-w-sm rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">';

        parent.insertBefore(filterWrap, table);

        const filter = filterWrap.querySelector('[data-table-filter]');
        filter.addEventListener('input', () => {
            const needle = filter.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr').forEach((row) => {
                row.hidden = needle !== '' && !row.textContent.toLowerCase().includes(needle);
            });
        });

        table.querySelectorAll('thead th').forEach((header, columnIndex) => {
            header.style.cursor = 'pointer';
            header.setAttribute('title', 'Sort column');
            header.addEventListener('click', () => {
                const tbody = table.querySelector('tbody');
                if (!tbody) return;

                const descending = header.dataset.sortDirection !== 'desc';
                header.dataset.sortDirection = descending ? 'desc' : 'asc';

                table.querySelectorAll('thead th').forEach((other) => {
                    if (other !== header) delete other.dataset.sortDirection;
                });

                const rows = [...tbody.querySelectorAll('tr')].filter((row) => !row.querySelector(':scope > td[colspan]'));
                rows.sort((left, right) => {
                    const a = left.children[columnIndex]?.textContent.trim().toLowerCase() ?? '';
                    const b = right.children[columnIndex]?.textContent.trim().toLowerCase() ?? '';
                    const result = a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
                    return descending ? -result : result;
                });
                rows.forEach((row) => tbody.appendChild(row));
            });
        });
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', enhanceTables);
} else {
    enhanceTables();
}
