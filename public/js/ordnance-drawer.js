/* Изолированный модуль выдвижной карточки реагента для раздела Ordnance. */
(() => {
  'use strict';
  const drawer = document.getElementById('ord-reagent-drawer');
  const overlay = document.getElementById('ord-reagent-overlay');
  const app = document.getElementById('ord-app');
  if (!drawer || !overlay || !app) return;

  const body = document.getElementById('ord-reagent-body');
  const full = document.getElementById('ord-reagent-full');
  let requestId = 0;

  function close() {
    requestId++;
    drawer.classList.remove('is-open');
    overlay.hidden = true;
    drawer.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('drawer-open');
  }

  async function open(url) {
    const current = ++requestId;
    full.href = url + (url.includes('?') ? '&' : '?') + 'ordnance_panel=1';
    body.textContent = 'Загрузка карточки…';
    drawer.classList.add('is-open');
    overlay.hidden = false;
    drawer.setAttribute('aria-hidden', 'false');
    document.body.classList.add('drawer-open');

    try {
      const target = new URL(url, window.location.href);
      target.searchParams.set('panel', '1');
      target.searchParams.set('ordnance_panel', '1');
      const response = await fetch(target, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
      });
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const html = await response.text();
      if (current === requestId) {
        body.innerHTML = html;
        drawer.scrollTop = 0;
        body.scrollTop = 0;
      }
    } catch (error) {
      if (current === requestId) {
        body.textContent = 'Не удалось загрузить карточку. ';
        const link = document.createElement('a');
        link.href = url;
        link.textContent = 'Открыть отдельно';
        body.append(link);
      }
    }
  }

  document.getElementById('ord-reagent-close')?.addEventListener('click', close);
  overlay.addEventListener('click', close);
  document.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
  document.addEventListener('click', event => {
    const card = event.target.closest('[data-ord-reagent]');
    if (!card) return;
    const meta = window.__ordReagentMeta?.[card.dataset.ordReagent];
    if (!meta?.id) return;
    open(app.dataset.detailTemplate.replace('REAGENT_ID', encodeURIComponent(meta.id)));
  });
})();
