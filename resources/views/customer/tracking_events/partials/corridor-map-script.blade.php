@include('components.maps.corridor-map-init', ['pollUrl' => route('customer.tracking.live', $booking->id, false)])

@php
  $weatherHub = $booking->originHub ?? $booking->route?->originPort;
  $weatherEvent = $booking->trackingEvents->first();
  $weatherLive = $liveSnapshot['live'] ?? [];
  $weatherPoint = [
      (float) ($weatherLive['latitude'] ?? $weatherEvent?->latitude ?? $weatherHub?->latitude),
      (float) ($weatherLive['longitude'] ?? $weatherEvent?->longitude ?? $weatherHub?->longitude),
  ];
@endphp
<script>
  (() => {
    const station = document.getElementById('weatherStation');
    const temperature = document.getElementById('weatherTemp');
    if (!station || !temperature) return;

    const [lat, lng] = @js($weatherPoint);
    const fields = 'temperature_2m,relative_humidity_2m,surface_pressure,wind_speed_10m,visibility';
    const params = new URLSearchParams({ latitude: lat, longitude: lng, current: fields });
    const number = (v) => typeof v === 'number' && Number.isFinite(v);
    const set = (id, value) => { const node = document.getElementById(id); if (node) node.textContent = value; };

    fetch('https://api.open-meteo.com/v1/forecast?' + params)
      .then((response) => {
        if (!response.ok) throw new Error('Weather unavailable');
        return response.json();
      })
      .then(({ current }) => {
        if (!number(current?.temperature_2m)) throw new Error('Weather unavailable');
        station.textContent = lat.toFixed(2) + '°, ' + lng.toFixed(2) + '°';
        temperature.textContent = Math.round(current.temperature_2m) + ' °C';
        const humidity = number(current.relative_humidity_2m) ? current.relative_humidity_2m + '%' : '—';
        const pressure = number(current.surface_pressure) ? Math.round(current.surface_pressure) + ' hPa' : '—';
        set('weatherDesc', 'Humidity ' + humidity + ' · Pressure ' + pressure);
        set('weatherWind', number(current.wind_speed_10m) ? current.wind_speed_10m.toFixed(1) + ' km/h' : '—');
        set('weatherVis', number(current.visibility) ? (current.visibility / 1000).toFixed(1) + ' km' : '—');
      })
      .catch(() => {
        station.textContent = '—';
        temperature.textContent = @js(__('tracking.weather_unavailable'));
        ['weatherDesc', 'weatherWind', 'weatherVis'].forEach((id) => set(id, '—'));
      });
  })();
</script>
