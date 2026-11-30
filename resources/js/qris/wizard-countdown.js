let timer = null;

export function syncWizardQrisCountdown() {
    const checkout = document.querySelector('[data-wizard-qris-checkout]');
    const clock = checkout?.querySelector('#wizardQrisCountdown');
    const expiresAt = Number(clock?.closest('[data-expires-ts]')?.dataset.expiresTs ?? 0);
    const remaining = checkout?.dataset.qrisActive === '1' && Number.isFinite(expiresAt)
        ? Math.max(0, expiresAt - Math.floor(Date.now() / 1000))
        : 0;

    if (clock) {
        const minutes = String(Math.floor(remaining / 60)).padStart(2, '0');
        const seconds = String(remaining % 60).padStart(2, '0');
        clock.textContent = `${minutes}:${seconds}`;
        clock.classList.toggle('text-danger', remaining === 0);

        checkout.querySelectorAll('[data-qris-waiting], [data-qris-payment-code]')
            .forEach((node) => node.classList.toggle('hidden', remaining === 0));
        checkout.querySelectorAll('[data-qris-failed]')
            .forEach((node) => node.classList.toggle('hidden', remaining > 0));
        checkout.querySelectorAll('[data-qris-copy]')
            .forEach((button) => { button.disabled = remaining === 0; });
    }

    if (remaining > 0 && timer === null) {
        timer = setInterval(syncWizardQrisCountdown, 1000);
    } else if (remaining === 0 && timer !== null) {
        clearInterval(timer);
        timer = null;
    }
}
