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
    const fmt = value => Number(value).toLocaleString('ru-RU', { maximumFractionDigits: 6 });
    function effectText(effects) {
        return effects.map(e => `<span class="effect-chip effect-${e.kind === 'healing' ? 'good' : 'bad'}">${e.kind === 'healing' ? 'Лечение: ' : 'Урон: '}${esc(e.label)} ${fmt(e.amount)}</span>`).join(' ');
    }
    function renderDose(dose) {
        const panel = document.getElementById('mixture-dose-result');
        const summary = document.getElementById('mixture-dose-summary');
        panel.innerHTML = `<h4>Одна порция: ${fmt(dose.volume)} ед.</h4>` + dose.components.map(item => {
            const info = item.rate == null ? 'Нет подтверждённой скорости для расчёта' :
                `${esc(item.path)} · ${fmt(item.rate)} ед./цикл · ≈ ${fmt(item.cycles)} циклов`;
            const conditional = item.excluded_effects.map(e => `<li>${esc(e.path)}: ${esc(e.text)}${e.conditions.length ? ' · ' + esc(e.conditions.join('; ')) : ''}${e.chance ? ' · ' + esc(e.chance) : ''}</li>`).join('');
            const thresholds = Object.entries(item.thresholds).map(([key, threshold]) =>
                `<p class="${threshold.reached ? 'effect-bad' : 'muted'}">${key === 'criticalOverdose' ? 'Критический порог' : 'Порог передозировки'}: ${fmt(threshold.threshold)} ед.${threshold.reached ? ' — достигнут в порции' : ''}</p>`).join('');
            return `<div class="mixture-total-row" style="display:block"><strong>${esc(item.name)} — ${fmt(item.amount)} ед.</strong>
                <p class="muted">${esc(item.source || 'Источник не указан')} · ${info}</p>
                <div class="reagent-effect-list">${item.effects.length ? effectText(item.effects) : 'Числовая оценка лечения/урона отсутствует.'}</div>
                ${item.modified ? '<p class="muted">Изменён в форке; точные значения неизвестны.</p>' : ''}
                ${item.multiple_paths ? '<p class="muted">Другие пути метаболизма не входят в оценку.</p>' : ''}${thresholds}
                ${conditional ? '<details><summary>Эффекты, не включённые в сумму</summary><ul class="list">' + conditional + '</ul></details>' : ''}</div>`;
        }).join('');
        summary.innerHTML = '<h4>Итог оценённых эффектов по группам</h4>' + (dose.summary.length ? dose.summary.map(group =>
            `<div><strong>${esc(group.path)}</strong><div class="reagent-effect-list">${effectText(group.effects)}</div></div>`).join('') : '<p class="muted">Недостаточно данных для числовой оценки.</p>');
    }
    document.getElementById('mixture-build').addEventListener('click', async () => {
        const components = [...list.querySelectorAll('[data-mixture-row]')].map(row => ({
            reagent_id: Number(row.querySelector('[name="reagent_id"]').value),
            ratio: Number(row.querySelector('[name="ratio"]').value),
        }));
        const totalVolume = Number(document.getElementById('mixture-volume').value);
        const doseVolume = Number(document.getElementById('mixture-dose-volume').value);
        if (components.some(item => !item.reagent_id || !Number.isFinite(item.ratio) || item.ratio <= 0) || !Number.isFinite(totalVolume) || totalVolume <= 0) {
            status.textContent = 'Выбери каждый реагент и укажи положительные пропорции и объём.';
            return;
        }
        if (!Number.isFinite(doseVolume) || doseVolume < 0.0001 || doseVolume > totalVolume) {
            status.textContent = 'Укажи положительный объём дозы, не превышающий объём смеси.';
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
                body: JSON.stringify({ total_volume: totalVolume, dose_volume: doseVolume, components }),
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
            renderDose(data.dose);
            result.hidden = false;
            status.textContent = 'План построен.';
        } catch (error) {
            status.textContent = error.message || 'Ошибка расчёта.';
        } finally {
            button.disabled = false;
        }
    });
})();
