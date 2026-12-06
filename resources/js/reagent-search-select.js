// The native select remains the only named control and works without JS.
const initialized = new WeakSet();
let nextId = 0;

export function normalizeSearch(value) {
    return String(value ?? '')
        .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
        .normalize('NFC').toLowerCase().replace(/ё/g, 'е')
        .replace(/[\s_-]+/g, ' ').trim();
}

export function matchesSearch(text, query) {
    const haystack = normalizeSearch(text);
    const compact = haystack.replace(/ /g, '');
    return normalizeSearch(query).split(' ').every(word => haystack.includes(word) || compact.includes(word));
}

export function enhanceReagentSelect(root) {
    if (initialized.has(root)) return;
    const select = root.querySelector('select[data-reagent-value]');
    const label = root.querySelector('label');
    if (!select || !label || select.multiple) return;
    initialized.add(root);

    // New IDs for every instance, including rows cloned from a template.
    let id;
    do { id = `reagent-combobox-${++nextId}`; } while (document.getElementById(id));
    select.id = `${id}-value`;
    const input = document.createElement('input');
    input.id = id;
    input.type = 'search';
    input.placeholder = root.dataset.placeholder || 'Поиск реагента…';
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.required = select.required;
    input.disabled = select.disabled;
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', `${id}-list`);
    input.dataset.reagentInput = '';
    label.htmlFor = id;

    const popup = document.createElement('div');
    popup.className = 'reagent-search-options';
    popup.hidden = true;
    const list = document.createElement('div');
    list.id = `${id}-list`;
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', label.textContent.trim());
    const empty = document.createElement('p');
    empty.className = 'reagent-search-empty';
    empty.setAttribute('role', 'status');
    empty.textContent = 'Реагенты не найдены';
    empty.hidden = true;
    popup.append(list, empty);

    const options = Array.from(select.options).filter(option => option.value && !option.disabled)
        .map((option, index) => {
            const element = document.createElement('div');
            element.id = `${id}-option-${index}`;
            element.className = 'reagent-search-option';
            element.setAttribute('role', 'option');
            element.setAttribute('aria-selected', 'false');
            const name = document.createElement('span');
            name.textContent = option.textContent.trim();
            element.append(name);
            if (option.dataset.detail) {
                const detail = document.createElement('small');
                detail.textContent = option.dataset.detail;
                element.append(detail);
            }
            list.append(element);
            return { element, value: option.value, label: name.textContent,
                search: `${name.textContent} ${option.dataset.search || ''}` };
        });
    let visible = options;
    let active = -1;
    let committed = select.value;
    let editing = false;

    function setActive(index, scroll = false) {
        if (active >= 0 && visible[active]) visible[active].element.classList.remove('is-active');
        active = index;
        const item = visible[index];
        if (item) {
            item.element.classList.add('is-active');
            input.setAttribute('aria-activedescendant', item.element.id);
            if (scroll) item.element.scrollIntoView({ block: 'nearest' });
        } else input.removeAttribute('aria-activedescendant');
    }
    function markSelected() {
        for (const item of options) item.element.setAttribute('aria-selected', String(item.value === select.value));
    }
    function validate() {
        const invalid = !select.value && (input.required || input.value.trim() !== '');
        input.setCustomValidity(invalid ? 'Выбери реагент из списка.' : '');
        if (!invalid) input.removeAttribute('aria-invalid');
    }
    function close() {
        setActive(-1);
        popup.hidden = true;
        input.setAttribute('aria-expanded', 'false');
    }
    function open(query = editing ? input.value : '', highlightFirst = false) {
        setActive(-1);
        visible = options.filter(item => {
            const matches = matchesSearch(item.search, query);
            item.element.hidden = !matches;
            return matches;
        });
        empty.hidden = visible.length !== 0;
        popup.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        if (highlightFirst && visible.length) setActive(0);
        else if (!editing) setActive(visible.findIndex(item => item.value === select.value), true);
    }
    function sync() {
        committed = select.value;
        editing = false;
        input.value = options.find(item => item.value === committed)?.label || '';
        markSelected();
        validate();
        close();
    }
    function choose(item) {
        if (!item) return;
        select.value = item.value;
        sync();
        select.dispatchEvent(new Event('input', { bubbles: true }));
        select.dispatchEvent(new Event('change', { bubbles: true }));
        input.focus();
        close();
    }

    // Keep focus on the combobox while clicking options; delegate click handling.
    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(visible.find(item => item.element === option));
    });
    input.addEventListener('click', () => { if (popup.hidden) open(); });
    input.addEventListener('input', () => {
        editing = true;
        select.value = '';
        markSelected();
        validate();
        open(input.value, true);
    });
    input.addEventListener('invalid', () => input.setAttribute('aria-invalid', 'true'));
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
            select.value = committed;
            sync();
        } else if (event.key === 'Tab') close();
    });
    root.addEventListener('focusout', event => {
        if (!root.contains(event.relatedTarget)) close();
    });
    select.addEventListener('change', sync);
    // Reset restores the browser's default selection. Defer until reset completes.
    if (select.form) select.form.addEventListener('reset', () => queueMicrotask(() => {
        if (root.isConnected) sync();
    }));

    select.required = false;
    select.hidden = true;
    select.tabIndex = -1;
    select.before(input);
    root.append(popup);
    sync();
}

export function initReagentSelects(scope = document) {
    if (scope.matches?.('[data-reagent-select]')) enhanceReagentSelect(scope);
    scope.querySelectorAll?.('[data-reagent-select]').forEach(enhanceReagentSelect);
}

function start() {
    initReagentSelects();
    // Covers new mixture rows without attaching another global handler per row.
    const observer = new MutationObserver(records => {
        for (const record of records) for (const node of record.addedNodes) {
            if (node.nodeType === 1) initReagentSelects(node);
        }
    });
    observer.observe(document.body, { childList: true, subtree: true });
}
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();
}
