import './select-search.js';


document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-reagent-select]').forEach((root) => {
        const input = root.querySelector('[data-reagent-input]');
        const hidden = root.querySelector('[data-reagent-value]');
        const list = root.querySelector('[role="listbox"]');
        const options = Array.from(root.querySelectorAll('[data-reagent-option]'));
        const empty = root.querySelector('[data-reagent-empty]');
        const form = root.closest('form');

        if (!input || !hidden || !list) return;

        let visibleOptions = [];
        let activeIndex = -1;
        let selectedValue = hidden.value;
        let selectedLabel = input.value;

        const setActive = (index) => {
            visibleOptions.forEach((option, i) => {
                const active = i === index;
                option.classList.toggle('is-active', active);
                option.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            activeIndex = index;
            const active = visibleOptions[index];
            if (active) {
                input.setAttribute('aria-activedescendant', active.id || '');
                active.scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };

        const close = () => {
            list.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            setActive(-1);
        };

        const open = (query = '') => {
            const term = query.trim().toLocaleLowerCase();
            visibleOptions = options.filter((option) => {
                const matches = (option.dataset.search || '').includes(term);
                option.hidden = !matches;
                return matches;
            });
            if (empty) empty.hidden = visibleOptions.length !== 0;
            list.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            setActive(-1);
        };

        const choose = (option) => {
            hidden.value = option.dataset.value || '';
            input.value = option.querySelector('span')?.textContent?.trim() || '';
            selectedValue = hidden.value;
            selectedLabel = input.value;
            input.setCustomValidity('');
            close();
        };

        options.forEach((option, index) => {
            option.id = `${root.id || 'reagent-select'}-option-${index}`;
            option.addEventListener('click', () => choose(option));
        });

        input.addEventListener('input', () => {
            hidden.value = '';
            selectedValue = '';
            selectedLabel = '';
            if (input.value.trim()) open(input.value);
            else close();
        });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (list.hidden) open(input.value);
                if (visibleOptions.length) setActive(Math.min(activeIndex + 1, visibleOptions.length - 1));
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (list.hidden) open(input.value);
                if (visibleOptions.length) setActive(Math.max(activeIndex - 1, 0));
            } else if (event.key === 'Enter' && !list.hidden && activeIndex >= 0) {
                event.preventDefault();
                choose(visibleOptions[activeIndex]);
            } else if (event.key === 'Escape') {
                close();
                input.value = selectedLabel;
                hidden.value = selectedValue;
            }
        });

        if (form) {
            form.addEventListener('submit', (event) => {
                if (!hidden.value) {
                    event.preventDefault();
                    input.setCustomValidity('Выбери реагент из списка.');
                    input.reportValidity();
                    input.focus();
                } else input.setCustomValidity('');
            });
        }

        document.addEventListener('click', (event) => {
            if (!root.contains(event.target)) close();
        });
    });
});
