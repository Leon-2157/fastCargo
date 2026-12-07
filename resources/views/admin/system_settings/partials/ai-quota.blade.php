<x-ui.card :heading-level="2" :title="__('AI Usage Limits')" :subtitle="__('Per-minute burst throttling and daily request caps by role')" icon="sparkle" padding="p-5">
    <form method="POST" action="{{ route('admin.settings.update', [], false) }}" class="space-y-4 min-w-0">
        @csrf
        @method('PUT')
        <x-ui.input
            name="ai_rate_limit_per_min"
            type="number"
            :label="__('Requests per Minute')"
            :value="old('ai_rate_limit_per_min', $aiQuotaLimits['ai_rate_limit_per_min'])"
            :error="$errors->first('ai_rate_limit_per_min')"
            class="font-mono tabular-nums"
            min="1"
            max="1000"
            required
        />
        <x-ui.input
            name="ai_quota_customer_daily"
            type="number"
            :label="__('Daily Requests per Customer or WhatsApp Number')"
            :value="old('ai_quota_customer_daily', $aiQuotaLimits['ai_quota_customer_daily'])"
            :error="$errors->first('ai_quota_customer_daily')"
            class="font-mono tabular-nums"
            min="1"
            max="100000"
            required
        />
        <x-ui.input
            name="ai_quota_operator_daily"
            type="number"
            :label="__('Daily Requests per Operator')"
            :value="old('ai_quota_operator_daily', $aiQuotaLimits['ai_quota_operator_daily'])"
            :error="$errors->first('ai_quota_operator_daily')"
            class="font-mono tabular-nums"
            min="1"
            max="100000"
            required
        />
        <div class="pt-3 border-t border-border-subtle flex justify-end">
            <x-ui.button type="submit" icon="check">{{ __('Save Limits') }}</x-ui.button>
        </div>
    </form>
</x-ui.card>
