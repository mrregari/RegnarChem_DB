(() => {
    const root = document.getElementById('mixture-builder');
    if (!root) return;
    const list = document.getElementById('mixture-components');
    const template = document.getElementById('mixture-row-template');
    const add = document.getElementById('mixture-add');
    if (!template || !add) return;
    const status = document.getElementById('mixture-status');
    const result = document.getElementById('mixture-result');
    const token = document.querySelector('meta[name="csrf-token"]')?.content;

    function updateRows() {
        const rows = [...list.querySelectorAll('[data-mixture-row]')];
        rows.forEach(row => row.querySelector('.mixture-remove').disabled = rows.length === 1);
        add.disabled = rows.length >= 20;
    }
    function addRow() {
        if (list.querySelectorAll('[data-mixture-row]').length >= 20) return;
        const row = template.content.firstElementChild.cloneNode(true);
        // Уникальные идентификатор и подпись сохраняются даже без сборки Vite.
        const select = row.querySelector('select');
        select.id += '-' + (++rowSerial);
        row.querySelector('label').htmlFor = select.id;
        row.querySelector('.mixture-remove').addEventListener('click', () => { row.remove(); updateRows(); });
        list.append(row);
        updateRows();
    }
    let rowSerial = 0;
    addRow();
    add.addEventListener('click', addRow);

    function esc(value) {
        return String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char]);
    }
    function renderNode(node) {
        const kind = node.kind === 'reaction' ? `РЕАКЦИЯ: ${node.recipe}` : ({ dispenser: 'РАЗДАТЧИК', cycle: 'ЦИКЛ', limit: 'ЛИМИТ', missing: 'РЕЦЕПТ НЕ НАЙДЕН' }[node.kind] || node.kind);
        const children = (node.children || []).map(renderNode).join('');
        const catalysts = (node.catalysts || []).map(item => `<div class=\"mixture-catalyst-node\"><small>КАТАЛИЗАТОР · НЕ РАСХОДУЕТСЯ</small>${renderNode(item)}</div>`).join('');
        const alt = node.alternatives ? `<small> · альтернативных рецептов: ${node.alternatives}</small>` : '';
        const req = node.requirements || {};
        const conditions = [req.min_temp != null ? `мин. ${req.min_temp}°` : '', req.max_temp != null ? `макс. ${req.max_temp}°` : '', Array.isArray(req.mixer) && req.mixer.length ? `мешалка: ${req.mixer.join(', ')}` : ''].filter(Boolean).join(' · ');
        return `<details class="mixture-tree-node" ${node.kind === 'reaction' ? 'open' : ''}><summary><strong>${esc(node.name)}</strong><span>${Number(node.amount).toLocaleString('ru-RU', { maximumFractionDigits: 4 })} ед.</span><small>${esc(kind)}</small>${alt}${conditions ? `<small> · ${esc(conditions)}</small>` : ''}</summary>${children ? `<div class="mixture-tree-children">${children}</div>` : ''}${catalysts ? `<div class="mixture-tree-children mixture-catalysts">${catalysts}</div>` : ''}</details>`;
    }
    document.getElementById('mixture-build').addEventListener('click', async () => {
        const components = [...list.querySelectorAll('[data-mixture-row]')].map(row => ({
            reagent_id: Number(row.querySelector('[name="reagent_id"]').value),
            ratio: Number(row.querySelector('[name="ratio"]').value),
        }));
        const totalVolume = Number(document.getElementById('mixture-volume').value);
        if (components.some(item => !item.reagent_id || !Number.isFinite(item.ratio) || item.ratio <= 0) || !Number.isFinite(totalVolume) || totalVolume <= 0) {
            status.textContent = 'Выбери каждый реагент и укажи положительные пропорции и объём.';
            return;
        }
        status.textContent = 'Рассчитываем цепочку реакций…';
        result.hidden = true;
        const button = document.getElementById('mixture-build');
        button.disabled = true;
        try {
            const response = await fetch(root.dataset.planUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', ...(token ? { 'X-CSRF-TOKEN': token } : {}) },
                body: JSON.stringify({ total_volume: totalVolume, components }),
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Не удалось построить план.');
            document.getElementById('mixture-total').textContent = `${data.total_volume} ед.`;
            document.getElementById('mixture-targets').innerHTML = data.components.map(item => `<div class="mixture-total-row"><strong>${esc(item.name)}</strong><span>${item.amount} ед. <small>(доля ${item.ratio})</small></span></div>`).join('');
            document.getElementById('mixture-tree').innerHTML = data.components.map(item => `<div class="mixture-target-tree"><h4>${esc(item.name)} · ${item.amount} ед.</h4>${renderNode(item.tree)}</div>`).join('');
            document.getElementById('mixture-base').innerHTML = data.base_ingredients.length
                ? data.base_ingredients.map(item => `<div class="mixture-total-row"><strong>${esc(item.name)}</strong><span>${item.amount} ед. <small>${item.available_in_dispenser ? 'РАЗДАТЧИК' : 'НЕ ПОДТВЕРЖДЁН'}</small></span></div>`).join('')
                : '<p class="muted">Не удалось определить исходные реагенты из раздатчиков.</p>';
            document.getElementById('mixture-catalysts').innerHTML = data.catalyst_requirements.length
                ? data.catalyst_requirements.map(item => `<div class="mixture-total-row"><strong>${esc(item.name)}</strong><span>${item.amount} ед. <small>${item.available_in_dispenser ? 'ЕСТЬ В РАЗДАТЧИКЕ' : 'НУЖНО ПОЛУЧИТЬ'}</small></span></div>`).join('')
                : '<p class="muted">Катализаторы не требуются.</p>';
            document.getElementById('mixture-catalyst-base').innerHTML = data.catalyst_base_ingredients.length
                ? data.catalyst_base_ingredients.map(item => `<div class="mixture-total-row"><strong>${esc(item.name)}</strong><span>${item.amount} ед.</span></div>`).join('')
                : '<p class="muted">Дополнительные исходники для катализаторов не нужны.</p>';
            document.getElementById('mixture-warnings').innerHTML = data.warnings.map(w => `<div class="notice notice-error">${esc(w)}</div>`).join('');
            result.hidden = false;
            status.textContent = 'План построен.';
        } catch (error) {
            status.textContent = error.message || 'Ошибка расчёта.';
        } finally {
            button.disabled = false;
        }
    });
})();
