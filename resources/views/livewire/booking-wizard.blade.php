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

<div id="bookingWizardRoot" class="fc-glass-panel fc-spacex-frame rounded-xl min-w-0">
    <span class="fc-corner-tl" aria-hidden="true"></span>
    <span class="fc-corner-tr" aria-hidden="true"></span>
    <span class="fc-corner-bl" aria-hidden="true"></span>
    <span class="fc-corner-br" aria-hidden="true"></span>

    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle px-5 py-4">
        <div class="flex items-center gap-3 min-w-0">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/40 bg-cyan-glow/12 text-cyan-glow">
                <x-icon name="globe" :size="20" />
            </span>
            <div class="min-w-0">
                <p class="fc-micro-label text-cyan-glow">{{ __('booking.eyebrow') }}</p>
                <h2 class="font-display text-base sm:text-lg font-semibold tracking-tight text-ink-primary">
                    {{ __('booking.wizard_title') }}
                </h2>
            </div>
        </div>

        <x-ui.badge tone="cyan" size="md" :dot="true" class="font-mono tabular-nums">
            {{ __('booking.step_of', ['current' => $displayedStep, 'total' => 4]) }}
        </x-ui.badge>
    </header>

    <div class="p-4 sm:p-6 space-y-6 min-w-0">
        {{-- SpaceX Flight Stage Stepper --}}
        <div class="space-y-3">
            <div class="h-1.5 w-full overflow-hidden rounded-full bg-surface-2 border border-border-subtle"
                role="progressbar" aria-valuenow="{{ $displayedStep }}" aria-valuemin="1" aria-valuemax="4"
                aria-label="Booking wizard progress">
                <div class="h-full rounded-full bg-gradient-to-r from-cyan-deep via-cyan-glow to-emerald-glow shadow-glow-cyan transition-all duration-300 {{ $progressWidthClass }}"></div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-2.5">
                @foreach ($stepStages as $stepNum => $stage)
                    @php
                        $isDone = $displayedStep > $stepNum;
                        $isCurrent = $displayedStep === $stepNum;
                    @endphp
                    <div class="relative flex items-center gap-2.5 rounded-lg border px-3 py-2 min-w-0 transition {{ $isCurrent ? 'border-cyan-glow/65 bg-cyan-glow/12 shadow-glow-cyan' : ($isDone ? 'border-emerald-glow/45 bg-emerald-glow/10' : 'border-border-subtle bg-surface-0/40 opacity-75') }}">
                        <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md border font-mono text-[11px] font-bold {{ $isCurrent ? 'border-cyan-glow text-cyan-glow bg-cyan-glow/15' : ($isDone ? 'border-emerald-glow text-emerald-glow bg-emerald-glow/15' : 'border-border-subtle text-ink-muted') }}">
                            @if ($isDone)
                                <x-icon name="check" :size="13" />
                            @else
                                0{{ $stepNum }}
                            @endif
                        </span>
                        <div class="min-w-0">
                            <div class="fc-micro-label truncate {{ $isCurrent ? 'text-cyan-glow' : ($isDone ? 'text-emerald-glow' : 'text-ink-muted') }}">
                                {{ $stage['code'] }}
                            </div>
                            <div class="text-xs font-semibold text-ink-primary truncate">{{ $stage['title'] }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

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
            <x-customs.landed-cost :estimate="$landedCost" />
            @include('livewire.booking-wizard.step-3-payment')
        @endif
    </div>
</div>
