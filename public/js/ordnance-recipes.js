/* Модуль сохранения и обновления пользовательских рецептов Ordnance. */
(() => {
  'use strict';
  const app = document.getElementById('ord-app');
  const dialog = document.getElementById('ord-recipe-dialog');
  if (!app || !dialog) return;

  const form = document.getElementById('ord-recipe-save-form');
  const status = document.getElementById('ord-recipe-save-status');
  const submit = form?.querySelector('[type="submit"]');
  let currentMix = null;

  function open(payload) {
    currentMix = payload;
    status.textContent = '';
    form.querySelector('[name="title"]').value = app.dataset.recipeTitle || '';
    form.querySelector('[name="description"]').value = app.dataset.recipeDescription || '';
    form.querySelector('[name="visibility"]').value = app.dataset.recipeVisibility || 'public';
    submit.textContent = app.dataset.updateUrl ? 'Сохранить изменения' : 'Сохранить рецепт';
    dialog.showModal();
  }

  document.addEventListener('ordnance:save', event => open(event.detail));
  dialog.querySelectorAll('[data-recipe-dialog-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
  dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (!currentMix) return;

    const data = new FormData(form);
    const requestBody = {
      title: String(data.get('title') || '').trim(),
      description: String(data.get('description') || '').trim(),
      visibility: String(data.get('visibility') || 'public'),
      payload: currentMix,
    };
    const updating = !!app.dataset.updateUrl;
    submit.disabled = true;
    status.textContent = 'Сохраняю…';

    try {
      const response = await fetch(updating ? app.dataset.updateUrl : app.dataset.saveUrl, {
        method: updating ? 'PUT' : 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
        },
        body: JSON.stringify(requestBody),
      });
      const result = await response.json();
      if (!response.ok) {
        const messages = result.errors ? Object.values(result.errors).flat() : [result.message || 'Не удалось сохранить рецепт.'];
        throw new Error(messages.join(' '));
      }
      status.textContent = 'Сохранено. Открываю каталог…';
      window.location.href = result.url || (app.dataset.recipesUrl + '?scope=mine');
    } catch (error) {
      status.textContent = error.message;
    } finally {
      submit.disabled = false;
    }
  });
})();
