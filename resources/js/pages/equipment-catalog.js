// Каталог экипировки: поиск, карточки и вкладки версий по форкам.
// URL поиска приходит из data-search-url у #catalog-results (см. loadouts/catalog.blade.php).
(() => {
    const endpoint = document.getElementById('catalog-results').dataset.searchUrl;
    const query = document.getElementById('catalog-query');
    const category = document.getElementById('catalog-category');
    const sort = document.getElementById('catalog-sort');
    const unique = document.getElementById('catalog-unique');
    const count = document.getElementById('catalog-count');
    const results = document.getElementById('catalog-results');
    const labels = {
        armor: 'Прочая броня',
        armor_head: 'Броня: голова',
        armor_eyes: 'Броня: глаза',
        armor_mask: 'Броня: маски',
        armor_neck: 'Броня: шея',
        armor_chest: 'Броня: нагрудник',
        armor_clothing: 'Броня: одежда / комбинезоны',
        armor_outer: 'Броня: верхняя одежда',
        armor_belt: 'Разгрузки и пояса',
        armor_back: 'Рюкзаки и спинные слоты',
        armor_gloves: 'Перчатки',
        armor_shoes: 'Обувь',
        armor_other: 'Прочая броня',
        weapon: 'Оружие',
        melee: 'Ближний бой',
        ammo: 'Боеприпасы',
        grenade: 'Гранаты',
        explosive: 'Взрывчатка',
        medical: 'Медицина',
        storage: 'Хранение',
        tool: 'Инструменты',
        shield: 'Щиты',
        implant: 'Импланты',
        equipment: 'Прочее'
    };
    function summary(item) {
        let parts = Array.isArray(item.humanized_stats) ? [...item.humanized_stats] : [];
        if (item.slots?.length) {
            parts = parts.filter((line) => !line.startsWith('Слоты экипировки:'));
            parts.push('Слоты экипировки: ' + [...item.slots].sort().join(', '));
        }
        if (item.tags?.length) parts.push('Теги предмета: ' + item.tags.join(', '));
        return [...new Set(parts)].join('\n');
    }
    function card(item) {
        const el = document.createElement('article');
        el.className = 'equipment-card';
        const head = document.createElement('div');
        head.className = 'equipment-card-head';
        const titleBox = document.createElement('div');
        const h = document.createElement('h3');
        h.textContent = item.name;
        const id = document.createElement('div');
        id.className = 'equipment-card-meta';
        id.textContent = item.prototype_id + ' · ' + (item.source_name || item.source_fork);
        titleBox.append(h, id);
        const badge = document.createElement('span');
        badge.className = 'tag';
        badge.textContent = labels[item.category] || item.category;
        head.append(titleBox, badge);
        el.append(head);
        if (item.sprite_views) {
            const views = item.sprite_views;
            const panel = document.createElement('div');
            panel.className = 'sprite-preview';
            const frame = document.createElement('div');
            frame.className = 'equipment-sprite-frame';
            const img = document.createElement('img');
            img.className = 'equipment-sprite';
            img.alt = 'Спрайт предмета: ' + item.name;
            img.loading = 'lazy';
            const urls = (views.item || []).filter((x) => typeof x === 'string' && !x.endsWith('/meta.json'));
            let index = 0;
            function next() {
                if (index >= urls.length) {
                    img.removeAttribute('src');
                    return;
                }
                img.src = urls[index++];
            }
            img.addEventListener('error', next);
            if (urls.length) next();
            else img.alt = 'Спрайт предмета не найден';
            frame.append(img);
            panel.append(frame);
            el.append(panel);
        }
        if (item.description) {
            const d = document.createElement('p');
            d.textContent = item.description;
            el.append(d);
        }
        const s = summary(item);
        if (s) {
            const pre = document.createElement('pre');
            pre.textContent = s;
            el.append(pre);
        }
        const file = document.createElement('div');
        file.className = 'equipment-card-meta';
        file.textContent = item.source_file || '';
        el.append(file);
        const actions = document.createElement('div');
        actions.className = 'equipment-card-actions';
        if (item.source_url) {
            const a = document.createElement('a');
            a.href = item.source_url;
            a.target = '_blank';
            a.rel = 'noopener';
            a.textContent = 'Исходный YAML ↗';
            actions.append(a);
        }
        const copy = document.createElement('button');
        copy.type = 'button';
        copy.className = 'button button-outline';
        copy.textContent = 'Скопировать ID';
        copy.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(item.prototype_id);
                copy.textContent = 'Скопировано ✓';
            } catch (e) {
                copy.textContent = item.prototype_id;
            }
        });
        actions.append(copy);
        el.append(actions);
        return el;
    }
    function group(g) {
        const variants = g.variants || [];
        if (variants.length === 1) return card(variants[0]);
        const wrap = document.createElement('div');
        wrap.className = 'equipment-group';
        const tabs = document.createElement('div');
        tabs.className = 'equipment-tabs';
        tabs.setAttribute('role', 'tablist');
        const holder = document.createElement('div');
        const buttons = variants.map((v, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'equipment-tab';
            b.setAttribute('role', 'tab');
            const extra = (v.also_in || []).length;
            b.textContent = (v.source_name || v.source_fork) + (extra ? ' +' + extra : '');
            b.title = [v.source_name || v.source_fork, ...(v.also_in || []).map((x) => x.name)].join('\n');
            b.addEventListener('click', () => show(i));
            b.addEventListener('keydown', (e) => {
                const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
                if (!step) return;
                e.preventDefault();
                const n = (i + step + variants.length) % variants.length;
                show(n);
                buttons[n].focus();
            });
            return b;
        });
        function show(index) {
            buttons.forEach((b, i) => {
                b.setAttribute('aria-selected', i === index ? 'true' : 'false');
                b.tabIndex = i === index ? 0 : -1;
            });
            holder.replaceChildren(card(variants[index]));
            holder.setAttribute('role', 'tabpanel');
        }
        tabs.append(...buttons);
        wrap.append(tabs, holder);
        show(0);
        return wrap;
    }
    let timer,
        requestId = 0;
    async function search() {
        clearTimeout(timer);
        const currentRequest = ++requestId;
        const q = query.value.trim();
        const cat = category.value;
        if (q.length < 2 && !cat) {
            results.replaceChildren();
            count.textContent = 'Введи минимум 2 символа или выбери категорию.';
            const empty = document.createElement('div');
            empty.className = 'panel muted';
            empty.textContent = 'Введи минимум 2 символа или выбери категорию.';
            results.append(empty);
            return;
        }
        results.textContent = 'Загрузка каталога…';
        try {
            const url = new URL(endpoint, window.location.origin);
            if (q) url.searchParams.set('q', q);
            if (cat) url.searchParams.set('category', cat);
            const [sortBy, direction] = sort.value.split(':');
            url.searchParams.set('sort', sortBy);
            url.searchParams.set('direction', direction);
            if (unique.checked) url.searchParams.set('unique_only', '1');
            url.searchParams.set('grouped', '1');
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            if (currentRequest !== requestId) return;
            const groups = data.groups || [];
            count.textContent =
                'Найдено предметов: ' +
                (data.total ?? groups.length) +
                '. Показано: ' +
                (data.shown ?? groups.length) +
                ' (лимит 60).' +
                (unique.checked ? ' Уникальные для форка.' : '');
            results.replaceChildren();
            if (!groups.length) {
                const empty = document.createElement('div');
                empty.className = 'panel muted';
                empty.textContent = 'Предметы не найдены. Проверь синхронизацию и выбранный форк.';
                results.append(empty);
                return;
            }
            groups.forEach((g) => results.append(group(g)));
        } catch (e) {
            if (currentRequest !== requestId) return;
            results.textContent =
                'Не удалось загрузить каталог. Выполни миграции и php artisan equipment:sync.';
        }
    }
    query.addEventListener('input', () => {
        clearTimeout(timer);
        ++requestId;
        timer = setTimeout(search, 300);
    });
    sort.addEventListener('change', search);
    unique.addEventListener('change', search);
    query.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            search();
        }
    });
    category.addEventListener('change', search);
})();
