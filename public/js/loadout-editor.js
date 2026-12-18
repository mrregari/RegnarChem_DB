(() => {
    const root = document.getElementById('loadout-editor');
    if (!root) return;
    const rows = root.querySelector('[data-editor-rows]');
    const template = root.querySelector('[data-editor-template]');
    const query = root.querySelector('[data-editor-query]');
    const results = root.querySelector('[data-editor-results]');
    const status = root.querySelector('[data-editor-status]');
    const marker = root.querySelector('[data-composition-marker]');
    let index = rows.children.length;
    let requestId = 0;
    let timer;
    let pending;
    const count = () => rows.querySelectorAll('[data-editor-row]').length;

    function update() {
        rows.querySelectorAll('[data-editor-remove]').forEach(button => { button.hidden = false; });
        query.disabled = count() >= 20;
        if (query.disabled) {
            results.replaceChildren();
            status.textContent = 'Достигнут предел: 20 позиций.';
        }
    }
    function add(item) {
        if (count() >= 20) return;
        const row = template.content.firstElementChild.cloneNode(true);
        const current = index++;
        row.querySelectorAll('[name]').forEach(field => { field.name = field.name.replace('__INDEX__', String(current)); });
        row.querySelector('[data-editor-item-id]').value = String(item.id);
        row.querySelector('[data-editor-name]').textContent = `${item.name} [${item.prototype_id}]`;
        rows.append(row);
        marker.value = '1';
        query.value = '';
        results.replaceChildren();
        status.textContent = 'Предмет добавлен.';
        invalidate();
        update();
        if (!query.disabled) query.focus();
    }
    function invalidate() {
        ++requestId;
        clearTimeout(timer);
        pending?.abort();
    }
    async function search() {
        invalidate();
        const term = query.value.trim();
        if (term.length < 2 || query.disabled) return;
        const current = requestId;
        pending = new AbortController();
        const url = new URL(root.dataset.searchUrl, location.href);
        url.searchParams.set('q', term);
        status.textContent = 'Поиск…';
        try {
            const response = await fetch(url, {headers: {Accept: 'application/json'}, credentials: 'same-origin', signal: pending.signal});
            if (!response.ok) throw new Error('HTTP '+response.status);
            const data = await response.json();
            if (current !== requestId) return;
            results.replaceChildren();
            for (const item of data.items || []) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'button button-outline loadout-edit-result';
                const name = document.createElement('span');
                name.textContent = item.name_en && item.name_en !== item.name ? `${item.name} (${item.name_en})` : item.name;
                const detail = document.createElement('small');
                detail.textContent = `${item.prototype_id} · ${item.source_name || item.source_fork}`;
                button.append(name, detail);
                button.addEventListener('click', () => add(item));
                results.append(button);
            }
            status.textContent = results.children.length ? `Показано ${results.children.length} из ${data.total ?? results.children.length}.` : 'Предметы не найдены.';
        } catch (error) {
            if (current === requestId && error.name !== 'AbortError') status.textContent = 'Не удалось получить каталог.';
        }
    }
    query.addEventListener('input', () => {
        invalidate();
        results.replaceChildren();
        status.textContent = '';
        if (query.value.trim().length >= 2) timer = setTimeout(search, 300);
    });
    query.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); search(); }
    });
    rows.addEventListener('click', event => {
        const button = event.target.closest('[data-editor-remove]');
        if (!button) return;
        button.closest('[data-editor-row]').remove();
        marker.value = '1';
        update();
    });
    root.querySelector('[data-editor-search]').hidden = false;
    update();
})();
