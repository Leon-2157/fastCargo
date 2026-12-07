@if(in_array($invoice->payment_status, ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE'], true))
<template id="qris-settled-template">
  <div class="space-y-4 text-center py-2" role="status">
    <div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700">
      <i class="fas fa-check text-2xl" aria-hidden="true"></i>
    </div>
    <div>
      <h3 class="font-display text-lg font-semibold text-emerald-700">{{ __('PAYMENT SETTLED') }}</h3>
      <p class="mt-1 text-xs text-ink-muted">{{ __('Escrow funded and shipment dispatched to operations.') }}</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2">
      <a data-settled-tracking class="fc-btn fc-btn-primary min-h-[44px] inline-flex items-center justify-center">{{ __('Live Tracking') }} &rarr;</a>
      <a data-settled-pdf class="fc-btn fc-btn-ghost min-h-[44px] inline-flex items-center justify-center">{{ __('Download PDF') }}</a>
    </div>
  </div>
</template>
@endif
<script>
  (function () {
    @if(in_array($invoice->payment_status, ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE'], true))
      const livePanel = document.getElementById('qrisLiveCheckoutPanel');
      const countdownEl = document.getElementById('qrisCountdown');
      const qrBox = document.getElementById('qrisQrContainer');
      const expiredNotice = document.getElementById('qrisExpiredNotice');
      const amountEl = document.getElementById('qrisPayableAmount');
      const paymentCodeEl = document.getElementById('qrisPaymentCode');
      const copyAmountBtn = document.getElementById('btn-copy-exact-amount');
      const copyRefBtn = document.getElementById('btn-copy-payment-code');
      const copyQrBtn = document.getElementById('btn-copy-qris-payload');
      const pollingStatusBox = document.getElementById('qris-polling-status');
      const pollingDot = document.getElementById('qris-polling-dot');
      const pollingText = document.getElementById('qris-polling-text');
      const statusEndpoint = @json(route('customer.invoices.status', $invoice->id, false));

      const expiredLabel = @json(__('EXPIRED'));
      const expiredBannerLabel = @json(__('QRIS code expired. Regenerate a fresh QR code to continue payment.'));
      const awaitingPaymentLabel = @js(__('Awaiting payment confirmation'));
      const checkEveryTwoSecondsLabel = @js(__('(auto-checking every 2s)'));
      const settledBadgeLabel = @json(__('Settled'));
      const paidBadgeLabel = @json(__('PAID SETTLED'));

      let currentHash = livePanel ? (livePanel.getAttribute('data-qris-hash') || '') : '';
      let expiresTs = Number(livePanel?.getAttribute('data-expires-ts') || {{ isset($qrisData['expires_at']) ? (int) $qrisData['expires_at']->timestamp : (now()->timestamp + 900) }});
      let cdTimer = null;
      let pollInterval = null;
      let activeRequest = null;
      let pollingStopped = false;
      let isLockedExpired = false;

      function formatIdr(val) {
        return 'IDR ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
      }

      function setCopyButtonsDisabled(disabled) {
        [copyAmountBtn, copyRefBtn, copyQrBtn].forEach(function (btn) {
          if (!btn) return;
          btn.disabled = disabled;
          if (disabled) {
            btn.setAttribute('aria-disabled', 'true');
            btn.classList.add('opacity-50', 'pointer-events-none', 'cursor-not-allowed');
          } else {
            btn.removeAttribute('aria-disabled');
            btn.classList.remove('opacity-50', 'pointer-events-none', 'cursor-not-allowed');
          }
        });
      }

      function stopAllTimers() {
        pollingStopped = true;
        activeRequest?.abort();
        document.removeEventListener('visibilitychange', syncPolling);
        if (cdTimer) { clearInterval(cdTimer); cdTimer = null; }
        if (pollInterval) { clearInterval(pollInterval); pollInterval = null; }
      }

      function lockExpiredQris() {
        isLockedExpired = true;
        stopAllTimers();
        if (countdownEl) {
          countdownEl.textContent = expiredLabel;
          countdownEl.classList.remove('text-amber-800');
          countdownEl.classList.add('text-rose-700');
        }
        if (qrBox) {
          qrBox.classList.add('hidden', 'blur-sm', 'opacity-25', 'pointer-events-none', 'select-none');
          qrBox.setAttribute('aria-hidden', 'true');
        }
        if (expiredNotice) {
          expiredNotice.classList.remove('hidden');
        }
        setCopyButtonsDisabled(true);
        if (pollingStatusBox) {
          pollingStatusBox.className = 'rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 flex items-center gap-2';
        }
        if (pollingDot) {
          pollingDot.className = 'h-2.5 w-2.5 rounded-full bg-rose-600 shrink-0';
        }
        if (pollingText) {
          pollingText.textContent = expiredBannerLabel;
        }
        const hdrBadge = document.querySelector('[data-qris-status-badge]');
        if (hdrBadge) {
          hdrBadge.className = 'fc-badge fc-badge-crimson inline-flex items-center gap-1.5 font-mono uppercase tracking-[0.12em] font-semibold whitespace-nowrap px-2 py-0.5 text-[10px]';
          hdrBadge.textContent = expiredLabel;
        }
      }

      function unlockActiveQris() {
        isLockedExpired = false;
        if (qrBox) {
          qrBox.classList.remove('hidden', 'blur-sm', 'opacity-25', 'pointer-events-none', 'select-none');
          qrBox.removeAttribute('aria-hidden');
        }
        if (expiredNotice) {
          expiredNotice.classList.add('hidden');
        }
        setCopyButtonsDisabled(false);
        if (countdownEl) {
          countdownEl.classList.remove('text-rose-700');
          countdownEl.classList.add('text-amber-800');
        }
        if (pollingStatusBox) {
          pollingStatusBox.className = 'rounded-xl border border-blue-200 bg-blue-50 px-3 py-2 text-xs text-slate-800 flex items-center gap-2';
        }
        if (pollingDot) {
          pollingDot.className = 'h-2.5 w-2.5 rounded-full bg-blue-600 animate-pulse shrink-0';
        }
        if (pollingText) {
          const hint = document.createElement('span');
          hint.className = 'text-slate-600';
          hint.textContent = checkEveryTwoSecondsLabel;
          pollingText.replaceChildren(awaitingPaymentLabel + ' … ', hint);
        }
      }

      function renderCountdown() {
        if (!countdownEl) return false;
        const remaining = Math.max(0, expiresTs - Math.floor(Date.now() / 1000));
        if (remaining <= 0) {
          lockExpiredQris();
          return false;
        }
        const m = Math.floor(remaining / 60);
        const s = remaining % 60;
        countdownEl.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        return true;
      }

      function startCountdown() {
        if (cdTimer) { clearInterval(cdTimer); cdTimer = null; }
        if (renderCountdown()) {
          cdTimer = setInterval(function () {
            if (!renderCountdown()) clearInterval(cdTimer);
          }, 1000);
        }
      }

      function renderSettledPanel(data) {
        if (!livePanel) return;
        const template = document.getElementById('qris-settled-template');
        if (!template) return;
        const content = template.content.cloneNode(true);
        const setLink = (selector, path) => {
          const link = content.querySelector(selector);
          if (!link) return;
          try {
            if (typeof path === 'string' && path.trim() !== '') {
              const url = new URL(path, location.href);
              if (url.origin === location.origin && ['http:', 'https:'].includes(url.protocol)) {
                link.href = url.href;
                return;
              }
            }
          } catch {}
          link.remove();
        };
        setLink('[data-settled-tracking]', data.tracking_url || '/tracking');
        setLink('[data-settled-pdf]', data.pdf_url);
        livePanel.replaceChildren(content);
      }

      async function pollStatus() {
        if (pollingStopped || document.hidden || activeRequest) return;
        const request = new AbortController();
        activeRequest = request;
        try {
          const resp = await fetch(statusEndpoint, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            signal: request.signal,
            priority: 'low'
          });
          if (resp.status === 401 || resp.status === 403 || resp.status === 404 || resp.status === 419) {
            stopAllTimers();
            return;
          }
          if (!resp.ok) return;
          const data = await resp.json();
          if (!data || request.signal.aborted) return;

          if (data.is_paid || data.payment_status === 'PAID_SETTLED') {
            stopAllTimers();
            const hdrBadge = document.querySelector('[data-qris-status-badge]');
            if (hdrBadge) {
              hdrBadge.className = 'fc-badge fc-badge-emerald inline-flex items-center gap-1.5 font-mono uppercase tracking-[0.12em] font-semibold whitespace-nowrap px-2 py-0.5 text-[10px]';
              hdrBadge.textContent = settledBadgeLabel;
            }
            const docBadge = document.querySelector('[data-invoice-status-badge]');
            if (docBadge) {
              docBadge.className = 'fc-badge fc-badge-emerald inline-flex items-center gap-1.5 font-mono uppercase tracking-[0.12em] font-semibold whitespace-nowrap px-3 py-1 text-xs';
              docBadge.textContent = paidBadgeLabel;
            }
            renderSettledPanel(data);
            return;
          }

          if (['REFUNDED', 'PARTIALLY_REFUNDED', 'CANCELLED'].includes(String(data.payment_status || ''))) {
            stopAllTimers();
            window.location.reload();
            return;
          }

          if (livePanel && data.qris_available === false) {
            stopAllTimers();
            window.location.reload();
            return;
          }

          if (data.qris_hash && data.qris_hash !== currentHash && !data.is_qris_expired) {
            currentHash = data.qris_hash;
            if (livePanel) livePanel.setAttribute('data-qris-hash', currentHash);
            if (qrBox && typeof data.qr_svg === 'string' && data.qr_svg) {
              const image = document.createElement('img');
              image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(data.qr_svg);
              image.alt = @js(__('QRIS Payment'));
              image.width = 280;
              image.height = 280;
              image.className = 'block h-auto w-full';
              qrBox.replaceChildren(image);
            }
            if (amountEl && data.payable_amount !== undefined) amountEl.textContent = formatIdr(data.payable_amount);
            if (copyAmountBtn && data.payable_amount !== undefined) copyAmountBtn.setAttribute('data-copy-value', String(Math.round(Number(data.payable_amount))));
            const nextRef = data.transaction_ref || data.latest_transaction_ref || '';
            if (paymentCodeEl && nextRef) paymentCodeEl.textContent = nextRef;
            if (copyRefBtn && nextRef) copyRefBtn.setAttribute('data-copy-value', String(nextRef));
            if (copyQrBtn && data.qris_payload) copyQrBtn.setAttribute('data-copy-value', String(data.qris_payload));
            const uniqueRow = document.getElementById('qrisUniqueCodeRow');
            const uniqueVal = document.getElementById('qrisUniqueCodeValue');
            const uniqueNum = Number(data.unique_code || 0);
            if (uniqueRow) {
              if (uniqueNum > 0) {
                uniqueRow.classList.remove('hidden', 'd-none');
                if (uniqueVal) uniqueVal.textContent = '+ ' + Math.round(uniqueNum).toLocaleString('id-ID');
              } else {
                uniqueRow.classList.add('hidden');
              }
            }
            if (data.expires_ts) {
              expiresTs = Number(data.expires_ts);
              if (livePanel) livePanel.setAttribute('data-expires-ts', String(expiresTs));
              unlockActiveQris();
              startCountdown();
            }
          }

          if (data.is_qris_expired || (data.expires_ts && Number(data.expires_ts) <= Math.floor(Date.now() / 1000))) {
            lockExpiredQris();
          }
        } catch {
          // A transient failure is retried on the next visible poll.
        } finally {
          if (activeRequest === request) activeRequest = null;
        }
      }

      function syncPolling() {
        if (pollingStopped) return;
        if (document.hidden) {
          activeRequest?.abort();
          activeRequest = null;
          clearInterval(pollInterval);
          clearInterval(cdTimer);
          pollInterval = cdTimer = null;
          return;
        }
        startCountdown();
        if (pollingStopped) return;
        if (pollInterval === null) pollInterval = setInterval(pollStatus, 2000);
        pollStatus();
      }

      document.addEventListener('visibilitychange', syncPolling);
      syncPolling();
    @endif
  })();
</script>
