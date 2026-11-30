@extends('layouts.landing')

@section('title', __('Terms of Service'))

@section('content')
    <div class="mx-auto max-w-3xl px-4 py-16">
        <x-ui.card :title="__('Terms of Service')" :telemetry-code="null">
            <div class="space-y-5 text-sm leading-relaxed text-ink-secondary">
                <p>{{ __('Use FastCargo to book, pay for, and track freight shipments. Provide accurate cargo descriptions, weights, recipient contacts, and customs documents. Keep your account credentials secure and share tracking links only with intended recipients.') }}</p>
                <h2 class="text-base font-semibold text-ink-primary">{{ __('Cargo and customs') }}</h2>
                <p>{{ __('Only permitted goods are accepted. Restricted goods may require documentation and verification before dispatch. Estimated duty, taxes, and arrival times are informational. Customs authorities determine final duties and clearance.') }}</p>
                <h2 class="text-base font-semibold text-ink-primary">{{ __('Payment and claims') }}</h2>
                <p>{{ __('Review the invoice and any promo or wallet credit before confirming payment. Open the shipment detail to submit a claim and follow the resolution. Refund and settlement records remain available for financial reconciliation.') }}</p>
            </div>
        </x-ui.card>
    </div>
@endsection
