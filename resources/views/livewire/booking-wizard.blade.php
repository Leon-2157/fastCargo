@php
    $stepStages = [
        1 => ['code' => '01 // ROUTE', 'title' => __('booking.stage_1_title')],
        2 => ['code' => '02 // PAYLOAD', 'title' => __('booking.stage_2_title')],
        3 => ['code' => '03 // CUSTOMS', 'title' => 'Customs review'],
        4 => ['code' => '04 // LAUNCH', 'title' => __('booking.stage_3_title')],
    ];
    $displayedStep = $currentStep === 3 || $reviewingPayment ? 4 : ($reviewingCheckout ? 3 : $currentStep);
    $progressWidthClass = match ($displayedStep) {
        1 => 'w-1/4',
        2 => 'w-1/2',
        3 => 'w-3/4',
        default => 'w-full',
    };
@endphp

<div id="bookingWizardRoot" class="fc-glass-panel fc-spacex-frame flex min-h-0 flex-1 flex-col rounded-xl min-w-0 overflow-hidden">
    <span class="fc-corner-tl" aria-hidden="true"></span>
    <span class="fc-corner-tr" aria-hidden="true"></span>
    <span class="fc-corner-bl" aria-hidden="true"></span>
    <span class="fc-corner-br" aria-hidden="true"></span>

    <header class="shrink-0 space-y-2.5 border-b border-border-subtle px-4 py-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="grid flex-1 grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ($stepStages as $stepNum => $stage)
                    @php
                        $isDone = $displayedStep > $stepNum;
                        $isCurrent = $displayedStep === $stepNum;
                    @endphp
                    <div class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5 min-w-0 transition {{ $isCurrent ? 'border-cyan-glow/65 bg-cyan-glow/12 shadow-glow-cyan' : ($isDone ? 'border-emerald-glow/45 bg-emerald-glow/10' : 'border-border-subtle bg-surface-0/40 opacity-70') }}">
                        <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded border font-mono text-[10px] font-bold {{ $isCurrent ? 'border-cyan-glow text-cyan-glow bg-cyan-glow/15' : ($isDone ? 'border-emerald-glow text-emerald-glow bg-emerald-glow/15' : 'border-border-subtle text-ink-muted') }}">
                            @if ($isDone)
                                <x-icon name="check" :size="11" />
                            @else
                                0{{ $stepNum }}
                            @endif
                        </span>
                        <span class="truncate text-xs font-semibold text-ink-primary">{{ $stage['title'] }}</span>
                    </div>
                @endforeach
            </div>

            <x-ui.badge tone="cyan" size="sm" :dot="true" class="shrink-0 font-mono tabular-nums">
                {{ __('booking.step_of', ['current' => $displayedStep, 'total' => 4]) }}
            </x-ui.badge>
        </div>

        <div class="h-1 w-full overflow-hidden rounded-full bg-surface-2"
            role="progressbar" aria-valuenow="{{ $displayedStep }}" aria-valuemin="1" aria-valuemax="4"
            aria-label="Booking wizard progress">
            <div class="h-full rounded-full bg-gradient-to-r from-cyan-deep via-cyan-glow to-emerald-glow transition-all duration-300 {{ $progressWidthClass }}"></div>
        </div>
    </header>

    <div class="min-h-0 flex-1 overflow-y-auto p-4 space-y-4 min-w-0">
        @if ($serviceableHubCount < 2)
            <x-ui.alert type="warning" :title="__('booking.insufficient_hubs_title')" :dismissible="false">
                {{ __('booking.insufficient_hubs_desc') }}
            </x-ui.alert>
        @endif

        @if ($currentStep === 1)
            @include('livewire.booking-wizard.step-1-route')
            @if (count($upcomingDepartures) > 0)
                <x-warehouse.departures :departures="$upcomingDepartures" />
            @endif
        @endif

        @if ($currentStep === 2)
            @if ($reviewingPayment)
                @include('livewire.booking-wizard.checkout-review')
            @elseif ($reviewingCheckout)
                @include('livewire.booking-wizard.customs-review')
            @else
                @include('livewire.booking-wizard.step-2-cargo')
            @endif
        @endif

        @if ($currentStep === 3 && $step3Invoice && $step3Invoice->booking)
            @include('livewire.booking-wizard.step-3-payment')
        @endif
    </div>
</div>
