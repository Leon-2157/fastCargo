import { Dropdown, Modal } from './modal-controller.js';

const collapseInstances = new WeakMap();
let initialized = false;

function resolveTarget(trigger, selectorAttr = 'data-bs-target') {
    const raw =
        trigger.getAttribute(selectorAttr) ||
        trigger.getAttribute('data-fc-target') ||
        trigger.getAttribute('href');
    if (!raw || raw === '#' || !raw.startsWith('#')) {
        return null;
    }
    return document.querySelector(raw);
}

function syncCollapseTriggers(targetEl, expanded) {
    if (!targetEl?.id) {
        return;
    }
    const selector = `[data-bs-target="#${targetEl.id}"], [data-fc-target="#${targetEl.id}"], [href="#${targetEl.id}"]`;
    document.querySelectorAll(selector).forEach((trigger) => {
        trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        trigger.classList.toggle('collapsed', !expanded);
    });
}

export class Collapse {
    constructor(element, config = {}) {
        this._element = element;
        this._parentSelector =
            element?.getAttribute('data-bs-parent') ||
            element?.getAttribute('data-fc-parent') ||
            config.parent ||
            null;
        if (element) {
            collapseInstances.set(element, this);
        }
        if (config.toggle === true) {
            this.toggle();
        }
    }

    static getInstance(element) {
        return element ? collapseInstances.get(element) || null : null;
    }

    static getOrCreateInstance(element, config = {}) {
        if (!element) {
            return null;
        }
        return collapseInstances.get(element) || new Collapse(element, config);
    }

    show() {
        if (!this._element || this._element.classList.contains('show')) {
            return;
        }
        if (this._parentSelector) {
            const parentEl = document.querySelector(this._parentSelector);
            parentEl?.querySelectorAll('.collapse.show').forEach((sibling) => {
                if (sibling !== this._element) {
                    Collapse.getOrCreateInstance(sibling, { toggle: false })?.hide();
                }
            });
        }
        this._element.classList.add('show');
        syncCollapseTriggers(this._element, true);
    }

    hide() {
        if (!this._element || !this._element.classList.contains('show')) {
            return;
        }
        this._element.classList.remove('show');
        syncCollapseTriggers(this._element, false);
    }

    toggle() {
        if (this._element?.classList.contains('show')) {
            this.hide();
        } else {
            this.show();
        }
    }

    dispose() {
        if (this._element) {
            collapseInstances.delete(this._element);
        }
    }
}

const desktopSidebar = typeof window !== 'undefined' ? window.matchMedia('(min-width: 1024px)') : null;

function syncSidebarBackdrop(sidebar) {
    const open = sidebar.classList.contains('toggled');
    const mobile = !desktopSidebar.matches;
    const backdrop = document.getElementById('sidebarBackdrop');
    backdrop?.classList.toggle('hidden', !mobile || !open);
    sidebar.inert = mobile && !open;
    const workspace = document.getElementById('content-wrapper');
    if (workspace) workspace.inert = mobile && open;
    for (const extra of document.querySelectorAll('body > a[href="#main"], [data-ai-widget-root], #aiChatRoot, [data-ai-launcher]')) {
        if (!sidebar.contains(extra)) extra.inert = mobile && open;
    }
    for (const id of ['sidebarToggle', 'sidebarToggleTop']) {
        const button = document.getElementById(id);
        button?.setAttribute('aria-controls', sidebar.id);
        button?.setAttribute('aria-expanded', String(mobile ? open : !open));
    }
}

function closeMobileSidebar(sidebar) {
    document.body.classList.remove('sidebar-toggled');
    sidebar.classList.remove('toggled');
    syncSidebarBackdrop(sidebar);
    document.getElementById('sidebarToggleTop')?.focus({ preventScroll: true });
}

function getSidebarStorageKey() {
    const portalRole = document.body?.getAttribute('data-portal-role') || 'default';
    return `fc_sidebar_collapsed_${portalRole}`;
}

function readSidebarCollapsedPreference() {
    try {
        return window.localStorage.getItem(getSidebarStorageKey()) === '1';
    } catch {
        return false;
    }
}

function writeSidebarCollapsedPreference(collapsed) {
    try {
        window.localStorage.setItem(getSidebarStorageKey(), collapsed ? '1' : '0');
    } catch {
        // Ignore storage quota or private-mode restrictions.
    }
}

function applyDesktopSidebarState(sidebar, collapsed) {
    document.body.classList.toggle('sidebar-toggled', collapsed);
    sidebar.classList.toggle('toggled', collapsed);
    if (collapsed) {
        sidebar.querySelectorAll('.collapse.show').forEach((col) => {
            Collapse.getOrCreateInstance(col, { toggle: false })?.hide();
        });
    }
    syncSidebarBackdrop(sidebar);
}

