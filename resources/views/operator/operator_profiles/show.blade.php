@extends('layouts.dashboard')

@section('title', __('Country Operator Profile'))

@section('content')
@php
    $isOnDuty = $profile->is_on_duty ?? true;
    $countryCode = strtoupper((string) ($countryCode ?? $profile?->country_code ?? 'ID'));
    $countryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode);
    $maskedPayoutAccount = $profile?->maskedPayoutAccount();
    $parsedPayout = $profile?->parsedPayoutAccount() ?? ['bank_name' => '', 'masked_number' => null, 'bank_account_name' => ''];
@endphp

<div class="w-full min-w-0 space-y-4 pb-20">
    <h1 class="sr-only">{{ __('Country Operator Profile') }} &middot; {{ $user->name }}</h1>

    {{-- Pattern C: 2-Column Obsidian Bento Profile Grid --}}
    <div class="grid grid-cols-1 items-stretch gap-4 lg:grid-cols-12 min-w-0">
        <div class="min-w-0 lg:col-span-7">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 flex h-full flex-col gap-5 min-w-0" aria-label="{{ __('Country Desk Identification') }}">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                            <x-icon name="shield" :size="18" />
                        </span>
                        <div class="min-w-0">
                            <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                                {{ __('Country Desk Identification') }}
                            </h2>
                            <p class="mt-0.5 text-xs text-[#A1A7B3]">
                                {{ __('National jurisdiction scope, active hub coverage, and shift duty controls.') }}
                            </p>
                        </div>
                    </div>

                    <x-ui.badge :tone="$isOnDuty ? 'emerald' : 'slate'" size="sm" dot>
                        {{ $isOnDuty ? __('ON DUTY') : __('OFF DUTY') }}
                    </x-ui.badge>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs min-w-0">
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex flex-col gap-1.5 min-w-0">
                        <dt class="text-[#A1A7B3] font-medium">{{ __('Employee ID') }}</dt>
                        <dd class="font-mono text-sm font-bold text-[#F3F4F6] tabular-nums break-all">{{ $profile->employee_id ?? 'ON-'.$countryCode.'-001' }}</dd>
                    </div>
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex flex-col gap-1.5 min-w-0">
                        <dt class="text-[#A1A7B3] font-medium">{{ __('Operating Country') }}</dt>
                        <dd class="text-sm font-semibold text-[#F3F4F6] break-words">{{ $countryName }} ({{ $countryCode }})</dd>
                    </div>
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex flex-col gap-1.5 min-w-0">
                        <dt class="text-[#A1A7B3] font-medium">{{ __('Active Country Hubs') }}</dt>
                        <dd class="font-mono text-sm font-bold text-[#60A5FA] tabular-nums">{{ $activeHubsCount ?? 0 }}</dd>
                    </div>
                    <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 flex flex-col gap-1.5 min-w-0">
                        <dt class="text-[#A1A7B3] font-medium">{{ __('Operator KPI Rating') }}</dt>
                        <dd class="font-mono text-sm font-bold text-[#FBBF24] tabular-nums">{{ $ratingScore === null ? __('No ratings yet') : number_format($ratingScore, 2).' / 5.00' }}</dd>
                    </div>
                </dl>

                <div class="mt-auto pt-1 min-w-0">
                    @include('operator.operator_profiles.duty-control')
                </div>
            </section>
        </div>

        <div class="min-w-0 lg:col-span-5">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 flex h-full flex-col gap-5 min-w-0" aria-label="{{ __('Edit Contact Credentials') }}">
                <div class="flex items-center gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                        <x-icon name="users" :size="18" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                            {{ __('Edit Contact Credentials') }}
                        </h2>
                        <p class="mt-0.5 text-xs text-[#A1A7B3]">
                            {{ __('Keep dispatch contact and recovery channels up to date.') }}
                        </p>
                    </div>
                </div>

                <form method="POST" action="{{ route('operator.profile.update') }}" class="flex flex-1 flex-col gap-4 min-w-0">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="credentials">

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 min-w-0">
                        <x-ui.input
                            name="name"
                            :label="__('Officer Full Name')"
                            :value="old('name', $user->name)"
                            :error="$errors->first('name')"
                            required
                        />

                        <x-ui.input
                            id="operator-email-display"
                            type="email"
                            :label="__('Email Address (Login)')"
                            :value="$user->email"
                            disabled
                            class="opacity-75 cursor-not-allowed"
                        />

                        <x-ui.input
                            name="phone"
                            :label="__('Emergency Dispatch Mobile Phone')"
                            :value="old('phone', $user->phone)"
                            :error="$errors->first('phone')"
                            required
                        />

                        <x-ui.input
                            name="recovery_email"
                            type="email"
                            :label="__('Recovery Email')"
                            placeholder="recovery@gmail.com"
                            :value="old('recovery_email', $user->recovery_email)"
                            :error="$errors->first('recovery_email')"
                        />
                        <x-ui.input name="timezone" :label="__('Time zone')" list="operator-timezones"
                            :value="old('timezone', $user->timezone ?: 'Asia/Jakarta')"
                            :error="$errors->first('timezone')" required />
                        <datalist id="operator-timezones">
                            @foreach (DateTimeZone::listIdentifiers() as $timezone)
                                <option value="{{ $timezone }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    <div class="mt-auto pt-3 border-t border-white/[0.07]">
                        <x-ui.button type="submit" variant="primary" size="sm" icon="check" class="w-full sm:w-auto min-h-[44px]">
                            {{ __('Update Contact Info') }}
                        </x-ui.button>
                    </div>
                </form>
            </section>
        </div>

        <x-ui.change-password-card role="operator" class="h-full min-h-0 lg:col-span-7" />
        <div id="notification-preferences" class="h-full min-h-0 lg:col-span-5 scroll-mt-20">
            <x-ui.notification-preferences-card role="operator" :user="$user" class="h-full min-h-0" />
        </div>

        <section id="payout-account" class="lg:col-span-12 rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 flex flex-col gap-5 min-w-0 scroll-mt-20" aria-label="{{ __('Bank Payout Account') }}">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                        <x-icon name="shield" :size="18" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                            {{ __('Bank Payout Account') }}
                        </h2>
                        <p class="mt-0.5 text-xs text-[#A1A7B3]">
                            {{ __('Bank account for your operator payouts.') }}
                        </p>
                    </div>
                </div>

                <x-ui.badge :tone="$maskedPayoutAccount ? 'emerald' : 'amber'" size="sm" dot>
                    {{ $maskedPayoutAccount ? __('Configured') : __('Action Required') }}
                </x-ui.badge>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
                <div class="lg:col-span-5 min-w-0 space-y-3">
                    @if ($maskedPayoutAccount)
                        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-4 space-y-2 min-w-0">
                            <p class="text-xs font-medium text-[#A1A7B3]">{{ __('Active Settlement Account (Masked)') }}</p>
                            <p class="font-mono text-sm font-bold text-[#F3F4F6] tabular-nums break-words">{{ $maskedPayoutAccount }}</p>
                            <p class="text-[11px] text-[#A1A7B3]">
                                {{ __('Full account number is encrypted at rest and masked on screen for security.') }}
                            </p>
                        </div>
                    @else
                        <x-ui.alert type="warning">
                            {{ __('No settlement bank account is configured yet. Admin cannot disburse completed leg payouts until you save your bank details.') }}
                        </x-ui.alert>
                    @endif
                </div>

                <form method="POST" action="{{ route('operator.profile.update') }}" class="lg:col-span-7 flex flex-col gap-4 min-w-0">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="section" value="payout_account">

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 min-w-0">
                        <x-ui.input
                            name="bank_name"
                            :label="__('Bank Name')"
                            :value="old('section') === 'payout_account' ? old('bank_name') : $parsedPayout['bank_name']"
                            placeholder="BCA / Mandiri / DBS"
                            :error="$errors->first('bank_name')"
                            required
                        />

                        <x-ui.input
                            name="bank_account_number"
                            :label="__('Account Number')"
                            value=""
                            inputmode="numeric"
                            :placeholder="$parsedPayout['masked_number'] ?? '1234567890'"
                            :hint="$parsedPayout['masked_number'] ? __('Enter full account number to update.') : null"
                            :error="$errors->first('bank_account_number')"
                            class="font-mono tabular-nums"
                            required
                        />

                        <x-ui.input
                            name="bank_account_name"
                            :label="__('Account Beneficiary Name')"
                            :value="old('section') === 'payout_account' ? old('bank_account_name') : $parsedPayout['bank_account_name']"
                            :placeholder="__('Beneficiary Legal Name')"
                            :error="$errors->first('bank_account_name')"
                            required
                        />
                    </div>

                    <div class="pt-2 border-t border-white/[0.07] flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-[#A1A7B3]">
                            {{ __('All payout account changes are recorded in the immutable audit log.') }}
                        </p>
                        <x-ui.button type="submit" variant="primary" size="sm" icon="check" class="w-full sm:w-auto min-h-[44px]">
                            {{ __('Save Payout Account') }}
                        </x-ui.button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>
@endsection
