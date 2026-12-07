import { t } from './i18n.js';

const roles = { TABLE: 'table', THEAD: 'rowgroup', TBODY: 'rowgroup', TFOOT: 'rowgroup', TR: 'row', TH: 'columnheader', TD: 'cell' };
let observer;

export function initResponsiveTables() {
    observer?.disconnect();
    observer = new ResizeObserver((entries) => {
        for (const { target } of entries) {
            const overflow = target.scrollWidth > target.clientWidth + 1;
            target.toggleAttribute('data-fc-scrollable', overflow);
            if (overflow) {
                target.tabIndex = 0;
                target.setAttribute('role', 'region');
                target.setAttribute('aria-label', target.querySelector('caption')?.textContent.trim()
                    || t('table.scrollable', 'Scrollable table'));
            } else {
                target.removeAttribute('tabindex');
                target.removeAttribute('role');
                target.removeAttribute('aria-label');
            }
        }
    });

    for (const table of document.querySelectorAll('.cockpit-table-card, .fc-table-wrap > table')) {
        if (table.classList.contains('cockpit-table-card')) {
            const nodes = [table, ...table.querySelectorAll(':scope > :is(thead,tbody,tfoot), :scope > :is(thead,tbody,tfoot) > tr, :scope > :is(thead,tbody,tfoot) > tr > :is(td,th)')];
            for (const node of nodes) {
                if (!node.hasAttribute('role')) node.setAttribute('role', node.matches('th[scope="row"]') ? 'rowheader' : roles[node.tagName]);
                if (!node.matches('td[data-label]:not([data-label=""])') || node.querySelector(':scope > .fc-table-mobile-label')) continue;
                const existingLabel = node.querySelector(':scope > span.sm\\:hidden');
                if (existingLabel) {
                    existingLabel.setAttribute('aria-hidden', 'true');
                    continue;
                }
                const label = document.createElement('span');
                label.className = 'fc-table-mobile-label';
                label.setAttribute('aria-hidden', 'true');
                label.textContent = node.dataset.label;
                node.prepend(label);
            }
            table.classList.add('fc-table-mobile-ready');
        }
        const wrapper = table.parentElement;
        if (wrapper.matches('.fc-table-wrap, .overflow-x-auto')) observer.observe(wrapper);
    }
}
