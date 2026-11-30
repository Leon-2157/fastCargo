@php
    $privacyUser = $user ?? auth('customer')->user();
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $creditBalanceIdr = (float) ($privacyUser?->credit_balance_idr ?? 0);
    $isPrivacyError = old('_form_scope') === 'account_closure'
        || $errors->has('anonymize')
        || $errors->has('confirm_deletion')
        || ($errors->has('password') && old('_form_scope') !== 'password_update' && old('_method') !== 'PUT' && ! $errors->has('current_password') && ! $errors->has('password_confirmation'));
@endphp
<x-ui.card :title="__('Privacy & Account Data')" icon="shield" class="flex h-full min-h-0 flex-col" padding="p-4 flex-1 min-h-0 overflow-y-auto">
    <div class="flex flex-wrap gap-2">
        <x-ui.button :href="route('customer.profile.export-data')" variant="secondary" size="sm">{{ __('Download My Data (JSON)') }}</x-ui.button>
        <x-ui.button type="button" variant="secondary" size="sm" data-onboarding-replay data-onboarding-dashboard-url="{{ route('customer.dashboard') }}">{{ __('Replay Tour') }}</x-ui.button>
    </div>
    @if ($creditBalanceIdr > 0)
        <div role="status" class="mt-3 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
            <strong>{{ __('Credit Wallet notice:') }}</strong>
            {{ __('You have :balance in your Credit Wallet. Permanent account closure forfeits any unused wallet credit.', ['balance' => $fx->convertFromIdr($creditBalanceIdr, $activeCurrency)['formatted']]) }}
        </div>
    @endif
    @if ($isPrivacyError && ($errors->has('anonymize') || $errors->has('password') || $errors->has('confirm_deletion')))
        <p role="alert" class="mt-3 text-sm font-medium text-rose-700">{{ $errors->first('anonymize') ?: ($errors->first('password') ?: $errors->first('confirm_deletion')) }}</p>
    @endif
    <details class="mt-4 rounded-xl border border-rose-200 bg-rose-50/50 p-3" @if($isPrivacyError) open @endif>
        <summary class="min-h-11 flex items-center cursor-pointer font-semibold text-rose-700">{{ __('Request Account Deletion') }}</summary>
        <form method="POST" action="{{ route('customer.profile.anonymize') }}" class="grid gap-3 pt-2">
            @csrf
            <input type="hidden" name="_form_scope" value="account_closure">
            @if ($creditBalanceIdr > 0)
                <p class="rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-2 text-xs font-medium text-amber-900">
                    {{ __('Warning: Closing your account will permanently forfeit your :balance Credit Wallet balance.', ['balance' => $fx->convertFromIdr($creditBalanceIdr, $activeCurrency)['formatted']]) }}
                </p>
            @endif
            <x-ui.input
                id="privacy-current-password"
                name="password"
                type="password"
                :label="__('Current password')"
                autocomplete="current-password"
                :error="$isPrivacyError ? $errors->first('password') : null"
                required
            />
            <label class="flex items-start gap-2 text-sm text-slate-700">
                <input type="checkbox" name="confirm_deletion" value="1" class="mt-1" required>
                <span>
                    {{ $creditBalanceIdr > 0
                        ? __('I understand that account closure is permanent and any remaining Credit Wallet balance will be forfeited.')
                        : __('I understand that account closure is permanent.') }}
                </span>
            </label>
            <div><x-ui.button type="submit" variant="danger">{{ __('Close my account') }}</x-ui.button></div>
        </form>
    </details>
</x-ui.card>
