@props([
    'tone' => 'cyan',
    'status' => null,
    'dot' => false,
    'pulse' => false,
    'size' => 'sm',
])

@php
    $statusMap = [
        'delivered' => 'emerald',
        'verified' => 'emerald',
        'paid' => 'emerald',
        'paid_settled' => 'emerald',
        'fully_settled' => 'emerald',
        'released' => 'emerald',
        'cleared' => 'emerald',
        'customs_cleared' => 'emerald',
        'green_cleared' => 'emerald',
        'green_channel' => 'emerald',
        'green' => 'emerald',
        'active' => 'emerald',
        'online' => 'emerald',
        'approved' => 'emerald',
        'approved_by_admin' => 'emerald',
        'completed' => 'emerald',
        'confirmed' => 'emerald',
        'ready' => 'emerald',
        'disbursed' => 'emerald',
        'arrived' => 'emerald',
        'on_track' => 'emerald',
        'seal_matched' => 'emerald',
        'hub_operator' => 'emerald',

        'in_transit' => 'cyan',
        'dispatched' => 'cyan',
        'live' => 'cyan',
        'processing' => 'cyan',
        'assigned' => 'cyan',
        'booked' => 'cyan',
        'gate_in' => 'cyan',
        'sailing' => 'cyan',
        'arrived_hub' => 'cyan',
        'out_for_delivery' => 'cyan',
        'handed_over' => 'cyan',
        'partially_released' => 'cyan',
        'country_operator' => 'cyan',
        'customer' => 'cyan',

        'customs' => 'indigo',
        'customs_inspection' => 'indigo',
        'inspecting' => 'indigo',
        'admin' => 'indigo',
        'operator' => 'indigo',
        'manifested' => 'indigo',
        'sealed' => 'indigo',
        'locked_sealed' => 'indigo',
        'preparing' => 'indigo',
        'unloaded' => 'indigo',
        'open' => 'indigo',
        'scheduled' => 'indigo',
        'approved_partial_demurrage' => 'indigo',

        'pending' => 'amber',
        'pending_review' => 'amber',
        'held' => 'amber',
        'held_in_escrow' => 'amber',
        'escrow' => 'amber',
        'awaiting' => 'amber',
        'fallback' => 'amber',
        'warning' => 'amber',
        'review' => 'amber',
        'at_risk' => 'amber',
        'draft' => 'amber',
        'unpaid' => 'amber',
        'partially_paid' => 'amber',
        'weather_hold' => 'amber',
        'customs_hold' => 'amber',
        'yellow_channel' => 'amber',
        'yellow' => 'amber',
        'suspended' => 'amber',
        'refunded' => 'amber',
        'partially_refunded' => 'amber',
        'partial_refunded' => 'amber',
        'approved_refund' => 'amber',

        'cancelled' => 'crimson',
        'failed' => 'crimson',
        'rejected' => 'crimson',
        'revision_required' => 'crimson',
        'hold' => 'crimson',
        'claim_hold' => 'crimson',
        'dispute_frozen' => 'crimson',
        'blacklisted' => 'crimson',
        'breached' => 'crimson',
        'red_channel' => 'crimson',
        'red' => 'crimson',
        'seal_tamper_alert' => 'crimson',
        'alert' => 'crimson',
        'overdue' => 'crimson',
        'incident' => 'crimson',
        'expired' => 'crimson',

        'inactive' => 'slate',
    ];

    $resolvedTone = $tone;
    if ($status !== null && $status !== '') {
        $normalized = strtolower(str_replace([' ', '-'], '_', trim((string) $status)));
        $resolvedTone = $statusMap[$normalized] ?? 'slate';
    }

    $toneClasses = [
        'cyan' => 'fc-badge fc-badge-cyan',
        'emerald' => 'fc-badge fc-badge-emerald',
        'indigo' => 'fc-badge fc-badge-indigo',
        'amber' => 'fc-badge fc-badge-amber',
        'crimson' => 'fc-badge fc-badge-crimson',
        'slate' => 'fc-badge fc-badge-slate',
    ];

    $dotClasses = [
        'cyan' => 'bg-cyan-glow',
        'emerald' => 'bg-emerald-glow',
        'indigo' => 'bg-indigo-glow',
        'amber' => 'bg-amber-glow',
        'crimson' => 'bg-crimson-glow',
        'slate' => 'bg-ink-muted',
    ];

    $sizeClasses = [
        'xs' => 'px-2 py-0.5 text-[10px]',
        'sm' => 'px-2.5 py-0.5 text-[11px]',
        'md' => 'px-3 py-1 text-xs',
    ];

    $badgeClass = $toneClasses[$resolvedTone] ?? $toneClasses['slate'];
    $dotColor = $dotClasses[$resolvedTone] ?? $dotClasses['slate'];
    $sizeClass = $sizeClasses[$size] ?? $sizeClasses['sm'];
    $pulseClass = $pulse ? 'ais-live-dot animate-pulse' : '';
    $rawLabel = $slot->isNotEmpty() ? $slot : ucwords(str_replace('_', ' ', (string) $status));
    $label = $rawLabel;
    if (app()->getLocale() === 'id') {
        $plain = trim((string) $rawLabel);
        if ($plain !== '' && $plain === strip_tags($plain)) {
            $upper = strtoupper(str_replace('_', ' ', $plain));
            if (\Illuminate\Support\Facades\Lang::hasForLocale($plain, 'id')) {
                $label = __($plain);
            } elseif (\Illuminate\Support\Facades\Lang::hasForLocale($upper, 'id')) {
                $label = __($upper);
            }
        }
    }
@endphp

<span {{ $attributes->merge(['class' => trim($badgeClass . ' inline-flex items-center gap-1.5 font-mono uppercase tracking-[0.12em] font-semibold whitespace-nowrap ' . $sizeClass)]) }}>
    @if($dot || $pulse)
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotColor }} {{ $pulseClass }}" aria-hidden="true"></span>
    @endif
    <span>{{ $label }}</span>
</span>
