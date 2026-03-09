(function () {
    'use strict';

    let rafId = 0;
    let observer = null;

    function cleanText(value) {
        return String(value || '').replace(/\s+/g, ' ').trim();
    }

    function getHeaderLabels(table) {
        const row = table && table.tHead && table.tHead.rows ? table.tHead.rows[0] : null;
        if (!row) return [];
        return Array.from(row.cells || []).map((cell, idx) => cleanText(cell.textContent) || `Field ${idx + 1}`);
    }

    function isMessageRow(row) {
        const cells = Array.from(row && row.cells ? row.cells : []);
        if (cells.length !== 1) return false;
        return Number(cells[0].colSpan || 1) > 1;
    }

    function applyLabels(table) {
        if (!(table instanceof HTMLTableElement)) return;
        if (table.classList.contains('no-mobile-card')) return;

        table.classList.add('mobile-card-table');
        const wrapper = table.closest('.overflow-x-auto');
        if (wrapper) wrapper.classList.add('mobile-table-shell');

        const labels = getHeaderLabels(table);
        if (labels.length === 0) return;

        const bodies = Array.from(table.tBodies || []);
        bodies.forEach((tbody) => {
            Array.from(tbody.rows || []).forEach((row) => {
                if (isMessageRow(row)) {
                    row.dataset.mobileMessage = '1';
                    if (row.cells[0]) row.cells[0].dataset.label = '';
                    return;
                }

                delete row.dataset.mobileMessage;
                Array.from(row.cells || []).forEach((cell, idx) => {
                    cell.dataset.label = labels[idx] || labels[labels.length - 1] || `Field ${idx + 1}`;
                });
            });
        });
    }

    function refresh(root) {
        const context = root && root.querySelectorAll ? root : document;
        const tables = Array.from(context.querySelectorAll('table'));
        tables.forEach(applyLabels);
    }

    function scheduleRefresh() {
        if (rafId) return;
        rafId = window.requestAnimationFrame(() => {
            rafId = 0;
            refresh(document);
        });
    }

    function observe() {
        if (observer || !document.body) return;
        observer = new MutationObserver((mutations) => {
            for (const mutation of mutations) {
                if (mutation.type === 'childList') {
                    if (mutation.addedNodes.length || mutation.removedNodes.length) {
                        scheduleRefresh();
                        return;
                    }
                }
            }
        });

        observer.observe(document.body, {
            childList: true,
            subtree: true
        });
    }

    function init() {
        refresh(document);
        observe();
        window.addEventListener('resize', scheduleRefresh, { passive: true });
    }

    window.ResponsiveTableCards = {
        init,
        refresh: () => refresh(document)
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
