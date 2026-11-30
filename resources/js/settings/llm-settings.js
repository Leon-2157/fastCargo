import { ALERT_TONES, byId, escapeHtml, bindOnce, withBusyButton, postJson } from './settings-helpers.js';
import { t } from '../ui/i18n.js';

export function focusTestButton() {
    const btnTestAi = byId('btnTestAiConnection');
    if (!btnTestAi) return;
    btnTestAi.scrollIntoView({ behavior: 'smooth', block: 'center' });
    btnTestAi.focus();
}

export function initLlmSettings(ctx = {}) {
    const headers = { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ctx.csrfToken || '', Accept: 'application/json' };
    const updateUrl = ctx.updateUrl || '/settings';
    const aiTestUrl = ctx.aiTestUrl || '/settings/ai/test';
    const aiModelsAddUrl = ctx.aiModelsAddUrl || '/settings/ai/models';
    const aiModelsDeleteUrl = ctx.aiModelsDeleteUrl || '/settings/ai/models';

    const providerSelect = byId('ai_provider_select');
    const primarySection = byId('aiSectionPrimaryLlm');
    const customSection = byId('aiSectionCustom');
    const btnSaveAi = byId('btnSaveAiSettings');
    const btnTestAi = byId('btnTestAiConnection');
    const testFeedback = byId('aiTestFeedback');
    const formAiSettings = byId('formAiSettings');

    let aiFormIsDirty = false;
    let aiConnectionVerified = true;
    const credentialFields = Array.from(formAiSettings?.querySelectorAll('[name$="_api_key"], [name$="_base_url"]') || []);
    const originalCredentials = new Map(credentialFields.map((field) => [field, field.value]));

    const applyProviderView = (view) => {
        const isPrimary = view === 'rest_llm' || view === 'gemini';
        primarySection?.classList.toggle('d-none', !isPrimary);
        customSection?.classList.toggle('d-none', isPrimary);
    };

    const updateSaveButtonState = () => {
        if (!btnSaveAi) return;
        const changedCredentials = credentialFields.some((field) => field.value.trim() && field.value !== originalCredentials.get(field));
        const blocked = changedCredentials && !aiConnectionVerified;
        btnSaveAi.classList.toggle('fc-btn-ghost', blocked);
        btnSaveAi.classList.toggle('opacity-60', blocked);
        btnSaveAi.classList.toggle('cursor-not-allowed', blocked);
        btnSaveAi.classList.toggle('fc-btn-primary', !blocked);
        btnSaveAi.toggleAttribute('disabled', blocked);
        if (blocked) btnSaveAi.setAttribute('title', t('settings.ai.verify_before_save', 'Check the connection before saving configuration changes'));
        else btnSaveAi.removeAttribute('title');
    };

    const showFeedback = (variant, iconClass, title, message) => {
        if (!testFeedback) return;
        testFeedback.className = `alert flex items-start gap-2 rounded-xl border px-3.5 py-2.5 text-xs mb-4 ${ALERT_TONES[variant] || ALERT_TONES.info}`;
        const prefix = title ? `<strong>${escapeHtml(title)}:</strong> ` : '';
        testFeedback.innerHTML = `<i class="${iconClass} mt-0.5 shrink-0" aria-hidden="true"></i> <span>${prefix}${escapeHtml(message)}</span>`;
        testFeedback.classList.remove('d-none');
    };

    const isPrimaryEngine = (engine) => engine === 'native_rest_llm' || engine === 'google_gemini_api';
    const engineList = (engine) => byId(isPrimaryEngine(engine) ? 'dropdownPrimaryModelList' : 'dropdownCustomModelList');

    if (providerSelect) applyProviderView(providerSelect.value);

    bindOnce(providerSelect, 'change', () => {
        applyProviderView(providerSelect.value);
        testFeedback?.classList.add('d-none');
    });

    document.querySelectorAll('.ai-dirty-tracker').forEach((el) => {
        bindOnce(el, 'input', () => {
            aiFormIsDirty = true;
            if (credentialFields.includes(el)) aiConnectionVerified = false;
            updateSaveButtonState();
        });
    });

    bindOnce(byId('btnSwitchEngine'), 'click', (e) => {
        if (!aiFormIsDirty) return;
        e.preventDefault();
        window.bootstrap?.Modal?.getOrCreateInstance(byId('unsavedAiChangesModal'))?.show();
    });

    bindOnce(byId('btnConfirmSwitchAnyway'), 'click', () => {
        aiFormIsDirty = false;
        byId('aiSwitchForm')?.submit();
    });

    bindOnce(formAiSettings, 'submit', async (e) => {
        e.preventDefault();
        if (!btnSaveAi || btnSaveAi.disabled) return;
        await withBusyButton(btnSaveAi, t('settings.common.saving', 'Saving...'), async () => {
            const payload = Object.fromEntries(new FormData(formAiSettings).entries());
            delete payload._method;
            delete payload._token;
            try {
                const { data } = await postJson(updateUrl, 'PUT', headers, payload);
                if (data.success) {
                    showFeedback('success', 'fas fa-check-circle text-emerald-glow', t('settings.common.saved', 'Saved'), data.message || t('settings.ai.saved_message', 'AI configuration settings saved successfully.'));
                    aiFormIsDirty = false;
                    credentialFields.forEach((field) => originalCredentials.set(field, field.value));
                    updateSaveButtonState();
                } else {
                    showFeedback('danger', 'fas fa-times-circle text-crimson-glow', t('settings.common.failed', 'Failed'), data.message || t('settings.ai.save_failed', 'Failed to save configuration.'));
                }
            } catch (err) {
                showFeedback('danger', 'fas fa-exclamation-triangle text-crimson-glow', t('settings.common.error', 'Error'), err.message || t('settings.common.server_unreachable', 'Failed to contact server.'));
            }
        });
    });

    bindOnce(btnTestAi, 'click', async () => {
        await withBusyButton(btnTestAi, t('settings.ai.verifying', 'Verifying...'), async () => {
            showFeedback('info', 'fas fa-circle-notch fa-spin text-cyan-glow', '', t('settings.ai.contacting_endpoint', 'Contacting AI endpoint for real-time verification...'));
            const val = (id) => byId(id)?.value || '';
            try {
                const { data } = await postJson(aiTestUrl, 'POST', headers, {
                    provider: providerSelect ? providerSelect.value : 'rest_llm',
                    rest_llm_api_key: val('rest_llm_api_key'),
                    rest_llm_model: val('rest_llm_model'),
                    custom_ai_provider_name: val('custom_ai_provider_name'),
                    custom_ai_base_url: val('custom_ai_base_url'),
                    custom_ai_api_key: val('custom_ai_api_key'),
                    custom_ai_model: val('custom_ai_model'),
                });
                aiConnectionVerified = Boolean(data.success);
                showFeedback(
                    data.success ? 'success' : 'danger',
                    data.success ? 'fas fa-check-circle text-emerald-glow' : 'fas fa-times-circle text-crimson-glow',
                    data.success ? t('settings.ai.connected', 'Connected') : t('settings.ai.connection_failed', 'Connection Failed'),
                    data.message
                );
            } catch (err) {
                aiConnectionVerified = false;
                showFeedback('danger', 'fas fa-exclamation-triangle text-crimson-glow', t('settings.common.error', 'Error'), err.message || t('settings.common.server_unreachable', 'Failed to contact server.'));
            } finally {
                updateSaveButtonState();
            }
        });
    });

    function selectAiModel(engine, modelName, completion, output, max) {
        const isPrimary = isPrimaryEngine(engine);
        const input = byId(isPrimary ? 'rest_llm_model' : 'custom_ai_model');
        const label = byId(isPrimary ? 'rest_llm_model_label' : 'custom_ai_model_label');
        if (input) {
            input.value = modelName;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (label) label.textContent = modelName;
        engineList(engine)?.querySelectorAll('.model-item a').forEach((a) => {
            const active = a.dataset.model === modelName;
            a.classList.toggle('bg-cyan-glow/15', active);
            a.classList.toggle('text-cyan-glow', active);
            a.classList.toggle('font-semibold', active);
            a.classList.toggle('text-ink-secondary', !active);
        });
        if (!isPrimary) {
            [['custom_ai_max_completion_tokens', completion], ['custom_ai_max_output_tokens', output], ['custom_ai_max_tokens', max]].forEach(([id, v]) => {
                if (v && byId(id)) byId(id).value = v;
            });
        }
        aiFormIsDirty = true;
        updateSaveButtonState();
    }

    function syncExternalAiSelects(engine, modelName, add) {
        const optVal = `${engine}::${modelName}`;
        const engineLabel = isPrimaryEngine(engine)
            ? t('settings.ai.primary_rest_llm', 'Primary REST LLM')
            : t('settings.ai.openai_compatible', 'OpenAI Compatible');
        const optLabel = `[${engineLabel}] ${modelName}`;
        ['wa_ai_provider', 'mail_ai_provider'].forEach((id) => {
            const sel = byId(id);
            if (!sel) return;
            if (add) {
                const opt = document.createElement('option');
                opt.value = optVal;
                opt.textContent = optLabel;
                sel.appendChild(opt);
                return;
            }
            const wasSelected = sel.value === optVal;
            Array.from(sel.options).forEach((o, i) => { if (o.value === optVal) sel.remove(i); });
            if (wasSelected) { sel.value = 'default'; sel.dispatchEvent(new Event('change')); }
        });
    }

    const modalAddAiEl = byId('modalAddAiModel');
    const btnSubmitAddAi = byId('btnSubmitAddAiModel');
    const modalAddAiAlert = byId('modalAddAiAlert');
    const setModalAlert = (msg) => {
        if (!modalAddAiAlert) return;
        modalAddAiAlert.textContent = msg || '';
        modalAddAiAlert.classList.toggle('d-none', !msg);
    };
    bindOnce(byId('formAddAiModel'), 'submit', (e) => { e.preventDefault(); btnSubmitAddAi?.click(); });
    bindOnce(modalAddAiEl, 'shown.bs.modal', () => byId('new_model_name')?.focus());

    function openAddAiModelModal(engine) {
        const resolved = engine || ((providerSelect?.value === 'rest_llm' || providerSelect?.value === 'gemini') ? 'native_rest_llm' : 'openai_compatible');
        const titleEl = byId('modalAddAiTitleText');
        const engineLabel = isPrimaryEngine(resolved)
            ? t('settings.ai.primary_rest_llm', 'Primary REST LLM')
            : t('settings.ai.openai_compatible', 'OpenAI Compatible');
        if (titleEl) titleEl.textContent = t('settings.ai.add_model_title', 'Add New AI Model (:engine)', { engine: engineLabel });
        [['add_model_target_engine', resolved], ['new_model_name', ''], ['new_model_completion_tokens', '4096'], ['new_model_output_tokens', '2048'], ['new_model_max_tokens', '8192']].forEach(([id, v]) => {
            if (byId(id)) byId(id).value = v;
        });
        setModalAlert('');
        window.bootstrap?.Modal?.getOrCreateInstance(modalAddAiEl)?.show();
    }

    bindOnce(byId('btnAddPrimaryModel'), 'click', () => openAddAiModelModal('native_rest_llm'));
    bindOnce(byId('btnAddCustomModel'), 'click', () => openAddAiModelModal('openai_compatible'));

    bindOnce(btnSubmitAddAi, 'click', async () => {
        const engine = byId('add_model_target_engine')?.value || 'openai_compatible';
        const modelName = byId('new_model_name')?.value.trim() || '';
        if (!modelName) { setModalAlert(t('settings.ai.model_required', 'Model identifier is required.')); return; }

        await withBusyButton(btnSubmitAddAi, t('settings.common.saving', 'Saving...'), async () => {
            const completionVal = parseInt(byId('new_model_completion_tokens')?.value, 10) || 4096;
            const outputVal = parseInt(byId('new_model_output_tokens')?.value, 10) || 2048;
            const maxVal = parseInt(byId('new_model_max_tokens')?.value, 10) || 8192;
            try {
                const { ok, data } = await postJson(aiModelsAddUrl, 'POST', headers, { engine, model: modelName, completion_tokens: completionVal, output_tokens: outputVal, max_tokens: maxVal });
                if (!ok || !data.success) { setModalAlert(data?.message || t('settings.ai.add_model_failed', 'Failed to add model.')); return; }
                const targetList = engineList(engine);
                if (targetList) {
                    const li = document.createElement('li');
                    li.className = 'flex items-center justify-between gap-1 px-1 py-0.5 model-item';
                    li.dataset.engine = engine;
                    li.dataset.model = modelName;
                    const esc = escapeHtml(modelName);
                    const eng = escapeHtml(engine);
                    const removeAria = escapeHtml(t('settings.ai.remove_model_aria', 'Remove model :model', { model: modelName }));
                    li.innerHTML = `<a class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs text-ink-secondary hover:bg-surface-2 hover:text-ink-primary transition" href="#" data-action="select-model" data-engine="${eng}" data-model="${esc}" data-completion="${completionVal}" data-output="${outputVal}" data-max="${maxVal}"><span class="truncate">${esc}</span></a><button type="button" class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition btn-delete-ai-model" data-action="delete-model" data-engine="${eng}" data-model="${esc}" title="${removeAria}" aria-label="${removeAria}"><i class="fas fa-trash-alt" aria-hidden="true"></i></button>`;
                    targetList.appendChild(li);
                    selectAiModel(engine, modelName, completionVal, outputVal, maxVal);
                }
                syncExternalAiSelects(engine, modelName, true);
                window.bootstrap?.Modal?.getOrCreateInstance(modalAddAiEl)?.hide();
            } catch (err) {
                setModalAlert(err.message || t('settings.common.system_error', 'System error occurred.'));
            }
        });
    });

    async function deleteAiModel(engine, modelName) {
        const targetList = engine && modelName ? engineList(engine) : null;
        if (!targetList) return;
        if (targetList.querySelectorAll('.model-item').length <= 1) { alert(t('settings.ai.cannot_delete_last', 'Cannot delete the last remaining model for this engine.')); return; }
        if (!confirm(t('settings.ai.confirm_remove_model', 'Remove model ":model" from registry?', { model: modelName }))) return;

        const deleteBtns = targetList.querySelectorAll('button[data-action="delete-model"]');
        deleteBtns.forEach((b) => { b.disabled = true; });
        try {
            const { ok, data } = await postJson(aiModelsDeleteUrl, 'DELETE', headers, { engine, model: modelName });
            if (!ok || !data.success) { alert(data?.message || t('settings.ai.remove_model_failed', 'Failed to remove model.')); return; }
            const removedActive = byId(isPrimaryEngine(engine) ? 'rest_llm_model' : 'custom_ai_model')?.value === modelName;
            targetList.querySelectorAll('.model-item').forEach((item) => { if (item.dataset.model === modelName) item.remove(); });
            if (removedActive) {
                const first = targetList.querySelector('.model-item');
                const link = first?.querySelector('[data-action="select-model"]');
                if (first) {
                    const dirtyBeforeRegistryChange = aiFormIsDirty;
                    selectAiModel(engine, data.fallback_model || first.dataset.model, link?.dataset.completion || 4096, link?.dataset.output || 2048, link?.dataset.max || 8192);
                    aiFormIsDirty = dirtyBeforeRegistryChange;
                    updateSaveButtonState();
                }
            }
            syncExternalAiSelects(engine, modelName, false);
        } catch (err) {
            alert(err.message || t('settings.common.server_comm_error', 'Server communication error.'));
        } finally {
            deleteBtns.forEach((b) => { b.disabled = false; });
        }
    }

    ['dropdownPrimaryModelList', 'dropdownCustomModelList'].forEach((listId) => {
        bindOnce(byId(listId), 'click', (e) => {
            const deleteBtn = e.target.closest('[data-action="delete-model"]');
            if (deleteBtn) { e.preventDefault(); e.stopPropagation(); deleteAiModel(deleteBtn.dataset.engine, deleteBtn.dataset.model); return; }
            const selectLink = e.target.closest('[data-action="select-model"]');
            if (!selectLink) return;
            e.preventDefault();
            selectAiModel(selectLink.dataset.engine, selectLink.dataset.model, selectLink.dataset.completion, selectLink.dataset.output, selectLink.dataset.max);
            const toggleBtn = byId(isPrimaryEngine(selectLink.dataset.engine) ? 'dropdownPrimaryModelBtn' : 'dropdownCustomModelBtn');
            if (toggleBtn) window.bootstrap?.Dropdown?.getInstance(toggleBtn)?.hide();
        });
    });

    [['btnDeletePrimaryModel', 'native_rest_llm', 'rest_llm_model'], ['btnDeleteCustomModel', 'openai_compatible', 'custom_ai_model']].forEach(([btnId, eng, inputId]) => {
        bindOnce(byId(btnId), 'click', () => { const v = byId(inputId)?.value; if (v) deleteAiModel(eng, v); });
    });
}
