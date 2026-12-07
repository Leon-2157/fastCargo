import { Dropdown } from './dropdown-controller.js';
import { statusRegion } from './announce-status.js';

export { Dropdown };

const modalInstances = new WeakMap();
let backdropPress = null;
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

function dispatchModalEvent(el, name, cancelable = false) {
    return el.dispatchEvent(new CustomEvent(name, { bubbles: true, cancelable }));
}

function isInsideDialogClientArea(dialog, event) {
    if (event.target !== dialog || !dialog.matches('dialog.modal[open]')) {
        return false;
    }
    const rect = dialog.getBoundingClientRect();
    // Ignore vertical/horizontal scrollbar interactions on tall full-viewport <dialog> elements.
    return event.clientX >= rect.left
        && event.clientX < rect.left + dialog.clientWidth
        && event.clientY >= rect.top
        && event.clientY < rect.top + dialog.clientHeight;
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
        this._onCancel = (event) => {
            event.preventDefault();
            if (this._config.keyboard) this.hide();
        };
        this._onClose = () => {
            if (!this._element?.open) this._finishClose();
        };
        if (element) {
            modalInstances.set(element, this);
            element.addEventListener('cancel', this._onCancel);
            element.addEventListener('close', this._onClose);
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

    show(trigger = document.activeElement) {
        if (!this._element?.isConnected || this._isShown || this._element.open) {
            return;
        }
        if (!dispatchModalEvent(this._element, 'show.bs.modal', true)) {
            return;
        }

        for (const openModal of document.querySelectorAll('dialog.modal[open]')) {
            Modal.getOrCreateInstance(openModal)?.hide();
            if (openModal.open) return;
        }

        trigger?.focus({ preventScroll: true });
        this._element.classList.add('show');
        if (!this._config.keyboard) {
            this._element.setAttribute('closedby', 'none');
        } else {
            this._element.removeAttribute('closedby');
        }
        this._element.classList.toggle('fc-modal-no-backdrop', this._config.backdrop === false);
        statusRegion(this._element);
        this._element.showModal();
        this._isShown = true;
        queueMicrotask(() => {
            if (this._element.open) dispatchModalEvent(this._element, 'shown.bs.modal');
        });
    }

    hide() {
        if (!this._element?.open || !dispatchModalEvent(this._element, 'hide.bs.modal', true)) {
            return;
        }
        this._element.close();
        this._finishClose();
    }

    _finishClose() {
        if (!this._isShown) return;
        this._isShown = false;
        this._element.classList.remove('show');
        dispatchModalEvent(this._element, 'hidden.bs.modal');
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
            this._element.removeEventListener('cancel', this._onCancel);
            this._element.removeEventListener('close', this._onClose);
            modalInstances.delete(this._element);
        }
    }
}

export function initModalController() {
    window.bootstrap = Object.assign(window.bootstrap || {}, { Modal, Dropdown });

    const reopen = document.querySelector('dialog.modal[data-fc-reopen="1"]');
    if (reopen) {
        reopen.removeAttribute('data-fc-reopen');
        Modal.getOrCreateInstance(reopen)?.show();
    }

    if (initialized) return;
    initialized = true;

    document.addEventListener('pointerdown', (event) => {
        backdropPress = isInsideDialogClientArea(event.target, event) ? event.target : null;
    });
    document.addEventListener('pointerup', (event) => {
        const pressed = backdropPress;
        backdropPress = null;
        if (pressed && isInsideDialogClientArea(pressed, event)) {
            const instance = Modal.getInstance(pressed);
            if (instance?._config.backdrop === true) instance.hide();
        }
    });
    document.addEventListener('pointercancel', () => { backdropPress = null; });
    document.addEventListener('submit', (event) => {
        if (event.target.matches('.modal form[action="#"]')) event.preventDefault();
    });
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
                Modal.getOrCreateInstance(modalEl)?.show(openBtn);
            }
        }
    });
}
