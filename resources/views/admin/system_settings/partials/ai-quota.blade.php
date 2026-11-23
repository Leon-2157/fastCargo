<x-ui.card title="AI Usage Limits" icon="sparkle">
    <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-4">
        @csrf
        @method('PUT')
        <x-ui.input name="ai_rate_limit_per_min" type="number" label="Requests per Minute" :value="$aiQuotaLimits['ai_rate_limit_per_min']" min="1" max="1000" required />
        <x-ui.input name="ai_quota_customer_daily" type="number" label="Daily Requests per Customer or WhatsApp Number" :value="$aiQuotaLimits['ai_quota_customer_daily']" min="1" max="100000" required />
        <x-ui.input name="ai_quota_operator_daily" type="number" label="Daily Requests per Operator" :value="$aiQuotaLimits['ai_quota_operator_daily']" min="1" max="100000" required />
        <x-ui.button type="submit">Save Limits</x-ui.button>
    </form>
</x-ui.card>
