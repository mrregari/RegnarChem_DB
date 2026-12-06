
(() => {
    const form = document.getElementById('reagent-filter-form');
    const grid = document.querySelector('.grid');
    const pagination = document.getElementById('reagent-pagination');
    const status = document.getElementById('reagent-load-status');
    const total = document.getElementById('reagent-total');

    if (!form || !grid || !pagination) return;

    let requestId = 0;

    async function filterCatalog(url, addHistory = true) {
        const currentRequest = ++requestId;
        // Инвалидируем незавершённую подгрузку старой выдачи до начала нового поиска.
        document.dispatchEvent(new Event('reagent:filters-loading'));

        if (status) {
            status.textContent = 'Обновляю каталог…';
        }

        try {
            const nextUrl = new URL(url, window.location.href);

            nextUrl.protocol = window.location.protocol;
            nextUrl.host = window.location.host;

            const response = await fetch(nextUrl.toString(), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            // Контроллер пока возвращает обычную страницу Blade.
            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');

            // Если пользователь успел отправить другой запрос,
            // не применяем устаревший ответ.
            if (currentRequest !== requestId) return;

            const newGrid = doc.querySelector('.grid');
            const newPagination = doc.getElementById('reagent-pagination');
            const newTotal = doc.getElementById('reagent-total');

            if (!newGrid || !newPagination) {
                throw new Error('Не удалось найти результаты каталога');
            }

            // Сохраняем выбранные реагенты при обновлении результатов.
            const selectedIds = new Set(
                [...grid.querySelectorAll('.reagent-pick-input:checked')]
                    .map(input => input.value)
            );

            grid.innerHTML = newGrid.innerHTML;
            pagination.innerHTML = newPagination.innerHTML;

            grid.querySelectorAll('.reagent-pick-input').forEach(input => {
                input.checked = selectedIds.has(input.value);
            });

            if (newTotal && total) {
                total.textContent = newTotal.textContent;
            }

            if (status) {
                status.textContent =
                    'Прокрути вниз — каталог подгрузит следующую страницу.';
            }

            if (addHistory) {
                history.pushState({}, '', url);
            }

            // Сообщаем скрипту бесконечной прокрутки,
            // что результаты поиска изменились.
            document.dispatchEvent(new Event('reagent:filters-updated'));

        } catch (error) {
            if (currentRequest !== requestId) return;
            document.dispatchEvent(new Event('reagent:filters-failed'));
            console.error('Ошибка обновления каталога:', error);

            if (status) {
                status.textContent =
                    'Не удалось обновить каталог. Попробуй ещё раз.';
            }
        }
    }

    // Поиск и фильтрация
    form.addEventListener('submit', event => {
        event.preventDefault();

        const params = new URLSearchParams(new FormData(form));
        const url = form.action + '?' + params.toString();

        filterCatalog(url);
    });

    // Сброс фильтров
    const resetLink = form.querySelector('a.button-outline');

    resetLink?.addEventListener('click', event => {
        event.preventDefault();

        syncFields(new URLSearchParams());

        form.requestSubmit();
    });

    function syncFields(params) {
        const defaults = { sort: 'priority', direction: 'asc' };
        for (const field of form.elements) {
            if (!field.name) continue;
            if (field.type === 'checkbox') {
                field.checked = params.get(field.name) === '1';
            } else {
                field.value = params.get(field.name) || defaults[field.name] || '';
            }
        }
        // Clear generic native-select search inputs so hidden options do not
        // remain filtered after navigation or a reset.
        form.querySelectorAll('.select-search-input').forEach(input => {
            input.value = '';
            input.dispatchEvent(new Event('input'));
        });
    }

    // Кнопки «Назад» и «Вперёд» браузера
    window.addEventListener('popstate', () => {
        syncFields(new URL(location.href).searchParams);
        filterCatalog(location.href, false);
    });
})();
