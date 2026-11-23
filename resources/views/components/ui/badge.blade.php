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
        'released' => 'emerald',
        'cleared' => 'emerald',
        'active' => 'emerald',
        'online' => 'emerald',
        'approved' => 'emerald',
        'completed' => 'emerald',
        'confirmed' => 'emerald',
        'hub_operator' => 'emerald',

        'in_transit' => 'cyan',
        'dispatched' => 'cyan',
        'live' => 'cyan',
        'processing' => 'cyan',
        'assigned' => 'cyan',
        'country_operator' => 'cyan',
        'customer' => 'cyan',

        'customs' => 'indigo',
        'inspecting' => 'indigo',
        'admin' => 'indigo',
        'operator' => 'indigo',
        'manifested' => 'indigo',
        'sealed' => 'indigo',

        'pending' => 'amber',
        'held' => 'amber',
        'escrow' => 'amber',
        'awaiting' => 'amber',
        'fallback' => 'amber',
        'warning' => 'amber',
        'review' => 'amber',

        'cancelled' => 'crimson',
        'failed' => 'crimson',
        'rejected' => 'crimson',
        'hold' => 'crimson',
        'alert' => 'crimson',
        'overdue' => 'crimson',
        'incident' => 'crimson',
        'expired' => 'crimson',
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
    $label = $slot->isNotEmpty() ? $slot : ucwords(str_replace('_', ' ', (string) $status));
@endphp

<span {{ $attributes->merge(['class' => trim($badgeClass . ' inline-flex items-center gap-1.5 font-mono uppercase tracking-[0.12em] font-semibold whitespace-nowrap ' . $sizeClass)]) }}>
    @if($dot || $pulse)
        <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $dotColor }} {{ $pulseClass }}" aria-hidden="true"></span>
    @endif
    <span>{{ $label }}</span>
</span>
