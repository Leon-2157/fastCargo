export function initGovernanceContent() {
    const help = document.querySelector('[data-help-center]');
    if (help && !help.dataset.initialized) {
        help.dataset.initialized = '1';
        const articles = [...help.querySelectorAll('[data-help-article]')];
        const empty = help.querySelector('[data-help-empty]');
        help.querySelector('[data-help-search]').addEventListener('input', event => {
            const terms = event.target.value.toLocaleLowerCase().trim().split(/\s+/);
            let visible = 0;
            for (const article of articles) {
                const content = article.textContent.toLocaleLowerCase();
                article.hidden = !terms.every(term => content.includes(term));
                visible += Number(!article.hidden);
            }
            empty.hidden = visible !== 0;
        });

        const anchor = articles.find(article => `#${article.id}` === window.location.hash);
        if (anchor) {
            anchor.open = true;
        }
    }

    for (const banner of document.querySelectorAll('[data-announcement]:not([data-announcement=""])')) {
        if (banner.dataset.initialized) {
            continue;
        }
        banner.dataset.initialized = '1';
        const key = `fastcargo-announcement:${banner.dataset.announcement}`;
        try {
            banner.hidden = localStorage.getItem(key) === 'dismissed';
        } catch {
            continue;
        }

        banner.addEventListener('click', event => {
            if (event.target.closest('[data-fc-dismiss="alert"], [data-bs-dismiss="alert"]')) {
                try {
                    localStorage.setItem(key, 'dismissed');
                } catch {}
            }
        });
    }
}
