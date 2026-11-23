<script>
  (function () {
    const countdownEl = document.getElementById('qrisCountdown');
    if (countdownEl) {
      const expiresTs = {{ isset($qrisData['expires_at']) ? (int) $qrisData['expires_at']->timestamp : (now()->timestamp + 900) }};
      function renderCountdown() {
        const remaining = Math.max(0, expiresTs - Math.floor(Date.now() / 1000));
        if (remaining <= 0) {
          countdownEl.textContent = 'EXPIRED';
          countdownEl.classList.add('text-[#FDA4AF]');
          return false;
        }
        const m = Math.floor(remaining / 60);
        const s = remaining % 60;
        countdownEl.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
        return true;
      }
      if (renderCountdown()) {
        const cdTimer = setInterval(function () {
          if (!renderCountdown()) clearInterval(cdTimer);
        }, 1000);
        window.addEventListener('beforeunload', function () { clearInterval(cdTimer); });
      }
    }

    const copyBtn = document.getElementById('btn-copy-payment-code');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        const val = copyBtn.getAttribute('data-copy-value') || '';
        if (!val || !navigator.clipboard) return;
        navigator.clipboard.writeText(val).then(function () {
          const span = copyBtn.querySelector('span');
          if (!span) return;
          const prev = span.textContent;
          span.textContent = 'Copied';
          setTimeout(function () { span.textContent = prev; }, 1600);
        }).catch(function () {});
      });
    }

    @if(in_array($invoice->payment_status, ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE'], true))
      const livePanel = document.getElementById('qrisLiveCheckoutPanel');
      const qrBox = document.getElementById('qrisQrContainer');
      const amountEl = document.getElementById('qrisPayableAmount');
      const copyAmountBtn = document.getElementById('btn-copy-exact-amount');
      const copyQrBtn = document.getElementById('btn-copy-qris-payload');
      const statusEndpoint = @json(route('customer.invoices.status', $invoice->id, false));

      let currentHash = livePanel ? (livePanel.getAttribute('data-qris-hash') || '') : '';

      function formatIdr(val) {
        return 'IDR ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
      }

      function renderSettledPanel(data) {
        if (!livePanel) return;
        const trackingUrl = data.tracking_url || '/tracking';
        const pdfUrl = data.pdf_url || '#';
        livePanel.innerHTML =
          '<div class="space-y-4 text-center py-2">' +
            '<div class="mx-auto inline-flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-glow/40 bg-emerald-glow/15 text-[#6EE7B7]">' +
              '<i class="fas fa-check text-2xl" aria-hidden="true"></i>' +
            '</div>' +
            '<div>' +
              '<h3 class="font-display text-lg font-semibold text-[#6EE7B7]">PAYMENT SETTLED</h3>' +
              '<p class="mt-1 text-xs text-ink-muted">Escrow funded and shipment dispatched to operations.</p>' +
            '</div>' +
            '<div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-2">' +
              '<a href="' + trackingUrl + '" class="fc-btn fc-btn-primary min-h-[44px] inline-flex items-center justify-center">Live Tracking &rarr;</a>' +
              '<a href="' + pdfUrl + '" class="fc-btn fc-btn-ghost min-h-[44px] inline-flex items-center justify-center">Download PDF</a>' +
            '</div>' +
          '</div>';
      }

      const pollInterval = setInterval(async function () {
        try {
          const resp = await fetch(statusEndpoint, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
          });
          if (resp.status === 401 || resp.status === 403 || resp.status === 404 || resp.status === 419) {
            clearInterval(pollInterval);
            return;
          }
          if (!resp.ok) return;
          const data = await resp.json();
          if (!data) return;

          if (data.qris_hash && data.qris_hash !== currentHash && !data.is_paid) {
            currentHash = data.qris_hash;
            if (livePanel) livePanel.setAttribute('data-qris-hash', currentHash);
            if (qrBox && data.qr_svg) qrBox.innerHTML = data.qr_svg;
            if (amountEl && data.payable_amount !== undefined) amountEl.textContent = formatIdr(data.payable_amount);
            if (copyAmountBtn && data.payable_amount !== undefined) copyAmountBtn.setAttribute('data-copy-value', String(Math.round(Number(data.payable_amount))));
            if (copyQrBtn && data.qris_payload) copyQrBtn.setAttribute('data-copy-value', String(data.qris_payload));
          }

          if (data.is_paid || data.payment_status === 'PAID_SETTLED') {
            clearInterval(pollInterval);
            renderSettledPanel(data);
          } else if (['REFUNDED', 'PARTIALLY_REFUNDED', 'CANCELLED'].includes(String(data.payment_status || ''))) {
            clearInterval(pollInterval);
            window.location.reload();
          }
        } catch (e) {}
      }, 2000);

      window.addEventListener('beforeunload', function () {
        clearInterval(pollInterval);
      });
    @endif
  })();
</script>
