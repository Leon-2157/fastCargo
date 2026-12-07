const ACTIVE_TAB_CLASS = 'min-h-[44px] [@media(pointer:fine)]:min-h-[34px] rounded-full border border-[#1A73FF] bg-[#1461DB] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
const INACTIVE_TAB_CLASS = 'min-h-[44px] [@media(pointer:fine)]:min-h-[34px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
const ACTIVE_WATCH_CLASS = 'min-h-[44px] [@media(pointer:fine)]:min-h-[30px] rounded-full border border-[#1A73FF] bg-[#1461DB] px-3 py-0.5 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
const INACTIVE_WATCH_CLASS = 'min-h-[44px] [@media(pointer:fine)]:min-h-[30px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-0.5 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
const ACTIVE_FILTER_CLASS = 'min-h-[44px] [@media(pointer:fine)]:min-h-[28px] rounded-full border border-[#1A73FF] bg-[#1461DB] px-2.5 py-0.5 text-[11px] font-semibold text-white cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
const INACTIVE_FILTER_CLASS = 'min-h-[44px] [@media(pointer:fine)]:min-h-[28px] rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 py-0.5 text-[11px] font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';

function bindTabGroup(tabSelector, panelSelector, tabAttr, panelAttr, onClass, offClass) {
    const tabs = [...document.querySelectorAll(tabSelector)];
    const panels = document.querySelectorAll(panelSelector);
    if (!tabs.length) return;

    tabs.forEach((tab, index) => {
        if (tab.dataset.fcTabBound === '1') return;
        tab.dataset.fcTabBound = '1';
        tab.addEventListener('keydown', (event) => {
            const delta = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
            if (!delta && event.key !== 'Home' && event.key !== 'End') return;
            event.preventDefault();
            const nextIndex = event.key === 'Home' ? 0 : event.key === 'End'
                ? tabs.length - 1 : (index + delta + tabs.length) % tabs.length;
            tabs[nextIndex].focus();
            tabs[nextIndex].click();
        });
        tab.addEventListener('click', () => {
            const key = tab.getAttribute(tabAttr);
            tabs.forEach((t) => {
                const on = t.getAttribute(tabAttr) === key;
                t.setAttribute('aria-selected', String(on));
                t.tabIndex = on ? 0 : -1;
                t.className = on ? onClass : offClass;
            });
            panels.forEach((p) => {
                p.classList.toggle('hidden', p.getAttribute(panelAttr) !== key);
            });
            if (tabAttr === 'data-op-tab') {
                const bulkBar = document.getElementById('bulkLegActionBar');
                if (key !== 'legs') {
                    bulkBar?.classList.add('hidden');
                } else {
                    document.dispatchEvent(new CustomEvent('fastcargo:bulk-legs-sync'));
                }
            }
        });
    });
}

let hashBound = false;

export function initOperatorDashboardTabs() {
    if (!document.querySelector('[data-op-tab], [data-op-watch-tab], [data-leg-status-filter]')) {
        return;
    }

    bindTabGroup('[data-op-tab]', '[data-op-panel]', 'data-op-tab', 'data-op-panel', ACTIVE_TAB_CLASS, INACTIVE_TAB_CLASS);
    const etaTab = document.getElementById('eta-check-tab');
    if (etaTab?.dataset.etaActive === '1' && etaTab.getAttribute('aria-selected') !== 'true') {
        etaTab.click();
    }
    bindTabGroup('[data-op-watch-tab]', '[data-op-watch-panel]', 'data-op-watch-tab', 'data-op-watch-panel', ACTIVE_WATCH_CLASS, INACTIVE_WATCH_CLASS);

    const activateLinkedPanel = () => {
        const anchor = location.hash.slice(1);
        if (!anchor) return;
        const target = document.getElementById(anchor);
        const panel = target?.closest('[data-op-panel], [data-op-watch-panel]');
        if (!panel) return;
        document.getElementById(panel.getAttribute('aria-labelledby'))?.click();
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        target.scrollIntoView({ behavior: reduced ? 'instant' : 'smooth', block: 'nearest' });
    };
    if (!hashBound) {
        hashBound = true;
        window.addEventListener('hashchange', activateLinkedPanel);
    }
    activateLinkedPanel();

    const filterBtns = document.querySelectorAll('[data-leg-status-filter]');
    const legItems = document.querySelectorAll('[data-leg-filter-bucket]');
    const emptyFilterRow = document.getElementById('legFilterEmptyRow');

    filterBtns.forEach((btn) => {
        if (btn.dataset.fcFilterBound === '1') return;
        btn.dataset.fcFilterBound = '1';
        btn.addEventListener('click', () => {
            const filter = btn.getAttribute('data-leg-status-filter');
            filterBtns.forEach((b) => {
                const on = b.getAttribute('data-leg-status-filter') === filter;
                b.setAttribute('aria-pressed', String(on));
                b.className = on ? ACTIVE_FILTER_CLASS : INACTIVE_FILTER_CLASS;
            });

            let visibleCount = 0;
            legItems.forEach((row) => {
                const show = filter === 'all' || row.getAttribute('data-leg-filter-bucket') === filter;
                row.classList.toggle('hidden', !show);
                if (!show) {
                    row.querySelectorAll('[data-bulk-leg-checkbox]').forEach((cb) => { cb.checked = false; });
                } else {
                    visibleCount += 1;
                }
            });

            if (emptyFilterRow) {
                emptyFilterRow.classList.toggle('hidden', visibleCount > 0 || legItems.length === 0);
            }
            document.dispatchEvent(new CustomEvent('fastcargo:bulk-legs-sync'));
        });
    });
}

