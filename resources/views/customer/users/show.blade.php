@extends('layouts.dashboard')

@section('title', __('Account Profile'))
@section('align-dashboard-content', '1')

@php
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
  $activeCurrency = $fx->activeCurrency();
  $resolvedTimezone = $tz->resolve($user);
  $timezoneOptions = [
    'Asia/Jakarta' => __('Asia/Jakarta (WIB, UTC+7) - Indonesia Barat, Thailand, Vietnam'),
    'Asia/Makassar' => __('Asia/Makassar (WITA, UTC+8) - Singapore, Malaysia, Philippines'),
    'Asia/Jayapura' => __('Asia/Jayapura (WIT, UTC+9) - Indonesia Timur'),
    'Asia/Bangkok' => 'Asia/Bangkok (UTC+7)',
    'Asia/Singapore' => 'Asia/Singapore (SGT, UTC+8)',
  ];
  if (! array_key_exists($resolvedTimezone, $timezoneOptions)) {
    $timezoneOptions[$resolvedTimezone] = $resolvedTimezone;
  }
  $creditBalanceIdr = (float) ($user->credit_balance_idr ?? 0);
  $creditLedgers = $creditLedgers ?? collect();
@endphp

@section('content')
  <div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 pb-20 lg:grid-cols-12">
    <div class="min-h-0 min-w-0 lg:col-span-7">
      <x-ui.card :title="__('Personal Identity')" icon="users" class="flex h-full min-h-0 flex-col" padding="p-4 flex flex-1 flex-col min-h-0">
        <x-slot:actions>
          <x-ui.badge :status="$user->status ?? 'ACTIVE'" size="xs" dot>
            {{ __($user->status ?? 'ACTIVE') }}
          </x-ui.badge>
        </x-slot:actions>

        <form method="POST" action="{{ route('customer.profile.update') }}" class="flex flex-1 flex-col gap-3">
          @csrf
          @method('PUT')

          <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
            <x-ui.input
              name="name"
              :label="__('Full Name')"
              :value="old('name', $user->name)"
              :error="$errors->first('name')"
              required
            />

            <div class="space-y-1.5 min-w-0">
              <x-ui.input
                id="profile-email-display"
                type="email"
                :label="__('Email Address')"
                :value="$user->email"
                disabled
                class="bg-slate-100 text-slate-600 cursor-not-allowed"
              />
              <div class="flex items-center gap-1.5 text-xs text-ink-muted">
                <span>{{ __('Email verification:') }}</span>
                <x-ui.badge tone="emerald" size="xs" dot>{{ __('Verified') }}</x-ui.badge>
              </div>
            </div>

            <x-ui.input
              name="phone"
              :label="__('Contact Phone Number')"
              :value="old('phone', $user->phone)"
              placeholder="+628123456789"
              :error="$errors->first('phone')"
            />

            <x-ui.select
              name="timezone"
              :label="__('Operational Timezone')"
              :options="$timezoneOptions"
              :selected="old('timezone', $resolvedTimezone)"
              :error="$errors->first('timezone')"
              :hint="__('Current local time:') . ' ' . $tz->format(now(), $user, 'd M Y, H:i T')"
            />
          </div>

          <div class="pt-2">
            <x-ui.button type="submit" variant="primary" size="sm" icon="check">
              {{ __('Save Changes') }}
            </x-ui.button>
          </div>
        </form>
      </x-ui.card>
    </div>

    <x-ui.notification-preferences-card role="customer" :user="$user" id="notification-preferences" class="h-full min-h-0 scroll-mt-20 lg:col-span-5" />

    <div id="credit-wallet" class="min-h-0 min-w-0 scroll-mt-20 lg:col-span-12">
      <x-ui.card :title="__('Credit Wallet')" icon="shield" class="flex flex-col" padding="p-4 space-y-3">
        <x-slot:actions>
          <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge tone="emerald" size="md">{{ $fx->convertFromIdr($creditBalanceIdr, $activeCurrency)['formatted'] }}</x-ui.badge>
            <x-ui.button :href="route('customer.invoices.index', ['wallet' => 1]) . '#credit-wallet'" variant="ghost" size="sm">
              {{ __('Invoices & Wallet') }}
            </x-ui.button>
          </div>
        </x-slot:actions>

        @if($creditLedgers->isEmpty())
          <p class="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-ink-muted">
            {{ __('No credit wallet mutations yet. Approved refunds to Credit Wallet and checkout wallet redemptions are logged here.') }}
          </p>
        @else
          <x-ui.table dense card-mobile>
            <x-slot:head>
              <tr>
                <th>{{ __('Date') }}</th>
                <th>{{ __('Type') }}</th>
                <th>{{ __('Description') }}</th>
                <th class="text-right">{{ __('Amount') }}</th>
                <th class="text-right">{{ __('Balance After') }}</th>
              </tr>
            </x-slot:head>
            @foreach($creditLedgers as $entry)
              @php($isPositive = (float) $entry->amount_idr >= 0)
              <tr>
                <td data-label="{{ __('Date') }}" class="font-mono text-xs text-ink-muted tabular-nums whitespace-nowrap">{{ $tz->format($entry->created_at, $user, 'd M Y, H:i T') }}</td>
                <td data-label="{{ __('Type') }}"><x-ui.badge :tone="$isPositive ? 'emerald' : 'amber'" size="xs">{{ __(str_replace('_', ' ', (string) $entry->entry_type)) }}</x-ui.badge></td>
                <td data-label="{{ __('Description') }}" class="text-xs text-ink-secondary">{{ __((string) $entry->description) }}</td>
                <td data-label="{{ __('Amount') }}" class="text-right font-mono text-xs font-semibold tabular-nums whitespace-nowrap {{ $isPositive ? 'text-emerald-700' : 'text-rose-700' }}">
                  {{ $isPositive ? '+' : '-' }} {{ $fx->convertFromIdr(abs((float) $entry->amount_idr), $activeCurrency)['formatted'] }}
                </td>
                <td data-label="{{ __('Balance After') }}" class="text-right font-mono text-xs text-ink-primary tabular-nums whitespace-nowrap">
                  {{ $fx->convertFromIdr((float) $entry->balance_after_idr, $activeCurrency)['formatted'] }}
                </td>
              </tr>
            @endforeach
          </x-ui.table>
        @endif
      </x-ui.card>
    </div>

    <x-ui.change-password-card role="customer" class="h-full min-h-0 lg:col-span-7" />
    <div class="min-h-0 min-w-0 lg:col-span-5">@include('customer.users.partials.privacy')</div>
  </div>
@endsection
