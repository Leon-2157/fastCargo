const dropdownInstances = new WeakMap();

export class Dropdown {
    constructor(element) {
        this._element = element;
        this._menu = this._resolveMenu();
        if (element) {
            dropdownInstances.set(element, this);
        }
    }

    _resolveMenu() {
        if (!this._element) {
            return null;
        }
        const next = this._element.nextElementSibling;
        if (next && next.classList.contains('dropdown-menu')) {
            return next;
        }
        const parent = this._element.closest('.dropdown, .btn-group, .nav-item, [data-fc-dropdown]');
        if (parent) {
            const menu = parent.querySelector(':scope > .dropdown-menu') || parent.querySelector('.dropdown-menu');
            if (menu) {
                return menu;
            }
        }
        return null;
    }

    static getInstance(element) {
        return element ? dropdownInstances.get(element) || null : null;
    }

    static getOrCreateInstance(element) {
        if (!element) {
            return null;
        }
        return dropdownInstances.get(element) || new Dropdown(element);
    }

    show() {
        if (!this._element || !this._menu || this._menu.classList.contains('show')) {
            return;
        }
        Dropdown.closeAll(this._element);
        this._element.dispatchEvent(new CustomEvent('show.bs.dropdown', { bubbles: true }));
        this._element.classList.add('show');
        this._element.setAttribute('aria-expanded', 'true');
        this._menu.classList.add('show');
        this._placeMenu();
        this._element.dispatchEvent(new CustomEvent('shown.bs.dropdown', { bubbles: true }));
    }

    _placeMenu() {
        const margin = 8;
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = document.documentElement.clientHeight;
        const trigger = this._element.getBoundingClientRect();
        const menu = this._menu;
        const configuredMaxHeight = parseFloat(getComputedStyle(menu).maxHeight) || Infinity;
        menu.style.maxWidth = `${viewportWidth - margin * 2}px`;
        const initial = menu.getBoundingClientRect();
        const below = viewportHeight - trigger.bottom - margin * 2;
        const above = trigger.top - margin * 2;
        const isAbove = initial.bottom <= trigger.top;
        const placeAbove = isAbove ? above >= initial.height || above >= below : below < initial.height && above > below;
        const available = Math.max(0, Math.min(configuredMaxHeight, placeAbove ? above : below));
        if (initial.height > available) {
            menu.style.maxHeight = `${available}px`;
            menu.style.overflowY = 'auto';
        }
        const rect = menu.getBoundingClientRect();
        const x = Math.max(margin - rect.left, Math.min(0, viewportWidth - margin - rect.right));
        const y = placeAbove === isAbove ? 0
            : placeAbove ? trigger.top - margin - rect.bottom : trigger.bottom + margin - rect.top;
        menu.style.translate = `${x}px ${y}px`;
    }

    hide() {
        if (!this._element || !this._menu) {
            return;
        }
        this._element.classList.remove('show');
        this._element.setAttribute('aria-expanded', 'false');
        this._menu.classList.remove('show');
        for (const property of ['max-width', 'max-height', 'overflow-y', 'translate']) {
            this._menu.style.removeProperty(property);
        }
    }

    toggle() {
        if (this._menu?.classList.contains('show')) {
            this.hide();
        } else {
            this.show();
        }
    }

    dispose() {
        if (this._element) {
            dropdownInstances.delete(this._element);
        }
    }

    static handleKey(event) {
        const selector = '[data-bs-toggle="dropdown"], [data-fc-toggle="dropdown"]';
        const trigger = event.target.closest(selector);
        const menu = event.target.closest('.dropdown-menu.show');
        const container = menu?.closest('[data-fc-dropdown], .dropdown, .btn-group, .nav-item');
        const ownerToggle = container?.querySelector(':scope > :is([data-bs-toggle="dropdown"], [data-fc-toggle="dropdown"])')
            || container?.querySelector(selector);
        const openingWithArrow = event.key === 'ArrowUp' || event.key === 'ArrowDown';
        const toggle = trigger && (trigger.getAttribute('aria-expanded') === 'true' || openingWithArrow)
            ? trigger : ownerToggle || trigger;
        const dropdown = Dropdown.getOrCreateInstance(toggle);
        if (!dropdown?._menu) return false;

        const open = dropdown._menu.classList.contains('show');
        if (event.key === 'Escape' && open) {
            event.preventDefault();
            dropdown.hide();
            toggle.focus({ preventScroll: true });
            return true;
        }

        // Only apply ARIA menu arrow/home/end semantics to actual menus, not disclosure panels (e.g. notification bell).
        const isMenuPattern = toggle.getAttribute('aria-haspopup') === 'menu'
            || dropdown._menu.getAttribute('role') === 'menu';
        if (!isMenuPattern) return false;

        const keys = ['ArrowDown', 'ArrowUp', 'Home', 'End'];
        if (!keys.includes(event.key) || event.target.matches('input, textarea, [contenteditable="true"]')) return false;
        if (!open && (!trigger || !openingWithArrow)) return false;

        event.preventDefault();
        if (!open) dropdown.show();
        const items = [...dropdown._menu.querySelectorAll('a[href], button:not(:disabled), [role="menuitem"]')]
            .filter((item) => item.getClientRects().length && item.getAttribute('aria-disabled') !== 'true');
        if (!items.length) return true;
        const current = items.indexOf(document.activeElement);
        const index = event.key === 'Home' ? 0
            : event.key === 'End' || (event.key === 'ArrowUp' && current <= 0) ? items.length - 1
            : (current + (event.key === 'ArrowUp' ? -1 : 1)) % items.length;
        items[index]?.focus();
        return true;
    }

    static closeAll(exceptToggle = null) {
        let closedAny = false;
        document.querySelectorAll('.dropdown-menu.show').forEach((menu) => {
            if (exceptToggle && menu.contains(exceptToggle)) {
                return;
            }
            const container = menu.closest('.dropdown, .btn-group, .nav-item, [data-fc-dropdown]') || menu.parentElement;
            const toggle = container?.querySelector(':scope > [data-bs-toggle="dropdown"], :scope > [data-fc-toggle="dropdown"], :scope > .dropdown-toggle')
                || container?.querySelector('[data-bs-toggle="dropdown"], [data-fc-toggle="dropdown"], .dropdown-toggle');
            if (toggle && toggle === exceptToggle) {
                return;
            }
            closedAny = true;
            const instance = Dropdown.getInstance(toggle);
            if (instance) instance.hide();
            else {
                menu.classList.remove('show');
                toggle?.classList.remove('show');
                toggle?.setAttribute('aria-expanded', 'false');
            }
        });
        return closedAny;
    }
}

