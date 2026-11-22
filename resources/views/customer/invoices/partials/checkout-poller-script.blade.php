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

    @if(in_array($invoice->payment_status, ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE'], true))
      const statusBanner = document.getElementById('qris-polling-status');
      const statusEndpoint = @json(route('customer.invoices.status', $invoice->id, false));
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
          if (data && (data.is_paid || ['REFUNDED', 'PARTIALLY_REFUNDED', 'CANCELLED'].includes(String(data.payment_status || '')))) {
            clearInterval(pollInterval);
            if (statusBanner) {
              statusBanner.className = 'rounded-xl border border-emerald-glow/40 bg-emerald-glow/15 px-3.5 py-2.5 text-xs font-semibold text-[#6EE7B7]';
              statusBanner.textContent = data.is_paid
                ? 'Payment received! Reloading page...'
                : 'Invoice status updated. Reloading page...';
            }
            setTimeout(function () { window.location.reload(); }, 600);
          }
        } catch (e) {}
      }, 4000);

      window.addEventListener('beforeunload', function () {
        clearInterval(pollInterval);
      });
    @endif
  })();
</script>
