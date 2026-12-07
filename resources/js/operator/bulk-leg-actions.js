import { t } from '../ui/i18n.js';

export function initBulkLegActions() {
    const bar = document.getElementById('bulkLegActionBar');
    const selectAll = document.getElementById('bulkSelectAllLegs');
    const countEl = document.getElementById('bulkSelectedCount');
    const hiddenInputs = document.getElementById('bulkLegHiddenInputs');
    const manifestSelect = document.getElementById('bulkManifestSelect');
    const actionInput = document.getElementById('bulkActionInput');
    const form = document.getElementById('bulkLegActionForm');
    const inlineAlert = document.getElementById('bulkActionInlineAlert');
    if (!bar || !form || bar.dataset.fcBulkBound === '1') {
        return;
    }
    bar.dataset.fcBulkBound = '1';

    const getCheckboxes = () => Array.from(document.querySelectorAll('[data-bulk-leg-checkbox]'));
    const getVisibleCheckboxes = () => getCheckboxes().filter((cb) => !cb.disabled && !cb.closest('.hidden'));

    const clearInlineAlert = () => {
        if (inlineAlert) {
            inlineAlert.textContent = '';
            inlineAlert.classList.add('hidden');
        }
        manifestSelect?.classList.remove('ring-2', 'ring-[#EF4444]', 'border-[#EF4444]');
    };

    const showInlineAlert = (message) => {
        if (!inlineAlert) return;
        inlineAlert.textContent = message;
        inlineAlert.classList.remove('hidden');
    };

    const updateActionButtons = (selectedCheckboxes) => {
        const manifestOptions = manifestSelect ? Array.from(manifestSelect.options).filter((option) => option.value) : [];
        let hasCompatibleManifest = false;
        for (const option of manifestOptions) {
            const compatible = selectedCheckboxes.some(({ dataset }) => {
                if (dataset.bulkCanAssign !== '1'
                    || dataset.bulkOrigin !== option.dataset.origin
                    || dataset.bulkDestination !== option.dataset.destination
                    || (option.dataset.mode && option.dataset.mode !== dataset.bulkMode)) {
                    return false;
                }
                if (['DANGEROUS_GOODS', 'HAZMAT'].includes(dataset.bulkCargoType)) {
                    return option.dataset.segregation === 'HAZMAT_CERTIFIED';
                }
                return dataset.bulkCargoType !== 'REEFER_PERISHABLE' || option.dataset.segregation === 'REEFER_COLD_CHAIN';
            });
            option.hidden = !compatible;
            option.disabled = !compatible;
            hasCompatibleManifest ||= compatible;
        }
        if (manifestSelect?.selectedOptions[0]?.disabled) {
            manifestSelect.value = '';
        }
        const canDispatch = selectedCheckboxes.some((cb) => cb.dataset.bulkCanDispatch === '1');
        const canReceive = selectedCheckboxes.some((cb) => cb.dataset.bulkCanReceive === '1');
        const canAssign = hasCompatibleManifest;

        const rules = {
            dispatch_batch: {
                enabled: canDispatch,
                reason: t('bulk.disabled_dispatch', 'None of the selected legs are ready to dispatch.'),
            },
            mark_received: {
                enabled: canReceive,
                reason: t('bulk.disabled_receive', 'Only IN TRANSIT or ARRIVED HUB non-final legs can be marked received.'),
            },
            assign_manifest: {
                enabled: canAssign,
                reason: manifestOptions.length
                    ? t('bulk.no_matching_manifests', 'No open manifest matches the selected legs.')
                    : t('bulk.no_preparing_manifests', 'No open preparing manifests available.'),
            },
        };

        bar.querySelectorAll('[data-bulk-submit-action]').forEach((btn) => {
            const action = btn.getAttribute('data-bulk-submit-action');
            const rule = action ? rules[action] : null;
            if (!rule) return;
            btn.disabled = !rule.enabled;
            btn.setAttribute('aria-disabled', String(!rule.enabled));
            btn.classList.toggle('opacity-45', !rule.enabled);
            btn.classList.toggle('cursor-not-allowed', !rule.enabled);
            btn.title = rule.enabled ? '' : rule.reason;
        });

        if (manifestSelect) {
            manifestSelect.disabled = !canAssign;
            manifestSelect.classList.toggle('opacity-50', !canAssign);
        }
    };

    const syncState = () => {
        clearInlineAlert();
        const visible = getVisibleCheckboxes();
        const selected = visible.filter((cb) => cb.checked);
        const selectedIds = selected.map((cb) => cb.value);

        if (countEl) countEl.textContent = String(selectedIds.length);
        const legsPanelHidden = Boolean(document.querySelector('[data-op-panel="legs"]')?.classList.contains('hidden'));
        bar.classList.toggle('hidden', legsPanelHidden || selectedIds.length === 0);

        if (hiddenInputs) {
            hiddenInputs.replaceChildren(...selectedIds.map((id) => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'leg_ids[]';
                input.value = id;
                return input;
            }));
        }

        if (selectAll) {
            selectAll.disabled = visible.length === 0;
            selectAll.checked = visible.length > 0 && selected.length === visible.length;
            selectAll.indeterminate = selected.length > 0 && selected.length < visible.length;
        }

        updateActionButtons(selected);
    };

    selectAll?.addEventListener('change', () => {
        const checked = Boolean(selectAll.checked);
        getVisibleCheckboxes().forEach((cb) => {
            cb.checked = checked;
        });
        syncState();
    });

    document.addEventListener('change', (event) => {
        if (event.target.matches('[data-bulk-leg-checkbox]')) syncState();
    });

    manifestSelect?.addEventListener('change', clearInlineAlert);
    document.addEventListener('fastcargo:bulk-legs-sync', syncState);

    bar.querySelectorAll('[data-bulk-submit-action]').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (btn.disabled) return;
            const action = btn.getAttribute('data-bulk-submit-action');
            if (!action || !actionInput) return;
            if (action === 'assign_manifest' && (!manifestSelect || !manifestSelect.value)) {
                showInlineAlert(t('bulk.select_manifest_required', 'Select a preparing manifest from the dropdown before assigning.'));
                manifestSelect?.classList.add('ring-2', 'ring-[#EF4444]', 'border-[#EF4444]');
                manifestSelect?.focus();
                return;
            }
            actionInput.value = action;
            form.submit();
        });
    });

    syncState();
}

