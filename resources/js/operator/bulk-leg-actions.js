export function initBulkLegActions() {
    const bar = document.getElementById('bulkLegActionBar');
    const selectAll = document.getElementById('bulkSelectAllLegs');
    const countEl = document.getElementById('bulkSelectedCount');
    const hiddenInputs = document.getElementById('bulkLegHiddenInputs');
    const manifestSelect = document.getElementById('bulkManifestSelect');
    const actionInput = document.getElementById('bulkActionInput');
    const form = document.getElementById('bulkLegActionForm');
    if (!bar || !form || bar.dataset.fcBulkBound === '1') {
        return;
    }
    bar.dataset.fcBulkBound = '1';

    const getCheckboxes = () => Array.from(document.querySelectorAll('[data-bulk-leg-checkbox]'));

    const syncState = () => {
        const selected = getCheckboxes().filter((cb) => cb.checked).map((cb) => cb.value);
        if (countEl) countEl.textContent = String(selected.length);
        bar.classList.toggle('hidden', selected.length === 0);
        if (hiddenInputs) {
            hiddenInputs.innerHTML = selected
                .map((id) => `<input type="hidden" name="leg_ids[]" value="${id}">`)
                .join('');
        }
    };

    selectAll?.addEventListener('change', () => {
        getCheckboxes().forEach((cb) => {
            cb.checked = Boolean(selectAll.checked);
        });
        syncState();
    });

    getCheckboxes().forEach((cb) => {
        cb.addEventListener('change', syncState);
    });

    bar.querySelectorAll('[data-bulk-submit-action]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const action = btn.getAttribute('data-bulk-submit-action');
            if (!action || !actionInput) return;
            if (action === 'assign_manifest' && (!manifestSelect || !manifestSelect.value)) {
                manifestSelect?.focus();
                return;
            }
            actionInput.value = action;
            form.submit();
        });
    });

    syncState();
}

