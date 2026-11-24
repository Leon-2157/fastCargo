@extends('layouts.dashboard')

@section('title', 'Customs Governance')

@section('content')
    <div class="space-y-6">
        <h1 class="font-display text-2xl text-ink-primary">Customs Governance</h1>
        @if ($errors->any())
            <x-ui.alert type="error" :dismissible="false">{{ $errors->first() }}</x-ui.alert>
        @endif

        <x-ui.card title="Compliance Screening" class="fc-spacex-frame">
            <details class="mb-4 rounded-lg border border-border-subtle p-3">
                <summary class="cursor-pointer font-semibold text-cyan-glow">Add screening rule</summary>
                @include('admin.customs.rule-form', ['rule' => null])
            </details>
            @foreach ($rules as $rule)
                <details class="mb-3 rounded-lg border border-border-subtle p-3">
                    <summary class="cursor-pointer text-ink-primary">{{ $rule->keyword ?: $rule->hs_code_prefix }} · {{ $rule->transport_mode ?: 'All modes' }} · {{ str_replace('_', ' ', $rule->action) }}</summary>
                    @include('admin.customs.rule-form')
                </details>
            @endforeach
            {{ $rules->links() }}
        </x-ui.card>

        <x-ui.card title="ASEAN Import Tax Profiles" class="fc-spacex-frame">
            <p class="mb-4 text-sm text-ink-secondary">These rates and thresholds are used for informational estimates.</p>
            @if ($availableCountries)
                <details class="mb-3 rounded-lg border border-border-subtle p-3">
                    <summary class="cursor-pointer font-semibold text-cyan-glow">Add country profile</summary>
                    @include('admin.customs.profile-form', ['profile' => null])
                </details>
            @endif
            @foreach ($profiles as $profile)
                <details class="mb-3 rounded-lg border border-border-subtle p-3">
                    <summary class="cursor-pointer text-ink-primary">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($profile->country_code) }} · Tax {{ $profile->vat_gst_rate_pct }}% · Standard duty {{ $profile->default_duty_rate_pct }}%</summary>
                    @include('admin.customs.profile-form')
                </details>
            @endforeach
        </x-ui.card>
    </div>
@endsection
