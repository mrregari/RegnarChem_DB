// Единый поисковый список для всех обычных одиночных select. Исходный
// select сохраняет ID, имя, варианты, значение, проверку и обработчики событий.
const widgets = new WeakMap();
let nextId = 0;
let opened = null;

export function normalizeSearch(value) {
    return String(value ?? '')
        .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
        .normalize('NFC').toLowerCase().replace(/\u0451/g, '\u0435')
        .replace(/[\s_-]+/g, ' ').trim();
}

export function matchesSearch(text, query) {
    const haystack = normalizeSearch(text);
    const compact = haystack.replace(/ /g, '');
    return normalizeSearch(query).split(' ').every(word => haystack.includes(word) || compact.includes(word));
}

function labelText(label) {
    if (!label) return '';
    const copy = label.cloneNode(true);
    copy.querySelectorAll('select, input, button, [data-unified-select]').forEach(node => node.remove());
    return copy.textContent.trim();
}

// Программное изменение значений (история, сброс, зависимые списки, Ordnance)
// не вызывает change. Синхронизируем отображение без лишних событий
// и без изменения общего прототипа HTMLSelectElement.
function watchProperty(select, name, sync) {
    const descriptor = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, name);
    if (!descriptor?.get || !descriptor?.set) return;
    Object.defineProperty(select, name, {
        configurable: true,
        get() { return descriptor.get.call(this); },
        set(value) { descriptor.set.call(this, value); sync(); },
    });
}

