const steps = [
    ['#sidebarToggleTop, #accordionSidebar', 'Navigate your workspace', 'Open the sidebar to move between your overview, bookings, invoices, and account profile.'],
    ['[data-tour-bookings]', 'Book & track shipments', 'Open My Bookings to create shipments, import CSV files, or inspect live transit routes.'],
    ['[data-notification-bell-trigger]', 'Follow shipment updates', 'Use the notification bell to review shipment updates and requests for customs documents.'],
    ['[data-tour-profile]', 'Manage your account', 'Open your profile to control notification preferences, download your data, and replay this tour.'],
];

const highlight = ['outline', 'outline-2', 'outline-offset-4', 'outline-cyan-glow'];

export function initOnboardingTour() {
    const dialog = document.querySelector('#onboardingTour');
    if (!dialog || dialog.dataset.initialized || typeof dialog.showModal !== 'function') {
        return;
    }

    dialog.dataset.initialized = '1';
    const next = dialog.querySelector('[data-tour-next]');
    const skip = dialog.querySelector('[data-tour-skip]');
    const error = dialog.querySelector('[data-tour-error]');
    let step = 0;
    let target;
    let opener;

    function showStep() {
        target?.classList.remove(...highlight);
        const [selector, title, detail] = steps[step];
        target = [...document.querySelectorAll(selector)].find(element => {
            const bounds = element.getBoundingClientRect();
            return bounds.width > 0 && bounds.right > 0 && bounds.left < window.innerWidth;
        }) ?? document.querySelector('#sidebarToggleTop');
        target?.classList.add(...highlight);
        dialog.querySelector('[data-tour-count]').textContent = `${step + 1} / ${steps.length}`;
        dialog.querySelector('[data-tour-title]').textContent = title;
        dialog.querySelector('[data-tour-detail]').textContent = detail;
        next.textContent = step === steps.length - 1 ? 'Finish' : 'Next';
    }

    function start(event) {
        if (dialog.open) {
            return;
        }
        opener = event?.currentTarget;
        step = 0;
        error.hidden = true;
        showStep();
        dialog.showModal();
    }

    async function finish() {
        skip.disabled = next.disabled = true;
        error.hidden = true;
        try {
            const response = await fetch(dialog.dataset.onboardingComplete, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': dialog.dataset.onboardingCsrf,
                },
                credentials: 'same-origin',
            });
            if (response.status !== 204) {
                throw new Error('Could not save onboarding');
            }
            dialog.dataset.onboardingNew = '0';
            dialog.close();
        } catch {
            error.hidden = false;
        } finally {
            skip.disabled = next.disabled = false;
        }
    }

    next.addEventListener('click', () => {
        if (step < steps.length - 1) {
            step += 1;
            showStep();
        } else {
            finish();
        }
    });
    skip.addEventListener('click', finish);
    dialog.addEventListener('cancel', event => {
        event.preventDefault();
        finish();
    });
    dialog.addEventListener('close', () => {
        target?.classList.remove(...highlight);
        opener?.focus();
    });

    document.querySelectorAll('[data-onboarding-replay]').forEach(button => button.addEventListener('click', start));
    const url = new URL(window.location.href);
    if (url.searchParams.has('tour') || dialog.dataset.onboardingNew === '1') {
        if (url.searchParams.has('tour')) {
            url.searchParams.delete('tour');
            window.history.replaceState(window.history.state, '', url);
        }
        start();
    }
}
