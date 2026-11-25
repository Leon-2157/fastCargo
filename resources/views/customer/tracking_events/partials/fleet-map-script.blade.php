<script>
  (function () {
    const trackingConfig = {
      shipments: @json($shipmentsMapData),
      pollUrl: @json(route('customer.dashboard.map', [], false)),
      socket: {
        pusherKey: @json((string) config('broadcasting.connections.pusher.key', '')),
        pusherHost: @json((string) config('broadcasting.connections.pusher.options.host', '')),
        pusherPort: @json((string) config('broadcasting.connections.pusher.options.port', '6001')),
      },
      labels: {
        activeVehicles: @json(__('tracking.active_vehicles')),
        focusedPrefix: @json(__('tracking.focused_prefix')),
        etaPrefix: @json(__('tracking.eta_prefix')),
        noLegs: @json(__('tracking.no_legs_planned')),
      },
    };

    function boot() {
      if (window.FastCargoCustomerTrackingMap) {
        window.FastCargoCustomerTrackingMap.init(trackingConfig);
      } else if (window.FastCargo && typeof window.FastCargo.onMapsReady === 'function') {
        window.FastCargo.onMapsReady(() => window.FastCargoCustomerTrackingMap?.init(trackingConfig));
      } else {
        document.addEventListener('fastcargo:maps-ready', () => window.FastCargoCustomerTrackingMap?.init(trackingConfig), { once: true });
      }
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
    else boot();
  })();
</script>