export function enhanceSelect(select) {
    if (widgets.has(select) || select.multiple || select.size > 1 || select.closest('template')) return;
    // При клонировании строки удаляем копии списка и идентификаторов другой строки.
    let root = select.parentElement;
    if (root?.hasAttribute('data-unified-select')) {
        root.querySelectorAll('[data-unified-generated]').forEach(node => node.remove());
        select.hidden = false;
        if (root.dataset.originalTabindex === '') select.removeAttribute('tabindex');
        else select.setAttribute('tabindex', root.dataset.originalTabindex);
    } else {
        if (select.hidden) return;
        root = document.createElement('span');
        root.className = 'unified-select';
        root.dataset.unifiedSelect = '';
        root.dataset.originalTabindex = select.getAttribute('tabindex') ?? '';
        select.before(root);
        root.append(select);
    }
    let id;
    do { id = `unified-combobox-${++nextId}`; } while (document.getElementById(id));
    const reagent = select.hasAttribute('data-reagent-value');
    const labels = Array.from(select.labels || []);
    const label = select.getAttribute('aria-label') || labels.map(labelText).filter(Boolean).join(' ')
        || labelText(root.previousElementSibling?.matches('label') ? root.previousElementSibling : null)
        || select.getAttribute('title') || select.name || '\u0412\u044b\u0431\u043e\u0440';
    const input = document.createElement('input');
    input.id = id;
    input.type = 'search';
    input.className = 'unified-select-input';
    input.dataset.unifiedGenerated = '';
    if (reagent) input.dataset.reagentInput = '';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-label', label);
    if (select.hasAttribute('aria-labelledby')) input.setAttribute('aria-labelledby', select.getAttribute('aria-labelledby'));
    if (select.hasAttribute('aria-describedby')) input.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
    if (select.hasAttribute('form')) input.setAttribute('form', select.getAttribute('form'));
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', `${id}-list`);
    if (root.dataset.originalTabindex !== '') input.setAttribute('tabindex', root.dataset.originalTabindex);

    const popup = document.createElement('span');
    popup.className = 'reagent-search-options unified-select-popup';
    popup.dataset.unifiedGenerated = '';
    popup.hidden = true;
    const list = document.createElement('span');
    list.id = `${id}-list`;
    list.className = 'unified-select-list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', label);
    const empty = document.createElement('span');
    empty.className = 'reagent-search-empty';
    empty.setAttribute('role', 'status');
    empty.textContent = reagent ? '\u0420\u0435\u0430\u0433\u0435\u043d\u0442\u044b \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u044b' : '\u041d\u0438\u0447\u0435\u0433\u043e \u043d\u0435 \u043d\u0430\u0439\u0434\u0435\u043d\u043e';
    empty.hidden = true;
    popup.append(list, empty);
    let options = [], visible = [], active = -1, editing = false;
    let widget;

    function setActive(index, scroll = false) {
        visible[active]?.element.classList.remove('is-active');
        active = index;
        const item = visible[index];
        if (item) {
            item.element.classList.add('is-active');
            input.setAttribute('aria-activedescendant', item.element.id);
            if (scroll) item.element.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        } else input.removeAttribute('aria-activedescendant');
    }
    function position() {
        if (popup.hidden || !input.isConnected) return;
        const rect = input.getBoundingClientRect();
        const below = window.innerHeight - rect.bottom - 8;
        const above = rect.top - 8;
        const upward = below < 160 && above > below;
        popup.style.left = `${rect.left}px`;
        popup.style.width = `${rect.width}px`;
        popup.style.maxHeight = `${Math.max(32, Math.min(310, upward ? above : below))}px`;
        popup.style.top = upward ? 'auto' : `${rect.bottom + 3}px`;
        popup.style.bottom = upward ? `${window.innerHeight - rect.top + 3}px` : 'auto';
    }
    function validate() {
        input.required = select.required;
        input.disabled = select.matches(':disabled');
        input.setAttribute('aria-required', String(select.required));
        const invalid = editing || !select.validity.valid;
        input.setCustomValidity(invalid ? '\u0412\u044b\u0431\u0435\u0440\u0438\u0442\u0435 \u0432\u0430\u0440\u0438\u0430\u043d\u0442 \u0438\u0437 \u0441\u043f\u0438\u0441\u043a\u0430.' : '');
        if (!invalid) input.removeAttribute('aria-invalid');
    }
    function close() {
        setActive(-1);
        popup.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        if (opened === widget) opened = null;
    }
    function sync() {
        editing = false;
        const option = select.selectedOptions[0];
        input.value = option && (option.value || !select.required) ? option.label.trim() : '';
        for (const item of options) item.element.setAttribute('aria-selected', String(item.option.selected));
        validate();
        close();
    }
    function open(query = editing ? input.value : '', highlightFirst = false) {
        if (input.disabled) return;
        if (opened && opened !== widget) opened.sync();
        opened = widget;
        setActive(-1);
        visible = options.filter(item => {
            const matches = matchesSearch(item.search, query);
            item.element.hidden = !matches;
            return matches;
        });
        empty.hidden = visible.length !== 0;
        popup.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        position();
        if (highlightFirst && visible.length) setActive(0);
        else if (!editing) setActive(visible.findIndex(item => item.option.selected), true);
    }
    function refresh() {
        close();
        const placeholder = select.closest('[data-reagent-select]')?.dataset.placeholder;
        const emptyOption = Array.from(select.options).find(option => option.value === '');
        input.placeholder = placeholder || emptyOption?.label || '\u041f\u043e\u0438\u0441\u043a \u043f\u043e \u0441\u043f\u0438\u0441\u043a\u0443\u2026';
        const fragment = document.createDocumentFragment();
        options = Array.from(select.options).filter(option => !option.disabled && !option.hidden
            && !option.closest('optgroup')?.disabled && !option.closest('optgroup')?.hidden
            && (option.value !== '' || !select.required))
            .map((option, index) => {
                const element = document.createElement('span');
                element.id = `${id}-option-${index}`;
                element.className = 'reagent-search-option';
                element.setAttribute('role', 'option');
                const name = document.createElement('span');
                name.textContent = option.label.trim();
                element.append(name);
                const detail = option.dataset.detail || option.closest('optgroup')?.label;
                if (detail) {
                    const small = document.createElement('small');
                    small.textContent = detail;
                    element.append(small);
                }
                fragment.append(element);
                return { element, option, search: `${name.textContent} ${option.value} ${option.dataset.search || ''} ${detail || ''}` };
            });
        visible = options;
        list.replaceChildren(fragment);
        sync();
    }
    function choose(item) {
        if (!item || input.disabled) return;
        const changed = select.selectedIndex !== item.option.index;
        select.selectedIndex = item.option.index;
        sync();
        if (changed) {
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (input.isConnected) input.focus({ preventScroll: true });
    }
    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) {
            event.preventDefault();
            choose(visible.find(item => item.element === option));
        }
    });
    input.addEventListener('click', () => { if (popup.hidden) { input.select(); open(); } });
    input.addEventListener('focus', () => { if (!editing) input.select(); });
    input.addEventListener('input', event => {
        event.stopPropagation();
        editing = true;
        validate();
        open(input.value, true);
    });
    input.addEventListener('change', event => event.stopPropagation());
    input.addEventListener('invalid', () => input.setAttribute('aria-invalid', 'true'));
    select.addEventListener('invalid', event => {
        event.preventDefault();
        validate();
        input.setAttribute('aria-invalid', 'true');
    });
    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            if (popup.hidden) {
                open();
                if (active < 0 && visible.length) setActive(direction > 0 ? 0 : visible.length - 1, true);
            } else if (visible.length) {
                setActive(active < 0 ? (direction > 0 ? 0 : visible.length - 1)
                    : Math.max(0, Math.min(visible.length - 1, active + direction)), true);
            }
        } else if (event.key === 'Enter' && !popup.hidden) {
            event.preventDefault();
            choose(visible[active]);
        } else if (event.key === 'Escape' && (!popup.hidden || editing)) {
            event.preventDefault();
            event.stopPropagation();
            sync();
        } else if (event.key === 'Tab') sync();
    });
    root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) sync(); });
    for (const associated of labels) associated.addEventListener('click', event => {
        if (!root.contains(event.target) && !event.target.closest('input, button, select, a, textarea')) {
            event.preventDefault();
            input.focus();
            open();
        }
    });
    select.addEventListener('change', sync);
    select.addEventListener('input', sync);
    widget = { sync, refresh, position, root };
    widgets.set(select, widget);
    watchProperty(select, 'value', sync);
    watchProperty(select, 'selectedIndex', sync);
    select.hidden = true;
    select.tabIndex = -1;
    root.prepend(input);
    root.append(popup);
    refresh();
    return widget;
}

