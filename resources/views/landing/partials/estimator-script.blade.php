<script>
  (function () {
    const tabs = document.querySelectorAll('[data-landing-tab]');
    const panelTrack = document.getElementById('panelTrackShipment');
    const panelEst = document.getElementById('panelEstimateRate');
    const estForm = document.getElementById('estimateRateForm');
    const resultCard = document.getElementById('estimateResultCard');
    const errorMsg = document.getElementById('estimateErrorMsg');

    tabs.forEach((btn) => {
      btn.addEventListener('click', () => {
        const target = btn.getAttribute('data-landing-tab');
        tabs.forEach((t) => {
          const active = t.getAttribute('data-landing-tab') === target;
          t.setAttribute('aria-selected', active ? 'true' : 'false');
          t.className = 'fc-btn min-h-[44px] sm:min-h-[38px] px-3.5 py-1.5 text-xs font-semibold transition cursor-pointer ' +
            (active ? 'bg-cyan-glow/20 text-cyan-glow border border-cyan-glow/50 shadow-glow-cyan' : 'text-ink-secondary hover:text-ink-primary');
        });
        panelTrack?.classList.toggle('hidden', target !== 'track');
        panelEst?.classList.toggle('hidden', target !== 'estimate');
      });
    });

    if (estForm) {
      estForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (errorMsg) {
          errorMsg.textContent = '';
          errorMsg.classList.add('hidden');
        }
        const submitBtn = document.getElementById('estimateSubmitBtn');
        if (submitBtn) submitBtn.disabled = true;

        try {
          const resp = await fetch(estForm.action, {
            method: 'POST',
            headers: {
              'Accept': 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
            },
            body: new FormData(estForm),
          });
          const data = await resp.json();
          if (!resp.ok || !data.success) {
            if (errorMsg) {
              errorMsg.textContent = data.message || @js(__('Unable to estimate route tariff.'));
              errorMsg.classList.remove('hidden');
            }
            resultCard?.classList.add('hidden');
            return;
          }

          document.getElementById('estFormattedAmount').textContent = data.formatted_amount;
          document.getElementById('estIdrReference').textContent = data.display_currency !== 'IDR' ? @js(__('Base IDR:')) + ' ' + data.idr_formatted : '';
          document.getElementById('estDistance').textContent = @js(__('booking.distance_label')) + ' · ' + new Intl.NumberFormat(document.documentElement.lang).format(data.total_distance_km) + ' km';
          const estEtaTemplate = data.eta_days === 1 ? @js(__('ETA ~{days} Day ({hours}h)')) : @js(__('ETA ~{days} Days ({hours}h)'));
          document.getElementById('estEtaLabel').textContent = estEtaTemplate.replace('{days}', data.eta_days).replace('{hours}', data.eta_hours);
          document.getElementById('estModeMeta').textContent = data.service_tier + ' · ' + data.linehaul_mode + ' · ' + @js(__('{count} Legs')).replace('{count}', data.legs_count);
          document.getElementById('estBookRouteLink').href = data.book_url;
          resultCard?.classList.remove('hidden');
        } catch (err) {
          if (errorMsg) {
            errorMsg.textContent = @js(__('Network error while estimating rate.'));
            errorMsg.classList.remove('hidden');
          }
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }
  })();
</script>

