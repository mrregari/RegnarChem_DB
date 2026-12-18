// Выбор реагентов, пагинация и копирование списка на странице каталога реагентов.
(() => {
    const list = document.getElementById('selected-reagents-list');
    const copy = document.getElementById('copy-selected-reagents');
    const chosen = new Map();
    const results = document.querySelector('.grid');
    const pagination = document.getElementById('reagent-pagination');
    const status = document.getElementById('reagent-load-status');
    let loading = false,
        finished = false,
        filtering = false,
        loadGeneration = 0;
    function syncVisibleSelections() {
        results.querySelectorAll('.reagent-pick-input').forEach((cb) => {
            cb.checked = chosen.has(cb.value);
        });
    }
    document.addEventListener('reagent:filters-loading', () => {
        loadGeneration++;
        loading = false;
        filtering = true;
        if (status) observer.unobserve(status);
    });
    document.addEventListener('reagent:filters-updated', () => {
        finished = false;
        loading = false;
        filtering = false;
        syncVisibleSelections();
        if (status) status.textContent = 'Прокрути вниз — каталог подгрузит следующую порцию.';
        if (status) observer.observe(status);
    });
    document.addEventListener('reagent:filters-failed', () => {
        filtering = false;
        if (status && !finished) observer.observe(status);
    });
    function render() {
        list.replaceChildren();
        if (!chosen.size) {
            const empty = document.createElement('span');
            empty.className = 'muted';
            empty.textContent = 'Пока ничего не выбрано.';
            list.append(empty);
            return;
        }
        for (const [id, item] of chosen) {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'tag selected-reagent-chip';
            chip.textContent = item.name + (item.proto ? ' · ' + item.proto : '') + ' ×';
            chip.title = 'Убрать из выбранного';
            chip.addEventListener('click', () => {
                chosen.delete(id);
                const cb = [...document.querySelectorAll('.reagent-pick-input')].find((c) => c.value === id);
                if (cb) cb.checked = false;
                render();
            });
            list.append(chip);
        }
    }
    document.addEventListener('change', (e) => {
        const cb = e.target.closest('.reagent-pick-input');
        if (!cb) return;
        if (cb.checked) chosen.set(cb.value, { name: cb.dataset.name || '', proto: cb.dataset.proto || '' });
        else chosen.delete(cb.value);
        render();
    });
    copy?.addEventListener('click', async () => {
        const text = [...chosen.values()]
            .map((x) => x.name + (x.proto ? ' [' + x.proto + ']' : ''))
            .join('\n');
        if (!text) {
            copy.textContent = 'Сначала выбери реагенты';
            return;
        }
        try {
            await navigator.clipboard.writeText(text);
            copy.textContent = 'Скопировано ✓';
        } catch (e) {
            copy.textContent = text;
        }
    });
    function nextLink() {
        return (
            pagination?.querySelector('a[rel="next"]') ||
            pagination?.querySelector('a[aria-label*="Next"],a[aria-label*="Следующ"]')
        );
    }
    async function loadMore() {
        if (loading || finished || filtering) return;
        const link = nextLink();
        if (!link) {
            finished = true;
            if (status) status.textContent = 'Все химикаты загружены.';
            if (status) observer.unobserve(status);
            return;
        }
        loading = true;
        const generation = loadGeneration;
        if (status) status.textContent = 'Загружаю ещё химикаты…';
        try {
            const response = await fetch(link.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const html = await response.text();
            if (generation !== loadGeneration) return;
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const cards = [...doc.querySelectorAll('.grid .reagent-card')];
            if (!cards.length) {
                finished = true;
                if (status) status.textContent = 'Все химикаты загружены.';
                if (status) observer.unobserve(status);
                return;
            }
            cards.forEach((card) => results.append(card));
            syncVisibleSelections();
            const nextPagination = doc.getElementById('reagent-pagination');
            if (nextPagination && pagination) pagination.innerHTML = nextPagination.innerHTML;
            else finished = true;
            if (!nextLink()) finished = true;
            if (status)
                status.textContent = finished
                    ? 'Все химикаты загружены.'
                    : 'Прокрути вниз для следующей порции.';
            if (finished && status) observer.unobserve(status);
        } catch (error) {
            if (generation === loadGeneration && status)
                status.textContent =
                    'Не удалось загрузить следующую порцию. Прокрути ещё раз, чтобы повторить.';
        } finally {
            if (generation === loadGeneration) loading = false;
        }
    }
    const observer = new IntersectionObserver(
        (entries) => {
            if (entries.some((e) => e.isIntersecting)) loadMore();
        },
        { rootMargin: '700px' }
    );
    if (status) observer.observe(status);
})();
