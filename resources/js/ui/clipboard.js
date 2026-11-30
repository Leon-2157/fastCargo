import { t } from './i18n.js';

let initialized = false;

function fallbackExecCopy(text) {
    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', 'true');
    textarea.style.cssText = 'position:fixed;top:-9999px;left:-9999px;opacity:0;';
    document.body.appendChild(textarea);
    textarea.select();
    textarea.setSelectionRange(0, text.length);

    let ok = false;
    try {
        ok = document.execCommand('copy');
    } catch {
        ok = false;
    } finally {
        document.body.removeChild(textarea);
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
    const originalHtml = targetNode.innerHTML;
    const copiedLabel = triggerEl.getAttribute('data-copied-text') || t('clipboard.copied', 'Copied');

    triggerEl.dataset.fcCopying = '1';
    triggerEl.classList.add('is-copied');
    if (labelTarget) {
        targetNode.textContent = copiedLabel;
    } else {
        targetNode.innerHTML = `<i class="fas fa-check mr-1" aria-hidden="true"></i>${copiedLabel}`;
    }

    window.setTimeout(() => {
        targetNode.innerHTML = originalHtml;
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

    if (ok && triggerEl) {
        showCopiedFeedback(triggerEl);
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
