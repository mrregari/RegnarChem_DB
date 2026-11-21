/* Планировщик синтеза (раздел «Взрывное дело»): расчёт материалов без перезагрузки страницы.
   Вынесен из ordnance.js, чтобы файл расчёта оставался чистым и запускался в Node-тестах. */
(() => {
    const form = document.getElementById('ordnance-form');
    const results = document.getElementById('ordnance-results');

    if (!form || !results) return;

    let requestId = 0;

    async function calculate(url, updateHistory = true) {
        const currentRequest = ++requestId;

        results.innerHTML = '<p class="muted">Рассчитываю материалы…</p>';

        try {
            const response = await fetch(url, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                credentials: 'same-origin'
            });

            if (!response.ok) {
                throw new Error('HTTP ' + response.status);
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const newResults = doc.getElementById('ordnance-results');

            if (!newResults) {
                throw new Error('Не найден блок результатов расчёта');
            }

            // Не применяем ответ от предыдущего запроса
            if (currentRequest !== requestId) return;

            results.innerHTML = newResults.innerHTML;

            if (updateHistory) {
                history.pushState({}, '', url);
            }

        } catch (error) {
            console.error('Ошибка расчёта взрывчатки:', error);

            if (currentRequest === requestId) {
                results.innerHTML =
                    '<div class="panel">Не удалось выполнить расчёт. Попробуй ещё раз.</div>';
            }
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();

        const params = new URLSearchParams(new FormData(form));
        calculate(form.action + '?' + params.toString());
    });
    form.addEventListener('change', event => {
        if (
            event.target.matches('[name="reagent"]') ||
            event.target.matches('[name="amount"]')
        ) {
            const params = new URLSearchParams(new FormData(form));
            calculate(form.action + '?' + params.toString());
        }
    });
    window.addEventListener('popstate', () => {
        const params = new URL(location.href).searchParams;

        const reagent = form.querySelector('[name="reagent"]');
        const amount = form.querySelector('[name="amount"]');

        if (reagent) reagent.value = params.get('reagent') || '';
        if (amount) amount.value = params.get('amount') || '1';

        calculate(location.href, false);
    });
})();
