<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>A6 Cargo Label - {{ $booking->tracking_number }}</title>
  <style>
    @page { margin: 8px; }
    body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; margin: 0; padding: 6px; color: #0f172a; font-size: 9px; }
    .frame { border: 2px solid #0f172a; padding: 8px; }
    .top { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 6px; margin-bottom: 6px; border-collapse: collapse; }
    .brand { font-size: 13px; font-weight: bold; letter-spacing: 0.5px; }
    .tier { display: inline-block; background: #0f172a; color: #ffffff; padding: 3px 7px; font-size: 9px; font-weight: bold; text-transform: uppercase; }
    .waybill { font-family: 'Courier New', monospace; font-size: 15px; font-weight: bold; letter-spacing: 0.8px; text-align: center; padding: 6px 4px; border: 1px dashed #334155; background: #f8fafc; margin-bottom: 6px; }
    .route-box { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    .route-box td { border: 1px solid #94a3b8; padding: 5px; text-align: center; }
    .hub-code { font-family: 'Courier New', monospace; font-size: 16px; font-weight: bold; }
    .hub-city { font-size: 8px; color: #475569; }
    .qr-grid { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    .qr-cell { width: 120px; text-align: center; vertical-align: middle; border: 1px solid #cbd5e1; padding: 4px; }
    .meta-cell { vertical-align: top; padding-left: 8px; font-size: 8.5px; }
    .seg-tag { display: inline-block; padding: 3px 6px; font-weight: bold; font-size: 8.5px; border: 1.5px solid #0f172a; text-transform: uppercase; margin-top: 4px; }
    .barcode-bar { border-top: 2px solid #0f172a; padding-top: 4px; text-align: center; font-family: 'Courier New', monospace; font-size: 8px; color: #334155; }
  </style>
</head>
<body>
  @php
    $originHub = $booking->originHub ?? $booking->route?->originPort;
    $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
    $segTag = match ($booking->cargo_type) {
        'DANGEROUS_GOODS' => 'HAZMAT / DG CLASS',
        'REEFER_PERISHABLE' => 'REEFER COLD CHAIN',
        default => 'GENERAL DRY CARGO',
    };
  @endphp

  <div class="frame">
    <table class="top">
      <tr>
        <td>
          <div class="brand">FASTCARGO</div>
          <div style="font-size: 7.5px; color: #475569;">ASEAN MULTI-MODAL AIR/SEA/ROAD</div>
        </td>
        <td style="text-align: right;">
          <span class="tier">{{ $booking->service_tier ?: 'REGULAR' }}</span>
        </td>
      </tr>
    </table>

    <div class="waybill">{{ $booking->tracking_number }}</div>

    <table class="route-box">
      <tr>
        <td style="width: 44%;">
          <div style="font-size: 7px; color: #64748b; text-transform: uppercase;">Origin Hub</div>
          <div class="hub-code">{{ $booking->origin_hub_id ?? $originHub?->id ?? 'ORI' }}</div>
          <div class="hub-city">{{ $originHub?->city ?? 'Origin' }} ({{ $originHub?->country_code ?? '-' }})</div>
        </td>
        <td style="width: 12%; font-size: 14px; font-weight: bold;">&rarr;</td>
        <td style="width: 44%;">
          <div style="font-size: 7px; color: #64748b; text-transform: uppercase;">Dest Hub</div>
          <div class="hub-code">{{ $booking->destination_hub_id ?? $destHub?->id ?? 'DST' }}</div>
          <div class="hub-city">{{ $destHub?->city ?? 'Destination' }} ({{ $destHub?->country_code ?? '-' }})</div>
        </td>
      </tr>
    </table>

    <table class="qr-grid">
      <tr>
        <td class="qr-cell">
          <img src="{{ $qrDataUri }}" width="108" height="108" alt="Tracking QR">
        </td>
        <td class="meta-cell">
          <div><strong>Shipper:</strong> {{ $booking->shipper?->name ?? 'Shipper' }}</div>
          <div><strong>Weight:</strong> {{ number_format((float) $booking->total_weight_kg, 2) }} kg</div>
          <div><strong>Volume:</strong> {{ number_format((float) $booking->total_volume_cbm, 3) }} cbm</div>
          <div><strong>HS Code:</strong> {{ $booking->hs_code ?? '8471.30' }}</div>
          <div><strong>Customs:</strong> {{ str_replace('_', ' ', $booking->customs_channel ?? 'GREEN') }}</div>
          <div><strong>Legs:</strong> {{ $booking->shipmentLegs->count() }} Planned</div>
          <div class="seg-tag">{{ $segTag }}</div>
        </td>
      </tr>
    </table>

    <div class="barcode-bar">
      SCAN QR FOR LIVE TELEMETRY &bull; {{ $booking->tracking_number }}
    </div>
  </div>
</body>
</html>