// Сохраняем прежние экспортируемые функции для совместимости.
export function enhanceReagentSelect(root) {
    const select = root.querySelector('select[data-reagent-value]');
    if (select) return enhanceSelect(select);
}
export function initReagentSelects(scope = document) {
    if (scope.matches?.('select')) enhanceSelect(scope);
    scope.querySelectorAll?.('select').forEach(enhanceSelect);
}

function start() {
    initReagentSelects();
    document.addEventListener('pointerdown', event => {
        if (opened && !opened.root.contains(event.target)) opened.sync();
    }, true);
    document.addEventListener('reset', event => setTimeout(() => {
        for (const control of event.target.elements || []) widgets.get(control)?.sync();
    }, 0));
    window.addEventListener('pageshow', () => document.querySelectorAll('select').forEach(select => widgets.get(select)?.sync()));
    window.addEventListener('resize', () => opened?.position());
    window.addEventListener('scroll', () => opened?.position(), true);
    // Обрабатываем динамические списки, замену вариантов и клонирование строк.
    const observer = new MutationObserver(records => {
        const changed = new Set();
        for (const record of records) {
            const target = record.target.nodeType === 1 ? record.target : record.target.parentElement;
            if (target?.closest('[data-unified-generated]')) continue;
            const select = target?.closest('select');
            if (select && widgets.has(select)) changed.add(select);
            if (target?.matches('fieldset') && record.attributeName === 'disabled') {
                target.querySelectorAll('select').forEach(item => changed.add(item));
            }
            for (const node of record.addedNodes) if (node.nodeType === 1) initReagentSelects(node);
        }
        for (const select of changed) if (select.isConnected) widgets.get(select)?.refresh();
        if (opened && !opened.root.isConnected) opened = null;
    });
    observer.observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true,
        attributeFilter: ['disabled', 'required', 'selected', 'label', 'value', 'hidden', 'data-search', 'data-detail'] });
}
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
}
