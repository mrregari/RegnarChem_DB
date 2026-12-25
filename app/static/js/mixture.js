(() => {
  const list = document.getElementById('target-list');
  const add = document.getElementById('add-target');
  if (!list || !add) return;
  const limit = 20;
  const options = list.querySelector('.target-row select')?.innerHTML || '<option value="">Выберите вещество</option>';
  function updateButtons() {
    const rows = [...list.querySelectorAll('.target-row')];
    rows.forEach((row) => {
      const button = row.querySelector('.remove-target');
      button.disabled = rows.length <= 1;
    });
    add.disabled = rows.length >= limit;
  }
  add.addEventListener('click', () => {
    if (list.querySelectorAll('.target-row').length >= limit) return;
    const row = document.createElement('div');
    row.className = 'target-row';
    const nameLabel = document.createElement('label');
    nameLabel.textContent = 'Вещество';
    const select = document.createElement('select');
    select.name = 'reagent_id';
    select.required = true;
    select.innerHTML = options;
    nameLabel.append(select);
    const ratioLabel = document.createElement('label');
    ratioLabel.textContent = 'Пропорция';
    const ratio = document.createElement('input');
    ratio.name = 'ratio';
    ratio.type = 'number';
    ratio.min = '0.0001';
    ratio.max = '100000';
    ratio.step = '0.0001';
    ratio.value = '1';
    ratio.required = true;
    ratioLabel.append(ratio);
    const remove = document.createElement('button');
    remove.type = 'button';
    remove.className = 'remove-target';
    remove.setAttribute('aria-label', 'Удалить вещество');
    remove.textContent = '×';
    row.append(nameLabel, ratioLabel, remove);
    list.append(row);
    updateButtons();
  });
  list.addEventListener('click', (event) => {
    const button = event.target.closest('.remove-target');
    if (button && !button.disabled) {
      button.closest('.target-row')?.remove();
      updateButtons();
    }
  });
  updateButtons();
})();
