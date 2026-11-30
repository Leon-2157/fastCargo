<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="utf-8">
  <title>{{ __('FastCargo Executive Summary') }}</title>
  <style>
    body { color: #12243c; font: 11px DejaVu Sans, sans-serif; }
    h1 { border-bottom: 2px solid #137082; padding-bottom: 10px; }
    h2 { color: #175769; margin-top: 24px; }
    table { border-collapse: collapse; width: 100%; }
    td, th { border-bottom: 1px solid #cddae3; padding: 6px; text-align: left; }
    th { background: #e9f2f6; }
    tr { page-break-inside: avoid; }
  </style>
</head>
<body>
  <h1>{{ __('FastCargo Executive Summary') }}</h1>
  <p>{{ $range['start']?->format('d M Y') ?? __('Earliest record') }} {{ __('to') }} {{ $range['end']?->format('d M Y') ?? __('Latest record') }}</p>

  <h2>{{ __('Escrow') }}</h2>
  <table>
    <thead><tr><th>{{ __('Status') }}</th><th>{{ __('Ledgers') }}</th><th>{{ __('Paid (IDR)') }}</th></tr></thead>
    @forelse ($escrow as $row)
      <tr><td>{{ __(str_replace('_', ' ', $row->escrow_status)) }}</td><td>{{ $row->total }}</td><td>{{ number_format((float) $row->paid, 2) }}</td></tr>
    @empty
      <tr><td colspan="3">{{ __('No escrow records in this period.') }}</td></tr>
    @endforelse
  </table>

  <h2>{{ __('World Corridor Volume') }}</h2>
  <table>
    <thead><tr><th>{{ __('Origin') }}</th><th>{{ __('Destination') }}</th><th>{{ __('Bookings') }}</th></tr></thead>
    @forelse ($corridors as $row)
      <tr><td>{{ $row->origin_country }}</td><td>{{ $row->destination_country }}</td><td>{{ $row->bookings }}</td></tr>
    @empty
      <tr><td colspan="3">{{ __('No corridor bookings in this period.') }}</td></tr>
    @endforelse
  </table>

  <h2>{{ __('Hub SLA Performance') }}</h2>
  <table>
    <thead><tr><th>{{ __('Hub') }}</th><th>{{ __('Monitored Legs') }}</th><th>{{ __('Breaches') }}</th></tr></thead>
    @forelse ($sla as $row)
      <tr><td>{{ $row->hub }}</td><td>{{ $row->tracked }}</td><td>{{ $row->breached }}</td></tr>
    @empty
      <tr><td colspan="3">{{ __('No monitored legs in this period.') }}</td></tr>
    @endforelse
  </table>

  <h2>{{ __('Incidents & Refunds') }}</h2>
  <p>{{ __('Total refunded in this period:') }} IDR {{ number_format((float) $refunds, 2) }}</p>
  <table>
    <thead><tr><th>{{ __('Status') }}</th><th>{{ __('Incidents') }}</th></tr></thead>
    @forelse ($incidents as $row)
      <tr><td>{{ __(str_replace('_', ' ', $row->approval_status)) }}</td><td>{{ $row->total }}</td></tr>
    @empty
      <tr><td colspan="2">{{ __('No incidents in this period.') }}</td></tr>
    @endforelse
  </table>
</body>
</html>
