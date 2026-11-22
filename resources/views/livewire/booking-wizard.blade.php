@php
    $stepLabels = [
        1 => '1. Address',
        2 => '2. Item Details',
        3 => '3. Payment',
    ];
    $progressWidthClass = match ($currentStep) {
        1 => 'w-1/3',
        2 => 'w-2/3',
        default => 'w-full',
    };
@endphp

<div id="bookingWizardRoot" class="fc-glass-panel rounded-2xl border border-border-hairline bg-surface-1 backdrop-blur-md shadow-hud min-w-0">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle px-5 py-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow">
                <x-icon name="globe" :size="20" />
            </span>
            <div class="min-w-0">
                <h2 class="font-display text-base sm:text-lg font-semibold tracking-tight text-ink-primary">
                    FastCargo Multi-Leg Booking Wizard
                </h2>
                <p class="text-xs text-ink-muted">ASEAN 3D Corridor Flight Planner &amp; Escrow Checkout</p>
            </div>
        </div>

        <x-ui.badge tone="cyan" size="md" :dot="true" class="font-mono tabular-nums">
            Step {{ $currentStep }} of 3
        </x-ui.badge>
    </header>

    <div class="p-4 sm:p-6 space-y-6 min-w-0">
        {{-- 3-Step Mission Progress Telemetry --}}
        <div class="space-y-2.5">
            <div class="h-2 w-full overflow-hidden rounded-full bg-surface-2 border border-border-subtle"
                role="progressbar" aria-valuenow="{{ $currentStep }}" aria-valuemin="1" aria-valuemax="3"
                aria-label="Booking wizard progress">
                <div class="h-full rounded-full bg-gradient-to-r from-cyan-deep via-cyan-glow to-emerald-glow transition-all duration-300 {{ $progressWidthClass }}"></div>
            </div>

            <div class="grid grid-cols-3 gap-2 text-xs font-medium">
                @foreach ($stepLabels as $stepNum => $label)
                    @php
                        $isDone = $currentStep > $stepNum;
                        $isCurrent = $currentStep === $stepNum;
                    @endphp
                    <div class="flex items-center gap-1.5 min-w-0 {{ $stepNum === 2 ? 'justify-center' : ($stepNum === 3 ? 'justify-end' : 'justify-start') }} {{ $isCurrent ? 'text-cyan-glow font-semibold' : ($isDone ? 'text-emerald-glow' : 'text-ink-muted') }}">
                        @if ($isDone)
                            <x-icon name="check" :size="14" />
                        @endif
                        <span class="truncate">{{ $label }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        @if ($serviceableHubCount < 2)
            <x-ui.alert type="warning" title="Insufficient Active Hub Coverage" :dismissible="false">
                Both Origin and Destination hubs must have active on-duty coverage before a booking can be placed.
            </x-ui.alert>
        @endif

        @if ($currentStep === 1)
            @include('livewire.booking-wizard.step-1-route')
        @endif

        @if ($currentStep === 2)
            @include('livewire.booking-wizard.step-2-cargo')
        @endif

        @if ($currentStep === 3 && $step3Invoice && $step3Invoice->booking)
            @include('livewire.booking-wizard.step-3-payment')
        @endif
    </div>
</div>
