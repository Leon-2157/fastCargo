import { t } from './i18n.js';

const steps = [
    ['[data-customer-topnav] nav, #customerMobileMenuBtn, #sidebarToggleTop, #accordionSidebar', 'tour.step1_title', 'Navigate your workspace', 'tour.step1_detail', 'Use the navigation bar to switch between your overview, bookings, invoices, and account profile.'],
    ['[data-tour-bookings], [data-deck-search], [data-customer-cockpit], #customerMobileMenuBtn', 'tour.step2_title', 'Book & track shipments', 'tour.step2_detail', 'Open My Bookings to create shipments, import CSV files, or inspect live transit routes.'],
    ['[data-notification-bell-trigger]', 'tour.step3_title', 'Follow shipment updates', 'tour.step3_detail', 'Use the notification bell to review shipment updates and requests for customs documents.'],
    ['[data-tour-profile], [data-customer-topnav] [data-fc-dropdown] button', 'tour.step4_title', 'Manage your account', 'tour.step4_detail', 'Open your profile to control notification preferences, download your data, and replay this tour.'],
];

const highlight = ['outline', 'outline-2', 'outline-offset-4', 'outline-cyan-glow'];

function resolveCsrf(dialog) {
    return dialog?.dataset?.onboardingCsrf
        || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || '';
}

export function initOnboardingTour() {
    const dialog = document.querySelector('#onboardingTour');
    const replayButtons = document.querySelectorAll('[data-onboarding-replay]');
    if (!dialog && replayButtons.length === 0) {
        return;
    }

    const resolveDashboardUrl = (button) => button?.dataset?.onboardingDashboardUrl
        || document.querySelector('[data-customer-topnav] a[href]')?.getAttribute('href')
        || '/';

    replayButtons.forEach((button) => {
        if (button.dataset.fcReplayBound === '1') {
            return;
        }
        button.dataset.fcReplayBound = '1';
        button.addEventListener('click', (event) => {
            const targetUrl = new URL(resolveDashboardUrl(button), window.location.origin);
            if (window.location.pathname !== targetUrl.pathname || !dialog || typeof dialog.showModal !== 'function') {
                targetUrl.searchParams.set('tour', '1');
                window.location.assign(targetUrl.toString());
                return;
            }
            if (typeof dialog._fcStartTour === 'function') {
                dialog._fcStartTour(event);
            }
        });
    });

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
        const [selector, titleKey, titleFallback, detailKey, detailFallback] = steps[step];
        const isVisible = element => {
            const bounds = element.getBoundingClientRect();
            return bounds.width > 0 && bounds.height > 0 && bounds.right > 0 && bounds.left < window.innerWidth;
        };
        target = [...document.querySelectorAll(selector)].find(isVisible)
            ?? [...document.querySelectorAll('[data-customer-topnav] nav, #customerMobileMenuBtn, #sidebarToggleTop')].find(isVisible)
            ?? document.querySelector('[data-customer-topnav] nav, #customerMobileMenuBtn, #sidebarToggleTop');
        target?.classList.add(...highlight);
        dialog.querySelector('[data-tour-count]').textContent = `${step + 1} / ${steps.length}`;
        dialog.querySelector('[data-tour-title]').textContent = t(titleKey, titleFallback);
        dialog.querySelector('[data-tour-detail]').textContent = t(detailKey, detailFallback);
        next.textContent = step === steps.length - 1 ? t('tour.finish', 'Finish') : t('tour.next', 'Next');
    }

    function start(event) {
        if (dialog.open) {
            return;
        }
        opener = event?.currentTarget;
        step = 0;
        if (error) error.hidden = true;
        showStep();
        dialog.showModal();
    }
    dialog._fcStartTour = start;

    function persistCompletion() {
        dialog.dataset.onboardingNew = '0';
        const completeUrl = dialog.dataset.onboardingComplete;
        if (!completeUrl) {
            return;
        }
        fetch(completeUrl, {
            method: 'POST',
            keepalive: true,
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': resolveCsrf(dialog),
            },
            credentials: 'same-origin',
        }).catch(() => {});
    }

    // Never trap the user inside the modal if CSRF expired or the client is offline.
    function closeAndPersist() {
        if (error) error.hidden = true;
        dialog.dataset.onboardingNew = '0';
        if (dialog.open) {
            dialog.close();
        }
        persistCompletion();
    }

    next.addEventListener('click', () => {
        if (step < steps.length - 1) {
            step += 1;
            showStep();
        } else {
            closeAndPersist();
        }
    });
    skip.addEventListener('click', closeAndPersist);
    dialog.addEventListener('cancel', persistCompletion);
    dialog.addEventListener('close', () => {
        target?.classList.remove(...highlight);
        opener?.focus();
    });

    const url = new URL(window.location.href);
    if (url.searchParams.has('tour') || dialog.dataset.onboardingNew === '1') {
        if (url.searchParams.has('tour')) {
            url.searchParams.delete('tour');
            window.history.replaceState(window.history.state, '', url);
        }
        start();
    }
}
