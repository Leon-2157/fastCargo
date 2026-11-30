@php
    $stepStages = [
        1 => __('booking.stage_1_title'),
        2 => __('booking.stage_2_title'),
        3 => $isDomesticRoute ? __('Review & Checkout') : __('Customs & Checkout'),
        4 => __('booking.stage_3_title'),
    ];
    $displayedStep = $currentStep === 3 ? 4 : (($reviewingCheckout || $reviewingPayment) ? 3 : $currentStep);
    $progressWidthClass = match ($displayedStep) {
        1 => 'w-1/4',
        2 => 'w-1/2',
        3 => 'w-3/4',
        default => 'w-full',
    };
@endphp

<div id="bookingWizardRoot" class="fc-glass-panel flex min-h-0 flex-1 flex-col rounded-xl border border-slate-200 bg-white shadow-sm min-w-0 overflow-hidden">
    <header class="shrink-0 space-y-2.5 border-b border-slate-200 bg-slate-50/70 px-4 py-3">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div class="grid flex-1 grid-cols-2 gap-2 sm:grid-cols-4">
                @foreach ($stepStages as $stepNum => $stageTitle)
                    @php
                        $isDone = $displayedStep > $stepNum;
                        $isCurrent = $displayedStep === $stepNum;
                        $canNavigateBack = $isDone && $currentStep < 3;
                    @endphp
                    @if ($canNavigateBack)
                        <button type="button"
                            wire:click="goToStep({{ $stepNum }})"
                            class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5 min-w-0 min-h-[44px] text-left transition cursor-pointer border-[#047857]/35 bg-emerald-50/80 hover:border-[#047857] hover:bg-emerald-100/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]"
                            aria-label="{{ __('Back to step :num: :title', ['num' => $stepNum, 'title' => $stageTitle]) }}">
                            <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-md border font-mono text-[10px] font-bold border-[#047857] bg-[#047857] text-white">
                                <x-icon name="check" :size="11" />
                            </span>
                            <span class="truncate text-xs font-semibold text-emerald-800">{{ $stageTitle }}</span>
                        </button>
                    @else
                        <div class="flex items-center gap-2 rounded-lg border px-2.5 py-1.5 min-w-0 min-h-[44px] transition {{ $isCurrent ? 'border-[#1D4ED8] bg-blue-50/90 shadow-xs' : ($isDone ? 'border-[#047857]/35 bg-emerald-50/80' : 'border-slate-200 bg-white/80') }}">
                            <span class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-md border font-mono text-[10px] font-bold {{ $isCurrent ? 'border-[#1D4ED8] bg-[#1D4ED8] text-white' : ($isDone ? 'border-[#047857] bg-[#047857] text-white' : 'border-slate-300 bg-slate-50 text-slate-500') }}">
                                @if ($isDone)
                                    <x-icon name="check" :size="11" />
                                @else
                                    0{{ $stepNum }}
                                @endif
                            </span>
                            <span class="truncate text-xs {{ $isCurrent ? 'font-semibold text-[#1D4ED8]' : ($isDone ? 'font-semibold text-emerald-800' : 'font-medium text-slate-600') }}">{{ $stageTitle }}</span>
                        </div>
                    @endif
                @endforeach
            </div>

            <div class="flex items-center gap-2 shrink-0">
                @if ($hasDraftContent && $currentStep < 3)
                    <button type="button"
                        wire:click="resetWizardDraft"
                        wire:confirm="{{ __('Clear your current draft and start over?') }}"
                        class="inline-flex min-h-[36px] items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-medium text-slate-600 transition hover:border-slate-300 hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]">
                        <i class="fas fa-rotate-left text-[11px]" aria-hidden="true"></i>
                        <span>{{ __('Start Over') }}</span>
                    </button>
                @endif
                <x-ui.badge tone="cyan" size="sm" :dot="true" class="shrink-0 font-mono tabular-nums">
                    {{ __('booking.step_of', ['current' => $displayedStep, 'total' => 4]) }}
                </x-ui.badge>
            </div>
        </div>

        <div class="h-1.5 w-full overflow-hidden rounded-full bg-slate-200/80"
            role="progressbar" aria-valuenow="{{ $displayedStep }}" aria-valuemin="1" aria-valuemax="4"
            aria-label="{{ __('Booking wizard progress') }}">
            <div class="h-full rounded-full bg-gradient-to-r from-[#1D4ED8] via-blue-600 to-[#047857] transition-all duration-300 {{ $progressWidthClass }}"></div>
        </div>
    </header>

    <div class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-5 flex flex-col gap-4 min-w-0 bg-white">
        @if ($restorationNotice)
            <x-ui.alert type="warning" :dismissible="false">
                {{ $restorationNotice }}
            </x-ui.alert>
        @endif

        @if ($serviceableHubCount < 2)
            <x-ui.alert type="warning" :title="__('booking.insufficient_hubs_title')" :dismissible="false">
                {{ __('booking.insufficient_hubs_desc') }}
            </x-ui.alert>
        @endif

        @if ($currentStep === 1)
            @include('livewire.booking-wizard.step-1-route')
            @if (count($upcomingDepartures) > 0)
                <details @if ($originPortId || $destinationPortId) open @endif class="shrink-0 rounded-xl border border-slate-200 bg-slate-50/70">
                    <summary class="flex cursor-pointer items-center justify-between gap-2 px-4 py-2.5 text-xs font-semibold text-slate-800 select-none">
                        <span class="flex items-center gap-2">
                            <x-icon name="ship" :size="14" class="text-[#1D4ED8]" />
                            <span>{{ __('Upcoming Departures & Cut-Off') }}</span>
                            <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ count($upcomingDepartures) }}</x-ui.badge>
                        </span>
                        <span class="text-[11px] font-medium text-slate-500">
                            {{ ($originPortId || $destinationPortId) ? __('Filtered by selected hubs') : __('Click to view schedule') }}
                        </span>
                    </summary>
                    <div class="border-t border-slate-200 p-3">
                        <x-warehouse.departures :departures="$upcomingDepartures" />
                    </div>
                </details>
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
