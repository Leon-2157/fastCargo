import { t } from './i18n.js';
import { announceStatus, statusRegion } from './announce-status.js';

let initialized = false;

function fallbackExecCopy(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', 'true');
    textarea.style.cssText = 'position:fixed;top:-9999px;left:-9999px;opacity:0;';
    const focused = document.activeElement;
    const scope = document.querySelector('dialog:modal') || document.body;
    scope.appendChild(textarea);
    textarea.select();
    textarea.setSelectionRange(0, text.length);

    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    } finally {
        textarea.remove();
        focused?.focus({ preventScroll: true });
    }
    return ok;
}

function showCopiedFeedback(triggerEl) {
    if (!triggerEl || triggerEl.dataset.fcCopying === '1') {
        return;
    }
    const labelTarget = triggerEl.dataset.copyLabelTarget
        ? document.querySelector(triggerEl.dataset.copyLabelTarget)
        : null;
    const targetNode = labelTarget || triggerEl;
    const originalNodes = [...targetNode.childNodes];
    const copiedLabel = triggerEl.getAttribute('data-copied-text') || t('clipboard.copied', 'Copied');

    triggerEl.dataset.fcCopying = '1';
    triggerEl.classList.add('is-copied');
    if (labelTarget) {
        targetNode.textContent = copiedLabel;
    } else {
        const icon = document.createElement('i');
        icon.className = 'fas fa-check mr-1';
        icon.setAttribute('aria-hidden', 'true');
        targetNode.replaceChildren(icon, copiedLabel);
    }

    window.setTimeout(() => {
        targetNode.replaceChildren(...originalNodes);
        triggerEl.classList.remove('is-copied');
        delete triggerEl.dataset.fcCopying;
    }, 1600);
}

function resolveCopyText(triggerEl) {
    const direct = triggerEl.getAttribute('data-copy-value') ?? triggerEl.getAttribute('data-fc-copy') ?? triggerEl.getAttribute('data-wizard-copy');
    if (direct && direct !== 'true' && !direct.startsWith('#')) {
        return direct;
    }
    const targetSelector =
        triggerEl.getAttribute('data-copy-target') ||
        (direct && direct.startsWith('#') ? direct : null);
    if (!targetSelector) {
        return '';
    }
    const target = document.querySelector(targetSelector);
    if (!target) {
        return '';
    }
    return typeof target.value === 'string' ? target.value : (target.textContent || '').trim();
}

export async function copyToClipboard(text, triggerEl = null) {
    const value = String(text ?? '');
    if (!value) {
        return false;
    }

    let ok = false;
    if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
        try {
            await navigator.clipboard.writeText(value);
            ok = true;
        } catch {
            ok = fallbackExecCopy(value);
        }
    } else {
        ok = fallbackExecCopy(value);
    }

    if (triggerEl) {
        const scope = triggerEl.closest('dialog:modal') || document.body;
        if (ok) showCopiedFeedback(triggerEl);
        announceStatus(ok
            ? triggerEl.getAttribute('data-copied-text') || t('clipboard.copied', 'Copied')
            : t('clipboard.failed', 'Could not copy. Select the value and copy it manually.'), scope);
    }
    return ok;
}

export function initClipboard() {
    window.FastCargoClipboard = {
        copyToClipboard,
        initClipboard,
    };

    if (initialized) {
        return;
    }
    initialized = true;
    statusRegion();

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-fc-copy], [data-copy-value], [data-wizard-copy]');
        if (!trigger) {
            return;
        }
        const value = resolveCopyText(trigger);
        if (!value) {
            return;
        }
        event.preventDefault();
        copyToClipboard(value, trigger);
    });
}
