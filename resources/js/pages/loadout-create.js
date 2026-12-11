// Конструктор набора экипировки (страница создания).
// URL поиска приходит из data-search-url у #loadout-form.
(() => {
    const endpoint = document.getElementById('loadout-form').dataset.searchUrl;
    const slots = document.getElementById('loadout-slots');
    const addButton = document.getElementById('add-loadout-slot');
    const form = document.getElementById('loadout-form');
    let slotCount = slots.querySelectorAll('.loadout-slot').length;
    const maxSlots = 20;
    const labels = {
        armor: 'Броня',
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

    function makeResult(item, slot) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'equipment-result';
        button.setAttribute('role', 'option');
        const left = document.createElement('span');
        const title = document.createElement('strong');
        title.textContent = item.name;
        const meta = document.createElement('small');
        meta.textContent = `${item.prototype_id} · ${item.source_name || item.source_fork}`;
        left.append(title, meta);
        const right = document.createElement('span');
        right.className = 'equipment-result-category';
        right.textContent = labels[item.category] || item.category;
        button.append(left, right);
        button.addEventListener('click', () => {
            slot.querySelector('.equipment-item-id').value = item.id;
            slot.querySelector('.equipment-item-name').value = item.name;
            slot.querySelector('.equipment-search').value = item.name;
            slot.querySelector('.equipment-selected').textContent =
                `${item.name} · ${item.prototype_id} · источник: ${item.source_name || item.source_fork}`;
            slot.querySelector('.equipment-results').replaceChildren();
            const sourceLink = item.source_url;
            if (sourceLink) {
                const a = document.createElement('a');
                a.href = sourceLink;
                a.target = '_blank';
                a.rel = 'noopener';
                a.textContent = 'Открыть исходный YAML ↗';
                a.className = 'muted';
                slot.querySelector('.equipment-selected').append(' · ', a);
            }
        });
        return button;
    }

    async function search(slot) {
        const q = slot.querySelector('.equipment-search').value.trim();
        const category = slot.querySelector('.equipment-category').value;
        const results = slot.querySelector('.equipment-results');
        if (q.length < 2 && !category) {
            results.replaceChildren();
            return;
        }
        results.textContent = 'Поиск по локальному каталогу…';
        try {
            const url = new URL(endpoint, window.location.origin);
            if (q) url.searchParams.set('q', q);
            if (category) url.searchParams.set('category', category);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const data = await response.json();
            results.replaceChildren();
            if (!data.items.length) {
                results.textContent = 'Ничего не найдено. Проверь выбранный форк или синхронизируй каталог.';
                return;
            }
            data.items.forEach((item) => results.append(makeResult(item, slot)));
        } catch (error) {
            results.textContent = 'Не удалось получить каталог. Проверь миграции и выполни equipment:sync.';
        }
    }
    function wire(slot) {
        let timer;
        slot.querySelector('.equipment-search').addEventListener('input', () => {
            slot.querySelector('.equipment-item-id').value = '';
            slot.querySelector('.equipment-item-name').value = '';
            slot.querySelector('.equipment-selected').textContent = 'Предмет не выбран';
            clearTimeout(timer);
            timer = setTimeout(() => search(slot), 250);
        });
        slot.querySelector('.equipment-category').addEventListener('change', () => search(slot));
        slot.querySelector('.clear-equipment').addEventListener('click', () => {
            slot.querySelector('.equipment-search').value = '';
            slot.querySelector('.equipment-item-id').value = '';
            slot.querySelector('.equipment-item-name').value = '';
            slot.querySelector('.equipment-results').replaceChildren();
            slot.querySelector('.equipment-selected').textContent = 'Предмет не выбран';
        });
    }
    slots.querySelectorAll('.loadout-slot').forEach(wire);
    addButton.addEventListener('click', () => {
        if (slotCount >= maxSlots) return;
        const source = slots.querySelector('.loadout-slot');
        const clone = source.cloneNode(true);
        const index = slotCount++;
        clone.dataset.slotIndex = index;
        clone.querySelector('.eyebrow').textContent = 'ПОЗИЦИЯ ' + String(index + 1).padStart(2, '0');
        clone
            .querySelectorAll('[name]')
            .forEach((input) => (input.name = input.name.replace(/items\[\d+\]/, `items[${index}]`)));
        clone.querySelectorAll('input').forEach((input) => {
            if (input.type === 'hidden') input.value = '';
            else if (input.type === 'number') input.value = '1';
            else input.value = '';
        });
        clone.querySelector('.equipment-results').replaceChildren();
        clone.querySelector('.equipment-selected').textContent = 'Предмет не выбран';
        clone.querySelector('.equipment-category').value = '';
        clone.querySelector('.equipment-slot').value = 'head';
        slots.append(clone);
        wire(clone);
        if (slotCount >= maxSlots) addButton.disabled = true;
    });
    form.addEventListener('submit', (event) => {
        const selected = [...slots.querySelectorAll('.loadout-slot')].filter(
            (slot) => slot.querySelector('.equipment-item-id').value
        );
        if (!selected.length) {
            event.preventDefault();
            alert('Выбери хотя бы один предмет из каталога.');
            return;
        }
        // Empty positions are disabled so they are excluded from validation and submission.
        slots.querySelectorAll('.loadout-slot').forEach((slot) => {
            if (!slot.querySelector('.equipment-item-id').value)
                slot.querySelectorAll('[name]').forEach((input) => (input.disabled = true));
        });
    });
})();