function initSidebarAndScrollLegacyHooks() {
    const sidebar = document.querySelector('.sidebar');
    if (sidebar) {
        if (window.innerWidth >= 1024 && readSidebarCollapsedPreference()) {
            applyDesktopSidebarState(sidebar, true);
        }

        const backdrop = document.getElementById('sidebarBackdrop');
        if (backdrop && backdrop.dataset.fcBound !== '1') {
            backdrop.dataset.fcBound = '1';
            backdrop.addEventListener('click', () => closeMobileSidebar(sidebar));
        }

        document.querySelectorAll('#sidebarToggle, #sidebarToggleTop').forEach((btn) => {
            if (btn.dataset.fcBound === '1') {
                return;
            }
            btn.dataset.fcBound = '1';
            btn.addEventListener('click', () => {
                document.body.classList.toggle('sidebar-toggled');
                sidebar.classList.toggle('toggled');
                const isCollapsed = sidebar.classList.contains('toggled');
                syncSidebarBackdrop(sidebar);
                if (!desktopSidebar.matches) {
                    if (isCollapsed) sidebar.querySelector('#sidebarToggle, a[href]')?.focus();
                    else document.getElementById('sidebarToggleTop')?.focus();
                } else {
                    writeSidebarCollapsedPreference(isCollapsed);
                    if (isCollapsed) {
                        sidebar.querySelectorAll('.collapse.show').forEach((col) => {
                            Collapse.getOrCreateInstance(col, { toggle: false })?.hide();
                        });
                    }
                }
            });
        });
        syncSidebarBackdrop(sidebar);
    }

    const scrollTopBtn = document.querySelector('.scroll-to-top');
    if (scrollTopBtn && scrollTopBtn.dataset.fcBound !== '1') {
        scrollTopBtn.dataset.fcBound = '1';
        const syncScrollBtn = () => {
            scrollTopBtn.style.display = window.scrollY > 100 ? 'block' : 'none';
        };
        window.addEventListener('scroll', syncScrollBtn, { passive: true });
        scrollTopBtn.addEventListener('click', (event) => {
            event.preventDefault();
            window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        });
        syncScrollBtn();
    }
}

export function initDropdownCollapse() {
    window.bootstrap = Object.assign(window.bootstrap || {}, { Collapse, Dropdown, Modal });

    if (initialized) {
        initSidebarAndScrollLegacyHooks();
        return;
    }
    initialized = true;

    document.addEventListener('click', (event) => {
        const alertDismiss = event.target.closest('[data-bs-dismiss="alert"], [data-fc-dismiss="alert"]');
        if (alertDismiss) {
            const alertEl = alertDismiss.closest('.alert, [role="alert"]');
            if (alertEl) {
                event.preventDefault();
                alertEl.classList.remove('show');
                alertEl.remove();
            }
            return;
        }

        const collapseTrigger = event.target.closest('[data-bs-toggle="collapse"], [data-fc-toggle="collapse"]');
        if (collapseTrigger) {
            const target = resolveTarget(collapseTrigger);
            if (target) {
                event.preventDefault();
                Collapse.getOrCreateInstance(target, { toggle: false })?.toggle();
            }
            return;
        }

        const dropdownTrigger = event.target.closest('[data-bs-toggle="dropdown"], [data-fc-toggle="dropdown"]');
        if (dropdownTrigger) {
            event.preventDefault();
            event.stopPropagation();
            Dropdown.getOrCreateInstance(dropdownTrigger)?.toggle();
            return;
        }

        if (!event.target.closest('.dropdown-menu')) {
            Dropdown.closeAll();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.defaultPrevented || event.target.closest('dialog[open]')) return;
        if (Dropdown.handleKey(event)) return;
        if (event.key === 'Escape') {
            if (Dropdown.closeAll()) {
                event.preventDefault();
                return;
            }
            const sidebar = document.querySelector('.sidebar.toggled');
            if (sidebar && !desktopSidebar.matches) closeMobileSidebar(sidebar);
        }
    });

    desktopSidebar.addEventListener('change', () => {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar) applyDesktopSidebarState(sidebar, desktopSidebar.matches && readSidebarCollapsedPreference());
    });
    window.addEventListener('resize', () => {
        Dropdown.closeAll();
        if (window.innerWidth < 768) {
            document.querySelectorAll('.sidebar .collapse.show').forEach((col) => {
                Collapse.getOrCreateInstance(col, { toggle: false })?.hide();
            });
        }
    });

    initSidebarAndScrollLegacyHooks();
}
