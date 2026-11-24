<x-ui.card title="Privacy & Account Data" :telemetry-code="null" class="h-full flex flex-col" padding="p-5 flex-1">
    <div class="flex flex-wrap gap-2">
        <x-ui.button :href="route('customer.profile.export-data')" variant="secondary">Download My Data (JSON)</x-ui.button>
        <x-ui.button type="button" variant="secondary" data-onboarding-replay>Replay Tour</x-ui.button>
    </div>
    @if ($errors->has('anonymize') || $errors->has('password') || $errors->has('confirm_deletion'))
        <p role="alert" class="mt-3 text-sm text-crimson-glow">{{ $errors->first('anonymize') ?: ($errors->first('password') ?: $errors->first('confirm_deletion')) }}</p>
    @endif
    <details class="mt-4 rounded-lg border border-border-subtle p-3" @if($errors->has('anonymize')) open @endif>
        <summary class="min-h-11 cursor-pointer font-semibold text-crimson-glow">Request Account Deletion</summary>
        <p class="my-3 text-sm text-ink-secondary">Closing your account removes access and anonymizes contact details. Financial records are retained. Resolve all active shipments and unpaid invoices first.</p>
        <form method="POST" action="{{ route('customer.profile.anonymize') }}" class="grid gap-3">
            @csrf
            <x-ui.input id="privacy-current-password" name="password" type="password" label="Current password" autocomplete="current-password" required />
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="confirm_deletion" value="1" required> I understand that account closure is permanent.</label>
            <div><x-ui.button type="submit" variant="danger">Close my account</x-ui.button></div>
        </form>
    </details>
</x-ui.card>
