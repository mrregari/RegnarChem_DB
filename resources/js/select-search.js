/**
 * Adds a compact text filter to native select controls without replacing the
 * native control. Selection, form submission and keyboard accessibility remain
 * owned by the browser.
 */
(() => {
    function enhance(select) {
        if (!(select instanceof HTMLSelectElement) || select.multiple || select.dataset.searchEnhanced === '1') return;
        if (select.closest('[data-no-select-search]')) return;
        select.dataset.searchEnhanced = '1';
        const field = document.createElement('input');
        field.type = 'search';
        field.className = 'select-search-input';
        field.autocomplete = 'off';
        field.spellcheck = false;
        field.placeholder = 'Поиск по списку…';
        field.setAttribute('aria-label', `Поиск вариантов: ${select.getAttribute('aria-label') || select.name || 'список'}`);
        field.addEventListener('input', () => {
            const query = field.value.trim().toLocaleLowerCase('ru');
            for (const option of select.options) {
                const isPlaceholder = option.value === '';
                const matches = !query || option.textContent.toLocaleLowerCase('ru').includes(query);
                option.hidden = !isPlaceholder && !matches && !option.selected;
            }
        });
        select.parentNode.insertBefore(field, select);
    }

    function init() {
        document.querySelectorAll('select').forEach(enhance);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, { once: true });
    else init();
})();
