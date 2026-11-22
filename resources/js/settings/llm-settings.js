const STORAGE_KEY = 'fastcargo_ai_selected_view';
const byId = (id) => document.getElementById(id);
const escapeHtml = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);

function bindOnce(el, event, handler) {
    if (!el || el.dataset.fcBound === '1') return;
    el.dataset.fcBound = '1';
    el.addEventListener(event, handler);
}

async function withBusyButton(btn, label, fn) {
    const orig = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> ${label}`;
    try {
        return await fn();
    } finally {
        btn.disabled = false;
        btn.innerHTML = orig;
    }
}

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
    const geminiSection = byId('aiSectionGemini');
    const customSection = byId('aiSectionCustom');
    const btnSaveAi = byId('btnSaveAiSettings');
    const btnTestAi = byId('btnTestAiConnection');
    const testFeedback = byId('aiTestFeedback');
    const formAiSettings = byId('formAiSettings');

    let aiFormIsDirty = false;
    let aiConnectionVerified = true;

    const applyProviderView = (view) => {
        const isGemini = view === 'gemini';
        geminiSection?.classList.toggle('d-none', !isGemini);
        customSection?.classList.toggle('d-none', isGemini);
    };

    const updateSaveButtonState = () => {
        if (!btnSaveAi) return;
        const blocked = aiFormIsDirty && !aiConnectionVerified;
        btnSaveAi.classList.toggle('btn-secondary', blocked);
        btnSaveAi.classList.toggle('btn-primary', !blocked);
        btnSaveAi.toggleAttribute('disabled', blocked);
        if (blocked) btnSaveAi.setAttribute('title', 'Run Test Connection first to verify configuration changes');
        else btnSaveAi.removeAttribute('title');
    };

    const showFeedback = (variant, iconClass, title, message) => {
        if (!testFeedback) return;
        testFeedback.className = `alert alert-${variant} py-2 px-3 small mb-3`;
        const prefix = title ? `<strong>${title}:</strong> ` : '';
        testFeedback.innerHTML = `<i class="${iconClass} me-2"></i> ${prefix}${escapeHtml(message)}`;
        testFeedback.classList.remove('d-none');
    };

    const postJson = async (url, method, body) => {
        const res = await fetch(url, { method, headers, body: JSON.stringify(body) });
        return { ok: res.ok, data: await res.json() };
    };
    const engineList = (engine) => byId(engine === 'google_gemini_api' ? 'dropdownGeminiModelList' : 'dropdownCustomModelList');

    try {
        const savedView = localStorage.getItem(STORAGE_KEY);
        if (providerSelect && (savedView === 'gemini' || savedView === 'custom')) {
            providerSelect.value = savedView;
            applyProviderView(savedView);
        }
    } catch {}

    bindOnce(providerSelect, 'change', () => {
        try { localStorage.setItem(STORAGE_KEY, providerSelect.value); } catch {}
        applyProviderView(providerSelect.value);
        testFeedback?.classList.add('d-none');
    });

    document.querySelectorAll('.ai-dirty-tracker').forEach((el) => {
        bindOnce(el, 'input', () => {
            aiFormIsDirty = true;
            aiConnectionVerified = false;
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
        if (!btnSaveAi) return;
        await withBusyButton(btnSaveAi, 'Saving...', async () => {
            const payload = Object.fromEntries(new FormData(formAiSettings).entries());
            try {
                const { data } = await postJson(updateUrl, 'POST', payload);
                if (data.success) {
                    showFeedback('success', 'fas fa-check-circle', 'Saved', data.message || 'AI configuration settings saved successfully.');
                    aiFormIsDirty = false;
                    updateSaveButtonState();
                } else {
                    showFeedback('danger', 'fas fa-times-circle', 'Failed', data.message || 'Failed to save configuration.');
                }
            } catch (err) {
                showFeedback('danger', 'fas fa-exclamation-triangle', 'Error', err.message || 'Failed to contact server.');
            }
        });
    });

    bindOnce(btnTestAi, 'click', async () => {
        await withBusyButton(btnTestAi, 'Testing...', async () => {
            showFeedback('info', 'fas fa-spinner fa-spin', '', 'Contacting AI endpoint for real-time verification...');
            const val = (id) => byId(id)?.value || '';
            try {
                const { data } = await postJson(aiTestUrl, 'POST', {
                    provider: providerSelect ? providerSelect.value : 'gemini',
                    gemini_api_key: val('gemini_api_key'),
                    gemini_model: val('gemini_model'),
                    custom_ai_provider_name: val('custom_ai_provider_name'),
                    custom_ai_base_url: val('custom_ai_base_url'),
                    custom_ai_api_key: val('custom_ai_api_key'),
                    custom_ai_model: val('custom_ai_model'),
                });
                aiConnectionVerified = Boolean(data.success);
                showFeedback(data.success ? 'success' : 'danger', data.success ? 'fas fa-check-circle' : 'fas fa-times-circle', data.success ? 'Connected' : 'Connection Failed', data.message);
            } catch (err) {
                aiConnectionVerified = false;
                showFeedback('danger', 'fas fa-exclamation-triangle', 'Error', err.message || 'Failed to contact server.');
            } finally {
                updateSaveButtonState();
            }
        });
    });

    function selectAiModel(engine, modelName, completion, output, max) {
        const isGemini = engine === 'google_gemini_api';
        const input = byId(isGemini ? 'gemini_model' : 'custom_ai_model');
        const label = byId(isGemini ? 'gemini_model_label' : 'custom_ai_model_label');
        if (input) {
            input.value = modelName;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (label) label.textContent = modelName;
        engineList(engine)?.querySelectorAll('.model-item a').forEach((a) => {
            const active = a.dataset.model === modelName;
            a.classList.toggle('active', active);
            a.classList.toggle('fw-semibold', active);
        });
        if (!isGemini) {
            [['custom_ai_max_completion_tokens', completion], ['custom_ai_max_output_tokens', output], ['custom_ai_max_tokens', max]].forEach(([id, v]) => {
                if (v && byId(id)) byId(id).value = v;
            });
        }
        aiFormIsDirty = true;
        aiConnectionVerified = false;
        updateSaveButtonState();
    }

    function syncExternalAiSelects(engine, modelName, add) {
        const optVal = `${engine}::${modelName}`;
        const optLabel = `[${engine === 'google_gemini_api' ? 'Google Gemini API' : 'OpenAI Compatible'}] ${modelName}`;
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
        const resolved = engine || (providerSelect?.value === 'gemini' ? 'google_gemini_api' : 'openai_compatible');
        const titleEl = byId('modalAddAiTitleText');
        if (titleEl) titleEl.textContent = `Add New AI Model (${resolved === 'google_gemini_api' ? 'Google Gemini API' : 'OpenAI Compatible'})`;
        [['add_model_target_engine', resolved], ['new_model_name', ''], ['new_model_completion_tokens', '4096'], ['new_model_output_tokens', '2048'], ['new_model_max_tokens', '8192']].forEach(([id, v]) => {
            if (byId(id)) byId(id).value = v;
        });
        setModalAlert('');
        window.bootstrap?.Modal?.getOrCreateInstance(modalAddAiEl)?.show();
    }

    bindOnce(byId('btnAddGeminiModel'), 'click', () => openAddAiModelModal('google_gemini_api'));
    bindOnce(byId('btnAddCustomModel'), 'click', () => openAddAiModelModal('openai_compatible'));

    bindOnce(btnSubmitAddAi, 'click', async () => {
        const engine = byId('add_model_target_engine')?.value || 'openai_compatible';
        const modelName = byId('new_model_name')?.value.trim() || '';
        if (!modelName) { setModalAlert('Model identifier is required.'); return; }

        await withBusyButton(btnSubmitAddAi, 'Saving...', async () => {
            const completionVal = parseInt(byId('new_model_completion_tokens')?.value, 10) || 4096;
            const outputVal = parseInt(byId('new_model_output_tokens')?.value, 10) || 2048;
            const maxVal = parseInt(byId('new_model_max_tokens')?.value, 10) || 8192;
            try {
                const { ok, data } = await postJson(aiModelsAddUrl, 'POST', { engine, model: modelName, completion_tokens: completionVal, output_tokens: outputVal, max_tokens: maxVal });
                if (!ok || !data.success) { setModalAlert(data?.message || 'Failed to add model.'); return; }
                const targetList = engineList(engine);
                if (targetList) {
                    const li = document.createElement('li');
                    li.className = 'd-flex align-items-center justify-content-between px-2 py-1 model-item';
                    li.dataset.engine = engine;
                    li.dataset.model = modelName;
                    const esc = escapeHtml(modelName);
                    const eng = escapeHtml(engine);
                    li.innerHTML = `<a class="dropdown-item py-1 px-2 text-truncate rounded flex-grow-1 me-1" style="min-width:0;" href="#" data-action="select-model" data-engine="${eng}" data-model="${esc}" data-completion="${completionVal}" data-output="${outputVal}" data-max="${maxVal}">${esc}</a><button type="button" class="btn btn-sm btn-link text-danger text-decoration-none p-1 ms-1 btn-delete-ai-model" data-action="delete-model" data-engine="${eng}" data-model="${esc}" title="Remove model ${esc}" aria-label="Remove model ${esc}"><i class="fas fa-trash-alt" aria-hidden="true"></i></button>`;
                    targetList.appendChild(li);
                    selectAiModel(engine, modelName, completionVal, outputVal, maxVal);
                }
                syncExternalAiSelects(engine, modelName, true);
                window.bootstrap?.Modal?.getOrCreateInstance(modalAddAiEl)?.hide();
            } catch (err) {
                setModalAlert(err.message || 'System error occurred.');
            }
        });
    });

    async function deleteAiModel(engine, modelName) {
        const targetList = engine && modelName ? engineList(engine) : null;
        if (!targetList) return;
        if (targetList.querySelectorAll('.model-item').length <= 1) { alert('Cannot delete the last remaining model for this engine.'); return; }
        if (!confirm(`Remove model "${modelName}" from registry?`)) return;

        const deleteBtns = targetList.querySelectorAll('button[data-action="delete-model"]');
        deleteBtns.forEach((b) => { b.disabled = true; });
        try {
            const { ok, data } = await postJson(aiModelsDeleteUrl, 'DELETE', { engine, model: modelName });
            if (!ok || !data.success) { alert(data?.message || 'Failed to remove model.'); return; }
            const removedActive = byId(engine === 'google_gemini_api' ? 'gemini_model' : 'custom_ai_model')?.value === modelName;
            targetList.querySelectorAll('.model-item').forEach((item) => { if (item.dataset.model === modelName) item.remove(); });
            if (removedActive) {
                const first = targetList.querySelector('.model-item');
                const link = first?.querySelector('[data-action="select-model"]');
                if (first) selectAiModel(engine, first.dataset.model, link?.dataset.completion || 4096, link?.dataset.output || 2048, link?.dataset.max || 8192);
            }
            syncExternalAiSelects(engine, modelName, false);
        } catch (err) {
            alert(err.message || 'Server communication error.');
        } finally {
            deleteBtns.forEach((b) => { b.disabled = false; });
        }
    }

    ['dropdownGeminiModelList', 'dropdownCustomModelList'].forEach((listId) => {
        bindOnce(byId(listId), 'click', (e) => {
            const deleteBtn = e.target.closest('[data-action="delete-model"]');
            if (deleteBtn) { e.preventDefault(); e.stopPropagation(); deleteAiModel(deleteBtn.dataset.engine, deleteBtn.dataset.model); return; }
            const selectLink = e.target.closest('[data-action="select-model"]');
            if (!selectLink) return;
            e.preventDefault();
            selectAiModel(selectLink.dataset.engine, selectLink.dataset.model, selectLink.dataset.completion, selectLink.dataset.output, selectLink.dataset.max);
            const toggleBtn = byId(selectLink.dataset.engine === 'google_gemini_api' ? 'dropdownGeminiModelBtn' : 'dropdownCustomModelBtn');
            if (toggleBtn) window.bootstrap?.Dropdown?.getInstance(toggleBtn)?.hide();
        });
    });

    [['btnDeleteGeminiModel', 'google_gemini_api', 'gemini_model'], ['btnDeleteCustomModel', 'openai_compatible', 'custom_ai_model']].forEach(([btnId, eng, inputId]) => {
        bindOnce(byId(btnId), 'click', () => { const v = byId(inputId)?.value; if (v) deleteAiModel(eng, v); });
    });
}
