

import Alpine from 'alpinejs';
import QRCode from 'qrcode';
import { initPageSections } from './page-sections';
import { initCheckboxSaveAll } from './checkbox-save-all';

window.Alpine = Alpine;

Alpine.start();

const initPageControls = () => {
    initPageSections();
    initCheckboxSaveAll();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPageControls);
} else {
    initPageControls();
}

document.querySelectorAll('[data-code-filter]').forEach((container) => {
    const search = container.querySelector('[data-code-search]');
    const rows = container.querySelectorAll('[data-code-row]');

    if (!search) return;

    const filter = () => {
        const code = search.value.trim().toLocaleLowerCase();
        rows.forEach((row) => {
            row.hidden = !row.dataset.codeRow.toLocaleLowerCase().includes(code);
        });
    };

    search.addEventListener('input', filter);
    container.addEventListener('invalid', (event) => {
        if (event.target.closest('[data-code-row]')?.hidden) {
            search.value = '';
            filter();
        }
    }, true);
});

document.querySelectorAll('[data-criterion-input], [data-score-component]').forEach((input) => {
    let warned = false;
    const warnIfAboveMaximum = () => {
        if (input.validity.rangeOverflow && !warned) {
            warned = true;
            window.alert(`Score cannot exceed the maximum of ${input.max}.`);
        }
    };

    input.addEventListener('input', () => {
        if (!input.validity.rangeOverflow) warned = false;
    });
    input.addEventListener('change', warnIfAboveMaximum);
    input.addEventListener('invalid', warnIfAboveMaximum);
});

document.querySelectorAll('[data-contestant-row]').forEach((row) => {
    const inputs = row.querySelectorAll('[data-criterion-input], [data-score-component]');
    const individualInputs = row.querySelectorAll('[data-criterion-input]');
    const groups = row.querySelectorAll('[data-score-component-group]');
    const total = row.querySelector('[data-score-total]');

    if (!total) return;

    const recompute = () => {
        let totalUnits = 0;

        individualInputs.forEach((input) => {
            const value = input.value.trim();
            const raw = Number(value);

            if (value !== '' && Number.isFinite(raw) && raw >= 0) {
                totalUnits += Math.round(raw * 10000);
            }
        });

        let incomplete = false;
        groups.forEach((group) => {
            const components = group.dataset.componentGroupId
                ? [...row.querySelectorAll(`[data-score-component][data-component-group-id="${group.dataset.componentGroupId}"]`)]
                : [...group.querySelectorAll('[data-score-component]')];
            const filled = components.filter((input) => input.value.trim() !== '' && Number.isFinite(Number(input.value)));
            const required = components.filter((input) => !input.hasAttribute('data-optional-component'));
            let average = null;
            if (required.every((input) => filled.includes(input))) {
                const cents = filled.reduce((sum, input) => sum + Math.round(Number(input.value) * 100), 0);
                const precision = group.dataset.precision === '4' ? 10000 : 100;
                average = Math.round(cents * precision / (100 * filled.length)) / precision;
            } else if (filled.length === 0 && group.hasAttribute('data-legacy-score')) {
                average = Number(group.dataset.legacyScore);
            } else {
                incomplete = true;
                if (group.hasAttribute('data-saved-score')) average = Number(group.dataset.savedScore);
            }
            group.querySelector('[data-component-average]').textContent = average === null ? '—' : (Math.round(average * 10000 / 100) / 100).toFixed(2);
            if (average !== null) totalUnits += Math.round(average * 10000);
        });

        total.textContent = (Math.round(totalUnits / 100) / 100).toFixed(2) + (incomplete ? ' (incomplete)' : '');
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
