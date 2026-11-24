<script>
(() => {
    const input = document.getElementById('operator_city');
    const country = document.getElementById('operator_country_code');
    const cities = document.getElementById('operator_cities');
    let pending;
    let timer;
    let entries = new Map();

    input?.addEventListener('input', () => {
        const query = input.value.trim();
        const chosen = entries.get(query);
        country.value = chosen ?? '';
        pending?.abort();
        clearTimeout(timer);
        if (chosen) return;
        cities.replaceChildren();
        entries = new Map();
        if (query.length < 3) return;

        timer = setTimeout(async () => {
            pending = new AbortController();
            try {
                const params = new URLSearchParams({ q: query, scope: 'world_operator_apply' });
                const response = await fetch('/geo/search?' + params, {
                    signal: pending.signal,
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) return;
                const { items } = await response.json();
                if (input.value.trim() !== query) return;
                for (const item of items) {
                    entries.set(item.label, item.country_code);
                    cities.append(Object.assign(document.createElement('option'), { value: item.label }));
                }
            } catch (error) {
                if (error.name !== 'AbortError') cities.replaceChildren();
            }
        }, 250);
    });
})();
</script>
