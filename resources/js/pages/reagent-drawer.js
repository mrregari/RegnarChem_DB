// Боковая панель реагента на странице каталога реагентов.
(function () {
    const drawer = document.getElementById('reagent-drawer'),
        overlay = document.getElementById('reagent-drawer-overlay');
    const body = document.getElementById('reagent-drawer-body'),
        full = document.getElementById('reagent-drawer-full');
    let token = 0;
    function close() {
        drawer.classList.remove('is-open');
        overlay.hidden = true;
        drawer.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('drawer-open');
    }
    async function open(href) {
        const my = ++token;
        full.href = href;
        body.innerHTML = '<p class="muted">Загрузка…</p>';
        drawer.classList.add('is-open');
        overlay.hidden = false;
        drawer.setAttribute('aria-hidden', 'false');
        document.body.classList.add('drawer-open');
        try {
            const url = new URL(href, location.href);
            url.searchParams.set('panel', '1');
            const res = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const html = await res.text();
            if (my === token) {
                body.innerHTML = html;
                drawer.scrollTop = 0;
                body.scrollTop = 0;
            }
        } catch (e) {
            if (my === token)
                body.innerHTML =
                    '<p class="muted">Не удалось загрузить карточку. <a href="' +
                    href +
                    '">Открыть на отдельной странице</a></p>';
        }
    }
    document.addEventListener('click', function (e) {
        const card = e.target.closest('.reagent-card');
        if (!card || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return; // ctrl/средняя кнопка — новая вкладка как обычно
        if (e.target.closest('.reagent-pick, input, button, select, textarea, label')) return; // выбор реагента не открывает панель
        const link = card.querySelector('.reagent-card-link');
        if (!link) return;
        e.preventDefault();
        open(link.href);
    });
    document.getElementById('reagent-drawer-close').addEventListener('click', close);
    overlay.addEventListener('click', close);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') close();
    });
})();
