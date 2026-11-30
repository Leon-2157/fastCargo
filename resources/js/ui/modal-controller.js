const modalInstances = new WeakMap();
const dropdownInstances = new WeakMap();
let backdropEl = null;
let initialized = false;

function resolveTargetElement(trigger, attrPrefix = 'bs') {
    const selector =
        trigger.getAttribute(`data-${attrPrefix}-target`) ||
        trigger.getAttribute('data-fc-target') ||
        trigger.getAttribute('data-fc-modal-target') ||
        trigger.getAttribute('href');
    if (!selector || selector === '#' || !selector.startsWith('#')) {
        return null;
    }
    return document.querySelector(selector);
}

function getOrCreateBackdrop() {
    if (backdropEl && backdropEl.isConnected) {
        return backdropEl;
    }
    backdropEl = document.createElement('div');
    backdropEl.className = 'modal-backdrop fade show';
    backdropEl.setAttribute('data-fc-modal-backdrop', '1');
    return backdropEl;
}

function removeBackdropIfIdle() {
    if (document.querySelector('.modal.show')) {
        return;
    }
    document.body.classList.remove('modal-open');
    document.body.style.removeProperty('overflow');
    if (backdropEl && backdropEl.parentNode) {
        backdropEl.parentNode.removeChild(backdropEl);
    }
}

function dispatchModalEvent(el, name, cancelable = false) {
    return el.dispatchEvent(new CustomEvent(name, { bubbles: true, cancelable }));
}

export class Modal {
    constructor(element, config = {}) {
        this._element = element;
        const rawBackdrop = element?.getAttribute?.('data-bs-backdrop') || element?.getAttribute?.('data-fc-backdrop');
        const attrBackdrop = rawBackdrop === 'false' ? false : rawBackdrop === 'true' ? true : (rawBackdrop || undefined);
        this._config = {
            backdrop: config.backdrop !== undefined ? config.backdrop : (attrBackdrop !== undefined ? attrBackdrop : true),
            keyboard: element?.getAttribute?.('data-bs-keyboard') !== 'false' && config.keyboard !== false,
        };
        this._isShown = element?.classList.contains('show') || false;
        if (element) {
            modalInstances.set(element, this);
        }
    }

    static getInstance(element) {
        return element ? modalInstances.get(element) || null : null;
    }

    static getOrCreateInstance(element, config = {}) {
        if (!element) {
            return null;
        }
        return modalInstances.get(element) || new Modal(element, config);
    }

    show() {
        if (!this._element || this._isShown) {
            return;
        }
        if (!dispatchModalEvent(this._element, 'show.bs.modal', true)) {
            return;
        }

        document.querySelectorAll('.modal.show').forEach((openModal) => {
            if (openModal !== this._element) {
                Modal.getOrCreateInstance(openModal)?.hide();
            }
        });

        this._isShown = true;
        if (this._element.parentElement !== document.body) {
            document.body.appendChild(this._element);
        }
        if (this._config.backdrop !== false) {
            const bd = getOrCreateBackdrop();
            if (!bd.isConnected) {
                document.body.appendChild(bd);
            }
        }
        document.body.classList.add('modal-open');
        document.body.style.overflow = 'hidden';

        this._element.style.display = 'block';
        this._element.setAttribute('aria-modal', 'true');
        this._element.setAttribute('role', 'dialog');
        this._element.removeAttribute('aria-hidden');
        this._element.classList.add('show');

        const focusTarget = this._element.querySelector('[autofocus], input:not([type="hidden"]), button, [tabindex]');
        if (focusTarget && typeof focusTarget.focus === 'function') {
            focusTarget.focus({ preventScroll: true });
        }

        queueMicrotask(() => {
            if (this._isShown) {
                dispatchModalEvent(this._element, 'shown.bs.modal', false);
            }
        });
    }

    hide() {
        if (!this._element || (!this._isShown && !this._element.classList.contains('show'))) {
            return;
        }
        if (!dispatchModalEvent(this._element, 'hide.bs.modal', true)) {
            return;
        }

        this._isShown = false;
        this._element.classList.remove('show');
        this._element.style.display = 'none';
        this._element.setAttribute('aria-hidden', 'true');
        this._element.removeAttribute('aria-modal');
        removeBackdropIfIdle();
        dispatchModalEvent(this._element, 'hidden.bs.modal', false);
    }

    toggle() {
        if (this._isShown || this._element?.classList.contains('show')) {
            this.hide();
        } else {
            this.show();
        }
    }

    dispose() {
        if (this._element) {
            modalInstances.delete(this._element);
        }
    }
}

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
        if (!this._element || !this._menu) {
            return;
        }
        Dropdown.closeAll(this._element);
        this._element.classList.add('show');
        this._element.setAttribute('aria-expanded', 'true');
        this._menu.classList.add('show');
    }

    hide() {
        if (!this._element || !this._menu) {
            return;
        }
        this._element.classList.remove('show');
        this._element.setAttribute('aria-expanded', 'false');
        this._menu.classList.remove('show');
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

    static closeAll(exceptToggle = null) {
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
            menu.classList.remove('show');
            if (toggle) {
                toggle.classList.remove('show');
                toggle.setAttribute('aria-expanded', 'false');
            }
        });
    }
}

export function initModalController() {
    window.bootstrap = Object.assign(window.bootstrap || {}, { Modal, Dropdown });

    if (initialized) {
        return;
    }
    initialized = true;

    document.addEventListener('submit', (event) => {
        if (event.target.matches('.modal form[action="#"]')) event.preventDefault();
    });
    const reopen = document.querySelector('.modal[data-fc-reopen="1"]');
    if (reopen) Modal.getOrCreateInstance(reopen)?.show();

    document.addEventListener('click', (event) => {
        const dismissBtn = event.target.closest('[data-bs-dismiss="modal"], [data-fc-dismiss="modal"]');
        if (dismissBtn) {
            const modalEl = dismissBtn.closest('.modal') || resolveTargetElement(dismissBtn);
            if (modalEl) {
                event.preventDefault();
                Modal.getOrCreateInstance(modalEl)?.hide();
            }
            return;
        }

        const openBtn = event.target.closest('[data-bs-toggle="modal"], [data-fc-toggle="modal"], [data-fc-modal-open]');
        if (openBtn) {
            const modalEl = resolveTargetElement(openBtn);
            if (modalEl) {
                event.preventDefault();
                Modal.getOrCreateInstance(modalEl)?.show();
            }
            return;
        }

        const activeModal = event.target.classList?.contains('modal') && event.target.classList.contains('show')
            ? event.target
            : (event.target.classList?.contains('modal-backdrop')
                ? Array.from(document.querySelectorAll('.modal.show')).pop() || null
                : null);
        if (activeModal) {
            const instance = Modal.getOrCreateInstance(activeModal);
            if (instance && instance._config.backdrop === true) {
                instance.hide();
            }
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }
        const openModals = Array.from(document.querySelectorAll('.modal.show'));
        const topModal = openModals[openModals.length - 1];
        if (!topModal) {
            return;
        }
        const instance = Modal.getOrCreateInstance(topModal);
        if (instance && instance._config.keyboard) {
            instance.hide();
        }
    });
}
