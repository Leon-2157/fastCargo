@props(['user'])

<dialog id="onboardingTour" aria-labelledby="onboardingTourTitle"
    data-onboarding-csrf="{{ csrf_token() }}"
    data-onboarding-complete="{{ route('customer.onboarding.complete', [], false) }}"
    data-onboarding-new="{{ $user->consent_accepted_at && !$user->onboarding_completed_at ? '1' : '0' }}"
    class="fixed inset-x-0 bottom-4 top-auto mx-auto w-[min(92vw,32rem)] p-0 rounded-xl border border-cyan-glow/40 bg-surface-0 text-ink-primary shadow-glow-cyan backdrop:bg-slate-900/40">
    <div class="p-5">
        <p class="text-xs font-semibold uppercase tracking-wider text-cyan-glow" data-tour-count></p>
        <h2 id="onboardingTourTitle" class="mt-2 font-display text-xl font-semibold text-ink-primary" data-tour-title></h2>
        <p class="mt-2 text-sm text-ink-secondary" data-tour-detail></p>
        <p class="mt-2 text-sm text-crimson-glow" data-tour-error hidden role="alert">{{ __('Could not save your tour progress. Try again.') }}</p>
        <div class="mt-5 flex justify-between gap-3">
            <x-ui.button type="button" variant="secondary" data-tour-skip>{{ __('Skip') }}</x-ui.button>
            <x-ui.button type="button" data-tour-next>{{ __('Next') }}</x-ui.button>
        </div>
    </div>
</dialog>
