/* Интерфейс раздела «Взрывное дело». Расчёты и подбор: ordnance.js (OrdCalc). */
(function () {
  'use strict';
  const C = window.OrdCalc;
  const app = document.getElementById('ord-app');
  if (!app || !C) return;

  const CASING_RU = {
    RMCM40GrenadeCasing: 'Граната M40', RMCM15GrenadeCasing: 'Граната M15', RMCM20MineCasing: 'Мина M20',
    RMCC4PlasticCasing: 'Пластид C4', RMC88mmRocketWarhead: 'Боеголовка ракеты 88 мм',
    RMC80mmMortarWarhead: 'Боеголовка миномёта 80 мм', RMC80mmMortarCameraWarhead: 'Камера-боеголовка миномёта 80 мм',
    RMCCasingBase: 'Базовый корпус (1000 ед.)',
  };
  const ROLE_RU = {
    mass: 'Массовый', assault: 'Штурмовой', max: 'Максимум без октогена', hot: 'Полное пламя', denial: 'Зона отказа',
    breach: 'Пролом', radius: 'Дальность', damage: 'Урон', shrapnel: 'Осколки', cheap: 'Почти макс. радиус', he: 'ОФ-снаряд',
  };
  const STATE_RU = { alive: 'жив', crit: 'крит', dead: 'мёртв' };
  const OP_RU = { any: 'не важно', min: 'не меньше', max: 'не больше', eq: 'точно' };

  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = (n, d = 1) => (Math.round(n * Math.pow(10, d)) / Math.pow(10, d)).toString().replace('.', ',');
  const $ = (sel, root) => (root || app).querySelector(sel);
  const cap = t => t.charAt(0).toUpperCase() + t.slice(1);

  let D = null;
  const blankSpec = () => ({
    power: { op: 'any', value: 100 }, falloff: { op: 'any', value: 60 }, blast: { op: 'any', value: 6 },
    epicenter: { op: 'any', value: 200 }, shards: { op: 'any', value: 10 },
    fire: { mode: 'any' }, fireI: { op: 'min', value: 30 }, fireR: { op: 'min', value: 4 }, fireD: { op: 'min', value: 30 }, shape: 'any',
    knock: { op: 'any', value: 4, seconds: 2, target: 'CMXenoWarrior' }, wall: { op: 'any', value: 3, structure: 'WallXenoResin' },
  });
  const S = { craft: { n: 10, what: 'all' }, casing: null, damp: false, mix: {}, target: null, dist: 2, secIn: 3, secAfter: 5,
    goal: { spec: blankSpec(), enabled: { power: false, falloff: false, blast: false, epicenter: false, shards: false, fire: false, knock: false, wall: false }, strictFalloff: false, kills: [], obj: { kind: 'effort' }, maxSteps: null, exclude: new Set(), result: null, compare: null, busy: false },
    sx: null, sy: null, sz: null, mode: 'fill', fixed: 0, hm: 'power', cm: 'power', view: '3d', yaw: 0.7, pitch: 0.75, zoom: 1, addQuery: '', catalogQuery: '', catalogOpen: new Set(), addFocused: false, pin: null };

  // ─────────── русские названия (словарь с сервера; код реагента никогда не показывается) ───────────
  const pretty = id => String(id).replace(/^(RMC|CM|Xeno)+/, '').replace(/([a-zа-я0-9])([A-ZА-Я])/g, '$1 $2').trim() || String(id);
  const name = id => (D.names && D.names[id]) || pretty(id);
  const tName = id => (D.targetNames && D.targetNames[id]) || (D.targets.find(t => t.id === id) || {}).name || pretty(id);
  const sName = id => (D.structureNames && D.structureNames[id]) || pretty(id);
  const casing = () => D.casings[S.casing];
  const used = () => Object.values(S.mix).reduce((a, b) => a + b, 0);
  const stats = mix => C.stats(D, mix || S.mix, casing(), S.damp);
  const effortOf = mix => Object.keys(mix).reduce((a, k) => a + mix[k] * ((D.reagents[k] || {}).effort || 0), 0);
  const cardOpts = () => ({ knockSeconds: S.goal.spec.knock.seconds, knockTarget: S.goal.spec.knock.target, wall: S.goal.spec.wall.structure, structureNames: D.structureNames || {} });

  // ─────────── загрузка ───────────
  fetch(app.dataset.src, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(data => { D = data; window.__ordReagentMeta = D.reagentMeta || {}; init(); })
    .catch(e => { app.innerHTML = '<p class="muted">Не удалось загрузить данные калькулятора: ' + esc(e.message) + '</p>'; });

  function init() {
    const fillable = C.fillableCasings(D);
    S.casing = fillable.includes('RMCM15GrenadeCasing') ? 'RMCM15GrenadeCasing' : fillable[0];
    S.target = D.targets[0] && D.targets[0].id;
    const ids = Object.keys(D.reagents);
    S.sx = ids.includes('RMCANFO') ? 'RMCANFO' : ids[0];
    S.sy = ids.includes('RMCCyclonite') ? 'RMCCyclonite' : ids[1];
    S.sz = ids.includes('RMCPhoron') ? 'RMCPhoron' : ids[2];
    S.mix = { RMCANFO: 100, RMCCyclonite: 80 };
    const initialRecipe = readInitialRecipe();
    if (initialRecipe && D.casings[initialRecipe.casing] && initialRecipe.mix && typeof initialRecipe.mix === 'object') {
      S.casing = initialRecipe.casing;
      S.damp = !!initialRecipe.damp;
      S.mix = Object.fromEntries(Object.entries(initialRecipe.mix).filter(([id, amount]) => D.reagents[id] && Number.isFinite(Number(amount)) && Number(amount) > 0).map(([id, amount]) => [id, Number(amount)]));
    }
    clampMix();
    layout(fillable);
    $('#ord-loading')?.remove();
    bind();
    bindGoal();
    bindSurfaceMouse();
    renderAll();
  }

  function readInitialRecipe() {
    const encoded = app.dataset.initialRecipe;
    if (!encoded) return null;
    try {
      const bytes = Uint8Array.from(atob(encoded), char => char.charCodeAt(0));
      return JSON.parse(new TextDecoder().decode(bytes));
    } catch (error) { console.warn('Не удалось прочитать сохранённый рецепт', error); return null; }
  }

  function layout(fillable) {
    const opt = (list, cur, label) => list.map(k => `<option value="${esc(k)}"${k === cur ? ' selected' : ''}>${esc(label(k))}</option>`).join('');
    const ids = Object.keys(D.reagents).sort((a, b) => name(a).localeCompare(name(b), 'ru'));
    const metrics = Object.keys(C.METRICS);

    $('#ord-goal-content').innerHTML = `
      <p class="muted">Задайте нужные характеристики (число, «не меньше», «не больше» или «точно»), и система найдёт смесь для выбранного корпуса. Сначала предлагается самая дешёвая, и только если так эффект не получить, более сложный крафт.</p>
      <div id="goal-presets" class="ord-chips"></div>
      <div id="goal-tiles" class="goal-tiles"></div>
      <div id="goal-kills"></div>
      <div class="ord-controls" id="goal-controls"></div>
      <div id="goal-result"></div>`;

    $('#ord-builder-content').innerHTML = `
      <div class="ord-controls">
        <label>Корпус<select id="ord-casing">${opt(fillable, S.casing, k => CASING_RU[k] || pretty(k))}</select></label>
        <label class="ord-check"><input type="checkbox" id="ord-damp"> Гаситель (спад ×2)</label>
        <div class="ord-add-wrap"><label for="ord-add-search">Добавить реагент<input type="search" id="ord-add-search" autocomplete="off" placeholder="Поиск по названию…"></label><div id="ord-add-results" class="ord-add-results" role="listbox" aria-label="Результаты поиска реагентов" hidden></div></div>
        <button type="button" class="button button-outline button-small" id="ord-reset">Очистить</button>
        ${app.dataset.saveUrl ? `<button type="button" class="button button-small" id="ord-save-recipe">${app.dataset.updateUrl ? 'Обновить рецепт' : 'Сохранить рецепт'}</button>` : `<a class="button button-outline button-small" href="${esc(app.dataset.loginUrl)}">Войти для сохранения</a>`}
      </div>
      <div id="ord-vol" class="ord-vol"></div>
      <div id="ord-mix" class="ord-mix"></div>
      <div id="ord-stats" class="ord-stats"></div>
      <div id="ord-warn" class="muted"></div>
      <details class="ord-catalog"><summary>Каталог реагентов — все ${Object.keys(D.reagents).length}</summary><div class="ord-catalog-body"><label>Поиск в каталоге<input type="search" id="ord-reagent-filter" placeholder="Название или код реагента…" autocomplete="off"></label><div id="ord-expanded-totals" class="ord-expanded-totals"></div><div id="ord-reagent-catalog" class="ord-reagent-catalog"></div></div></details>`;

    $('#ord-outcome-content').innerHTML = `
      <h3>Симуляция на местности</h3>
      <canvas id="ord-sim" class="ord-canvas ord-sim" width="420" height="420"></canvas>
      <div id="ord-sim-info" class="muted ord-note">Наведите курсор на клетку: покажу расстояние, урон взрыва и огня.</div>
      <div id="ord-sim-legend" class="ord-legend"></div>
      <div class="ord-controls">
        <div><label style="display:flex;align-items:center">Цель</label><select id="ord-target">${opt(D.targets.map(t => t.id), S.target, tName)}</select></div>
        <div><label style="display:flex;align-items:center">Дистанция: <b id="ord-dist-v"></b> кл.</label><input type="range" id="ord-dist" min="0" max="20" step="0.5" value="${S.dist}"></div>
        <div><label style="display:flex;align-items:center">В огне: <b id="ord-in-v"></b> с</label><input type="range" id="ord-in" min="0" max="30" step="1" value="${S.secIn}"></div>
        <div><label style="display:flex;align-items:center">Горит после: <b id="ord-after-v"></b> с</label><input type="range" id="ord-after" min="0" max="30" step="1" value="${S.secAfter}"></div>
      </div>
      <div id="ord-outcome" class="ord-stats"></div>
      <canvas id="ord-chart" class="ord-canvas" height="220"></canvas>`;

    $('#ord-craft-content').innerHTML = `
      <p class="muted">Сколько реагентов и реакций нужно на партию гранат с составом из сборщика. Общие промежуточные реагенты считаются один раз, лишнее показано отдельно.</p>
      <div class="ord-controls">
        <label>Количество гранат<input type="number" id="craft-n" min="1" max="9999" step="1" value="10"></label>
        <label>Что изготовить<select id="craft-what"></select></label>
      </div>
      <div id="craft-out"></div>`;

    $('#ord-surface-content').innerHTML = `
      <p class="muted ord-help">Каждая точка — состав из трёх выбранных реагентов. Высота показывает выбранную характеристику, цвет — вторую. Нажмите на поверхность, чтобы посмотреть состав и загрузить его в сборщик.</p>
      <div class="ord-controls">
        <label>По горизонтали<select id="sx">${opt(ids, S.sx, name)}</select></label>
        <label>По вертикали<select id="sy">${opt(ids, S.sy, name)}</select></label>
        <label>Третий реагент<select id="sz">${opt(ids, S.sz, name)}</select></label>
        <label>Как задан<select id="smode"><option value="fill">Заполняет остаток</option><option value="fixed">Фиксированное количество</option></select></label>
        <label id="sfixed-wrap" hidden>Количество: <b id="sfixed-v"></b><input type="range" id="sfixed" min="0" max="${casing().vol}" step="1" value="0"></label>
        <label>Высота по<select id="shm">${opt(metrics, S.hm, k => C.METRICS[k].label)}</select></label>
        <label>Цвет по<select id="scm">${opt(metrics, S.cm, k => C.METRICS[k].label)}</select></label>
        <label>Вид<select id="sview"><option value="3d">3D-поверхность</option><option value="2d">2D-карта</option></select></label>
        <div class="ord-zoom-controls"><button type="button" class="button button-outline button-small" data-surface-zoom="out" aria-label="Отдалить">−</button><button type="button" class="button button-outline button-small" data-surface-zoom="reset">Сброс масштаба</button><button type="button" class="button button-outline button-small" data-surface-zoom="in" aria-label="Приблизить">+</button><span id="ord-zoom-value">100%</span></div>
      </div>
      <canvas id="ord-surf" class="ord-canvas ord-surf" height="380"></canvas>
      <div id="ord-pin" class="ord-stats"></div>
      <p class="muted">3D: тяните мышью для вращения, колёсико — масштаб. 2D: колёсико — масштаб. Клик по точке закрепляет состав. Масштаб можно сбросить кнопкой.</p>`;
  }

  // ─────────── состояние ───────────
  function clampMix() {
    let free = casing().vol;
    for (const id of Object.keys(S.mix)) {
      S.mix[id] = Math.max(0, Math.min(S.mix[id], free));
      free -= S.mix[id];
      if (S.mix[id] <= 0) delete S.mix[id];
    }
  }
  const resetGoalResult = () => { S.goal.result = null; S.goal.compare = null; };

  function bind() {
    $('#ord-casing').onchange = e => { S.casing = e.target.value; clampMix(); resetGoalResult(); $('#sfixed').max = casing().vol; renderAll(); };
    $('#ord-damp').onchange = e => { S.damp = e.target.checked; resetGoalResult(); renderAll(); };
    $('#ord-reset').onclick = () => { S.mix = {}; S.pin = null; renderAll(); };
    $('#ord-save-recipe')?.addEventListener('click', () => document.dispatchEvent(new CustomEvent('ordnance:save', { detail: { casing: S.casing, damp: S.damp, mix: Object.assign({}, S.mix) } })));
    $('#ord-add-search').oninput = e => { S.addQuery = e.target.value; renderAddResults(); };
    $('#ord-add-search').onfocus = () => { S.addFocused = true; renderAddResults(); };
    $('#ord-add-search').onblur = () => window.setTimeout(() => { S.addFocused = false; renderAddResults(); }, 140);
    $('#ord-reagent-filter').oninput = e => { S.catalogQuery = e.target.value; renderReagentCatalog(); };
    $('#ord-target').onchange = e => { S.target = e.target.value; renderOutcome(); };
    for (const [id, key] of [['ord-dist', 'dist'], ['ord-in', 'secIn'], ['ord-after', 'secAfter']]) {
      $('#' + id).oninput = e => { S[key] = parseFloat(e.target.value); renderOutcome(); };
    }
    for (const [id, key] of [['sx', 'sx'], ['sy', 'sy'], ['sz', 'sz'], ['shm', 'hm'], ['scm', 'cm'], ['sview', 'view'], ['smode', 'mode']]) {
      $('#' + id).onchange = e => { S[key] = e.target.value; S.pin = null; renderSurface(); };
    }
    $('#sfixed').oninput = e => { S.fixed = parseFloat(e.target.value); renderSurface(); };
    app.addEventListener('input', e => {
      const row = e.target.closest('[data-mix]');
      if (!row) return;
      const id = row.dataset.mix, free = casing().vol - (used() - (S.mix[id] || 0));
      S.mix[id] = Math.max(0, Math.min(parseFloat(e.target.value) || 0, free));
      renderStatsOnly();
    });
    app.addEventListener('click', e => {
      const rm = e.target.closest('[data-remove]');
      if (rm) { delete S.mix[rm.dataset.remove]; renderAll(); return; }
      const add = e.target.closest('[data-add-reagent]');
      if (add) { trackPopularity(add.dataset.addReagent, 'selection'); addMix(add.dataset.addReagent); S.addQuery = ''; S.addFocused = false; $('#ord-add-search').value = ''; renderAll(); return; }
      const reagentCard = e.target.closest('[data-ord-reagent]');
      if (reagentCard) trackPopularity(reagentCard.dataset.ordReagent, 'click');
      const zoom = e.target.closest('[data-surface-zoom]');
      if (zoom) { S.zoom = zoom.dataset.surfaceZoom === 'reset' ? 1 : C.clamp(S.zoom * (zoom.dataset.surfaceZoom === 'in' ? 1.2 : 1 / 1.2), 0.5, 3); drawSurface(); updateZoomLabel(); return; }
      const rec = e.target.closest('[data-recipe]');
      if (rec) { S.mix = Object.assign({}, D.recipes[+rec.dataset.recipe].mix); clampMix(); renderAll(); }
    });
    window.addEventListener('resize', () => { renderChart(); renderSim(); drawSurface(); });
    $('#ord-surf').addEventListener('wheel', e => { e.preventDefault(); S.zoom = C.clamp(S.zoom * (e.deltaY < 0 ? 1.12 : 1 / 1.12), 0.5, 3); drawSurface(); updateZoomLabel(); }, { passive: false });
    app.querySelectorAll('details.ord-panel').forEach(panel => panel.addEventListener('toggle', () => { if (panel.open && panel.id === 'ord-surface-panel') { drawSurface(); renderPin(); } }));
    $('#craft-n').oninput = e => { S.craft.n = Math.max(1, Math.min(9999, parseInt(e.target.value, 10) || 1)); renderCraft(true); };
    $('#craft-what').onchange = e => { S.craft.what = e.target.value; renderCraft(true); };
  }

  function addMix(id) { if (!id || !(id in D.reagents)) return; const current=S.mix[id]||0; S.mix[id]=Math.min(current+10, casing().vol-used()+current); clampMix(); renderAll(); }

  function popularityOf(id) { return (D.popularity && D.popularity[id]) || { clicks: 0, selections: 0, adminPriority: 0 }; }
  function comparePopularity(a, b) {
    const pa = popularityOf(a), pb = popularityOf(b);
    return (pb.adminPriority - pa.adminPriority) || (pb.selections - pa.selections) || (pb.clicks - pa.clicks) || name(a).localeCompare(name(b), 'ru');
  }
  function trackPopularity(id, action) {
    if (!id || !D.reagents[id]) return;
    D.popularity = D.popularity || {};
    const item = Object.assign({ clicks: 0, selections: 0, adminPriority: 0 }, D.popularity[id] || {});
    if (action === 'selection') item.selections++; else item.clicks++;
    D.popularity[id] = item;
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    fetch(app.dataset.popularityUrl, { method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token || '' },
      body: JSON.stringify({ upstream_id: id, action }) }).catch(() => {});
  }

  // Карточки создаются только для реагентов конкретной смеси (сборщик/подбор/рецепт).
  function reagentCard(id, amount) {
    if (!D.reagents[id]) return '';
    const meta = (D.reagentMeta || {})[id] || {};
    const rawColor = meta.color || D.reagents[id].color || '';
    const color = /^#[0-9a-fA-F]{6}$/.test(rawColor) ? rawColor : '';
    const style = color ? ` style="--ord-reagent-color:${color}"` : '';
    const quantity = Number.isFinite(Number(amount)) ? `: ${fmt(Number(amount), 0)} ед.` : '';
    return `<button type="button" class="ord-reagent-card" data-ord-reagent="${esc(id)}"${style} title="Открыть карточку ${esc(name(id))}"><i class="ord-reagent-swatch"></i><span class="ord-reagent-card-name">${esc(name(id))}</span></button>`;
  }
  function reagentCards(mix) {
    const ids = Object.keys(mix || {}).filter(id => Number(mix[id]) > 0).sort((a, b) => Number(mix[b]) - Number(mix[a]));
    return ids.length ? `<div class="ord-reagent-cards">${ids.map(id => reagentCard(id, mix[id])).join('')}</div>` : '';
  }

  function renderAll() {
    $('#ord-casing').value = S.casing;
    renderMix(); renderStats(); renderReagentCatalog(); renderOutcome(); renderSurface(); renderRecipes(); renderGoalForm(); renderGoalResult(); renderCraft();
  }

  // ─────────── сборщик ───────────
  // Максимум ползунка реагента = его количество + свободное место: при упоре в лимит ползунок заполнен до конца.
  const rowMax = id => Math.max(1, (S.mix[id] || 0) + (casing().vol - used()));
  const fillPct = (id, rmax) => Math.round((S.mix[id] || 0) / (rmax || 1) * 1000) / 10;

  function renderVol() {
    const vol = casing().vol, u = used();
    $('#ord-vol').innerHTML = `<div class="ord-bar"><i style="width:${Math.min(100, u / vol * 100)}%"></i></div><span>${fmt(u, 0)} / ${fmt(vol, 0)} ед.</span>`;
  }

  function phoronCell() {
    const costs = D.phoronPerUnit || {};
    let total = 0;
    const unknown = [];
    for (const [id, quantity] of Object.entries(S.mix)) {
      if (!Object.prototype.hasOwnProperty.call(costs, id) || costs[id] == null) unknown.push(name(id));
      else total += quantity * Number(costs[id] || 0);
    }
    return cell('Форон на 1 гранату', unknown.length ? 'неполный расчёт' : fmt(total, 3) + ' ед.', unknown.length ? 'Не удалось рассчитать: ' + unknown.join(', ') : 'по рецептам синтеза; катализаторы не учитываются');
  }

  function renderMix() {
    renderVol();
    const ids = Object.keys(S.mix).sort((a, b) => S.mix[b] - S.mix[a]);
    $('#ord-mix').innerHTML = ids.length ? ids.map(id => {
      const rmax = rowMax(id);
      return `
      <div class="ord-row" data-mix="${esc(id)}">${reagentCard(id, S.mix[id])}
        <input type="range" min="0" max="${rmax}" step="1" value="${S.mix[id]}" style="--p:${fillPct(id, rmax)}%" aria-label="${esc(name(id))}">
        <input type="number" min="0" max="${rmax}" step="1" value="${S.mix[id]}" aria-label="Количество">
        <button type="button" class="button button-outline button-small" data-remove="${esc(id)}" aria-label="Убрать">✕</button></div>`;
    }).join('') : '<p class="muted">Корпус пуст: добавьте реагент.</p>';
    renderAddResults();
  }

  function renderAddResults() {
    const box = $('#ord-add-results');
    if (!box) return;
    const query = S.addQuery.trim().toLocaleLowerCase('ru');
    if (!query && !S.addFocused) { box.hidden = true; box.innerHTML = ''; return; }
    const matches = Object.keys(D.reagents).filter(id => !(id in S.mix) && (!query || name(id).toLocaleLowerCase('ru').includes(query) || id.toLocaleLowerCase('ru').includes(query)))
      .sort(comparePopularity).slice(0, query ? 15 : 10);
    box.innerHTML = matches.length ? matches.map(id => {
      const r = D.reagents[id], tags = [r.explosive ? 'взрывчатое' : '', (r.i || r.d || r.r) ? 'влияет на огонь' : '', id === D.formula.ironReagent ? 'осколки' : ''].filter(Boolean).join(' · ');
      const pop = popularityOf(id);
      const score = pop.adminPriority ? `приоритет ${pop.adminPriority}` : (pop.selections || pop.clicks ? `выборы ${pop.selections} · открытия ${pop.clicks}` : '');
      return `<button type="button" class="ord-add-result" role="option" data-add-reagent="${esc(id)}"><span><b>${esc(name(id))}</b><small>${esc(tags || 'реагент смеси')}</small></span>${score ? `<small class="ord-pop-score">${esc(score)}</small>` : ''}</button>`;
    }).join('') : '<p class="muted ord-add-empty">Ничего не найдено.</p>';
    box.hidden = false;
  }

  function reagentEffectMarkup(id, reagent, qty) {
    const F = D.formula, parts = [];
    const add = (label, per, total, unit = '') => {
      if (Math.abs(per) < 1e-9 && Math.abs(total) < 1e-9) return;
      parts.push(`<div class="ord-reagent-effect"><span>${esc(label)}</span><b>${fmt(per, 3)} / ед.</b><small>в текущей смеси: ${fmt(total, 2)}${unit}</small></div>`);
    };
    add('Мощность взрыва', reagent.explosive ? reagent.power || 0 : 0, qty * (reagent.explosive ? reagent.power || 0 : 0));
    add('Спад', reagent.explosive ? reagent.falloff || 0 : 0, qty * (reagent.explosive ? reagent.falloff || 0 : 0));
    add('Интенсивность огня', reagent.i || 0, qty * (reagent.i || 0));
    add('Длительность огня', reagent.d || 0, qty * (reagent.d || 0));
    add('Радиус огня', reagent.r || 0, qty * (reagent.r || 0), ' кл.');
    if (id === F.ironReagent) parts.push(`<div class="ord-reagent-effect"><span>Осколки</span><b>${fmt(F.shardsPerUnit, 3)} / ед.</b><small>в текущей смеси: ${Math.floor(qty * F.shardsPerUnit)} шт.</small></div>`);
    if (reagent.effort) add('Трудоёмкость', reagent.effort, qty * reagent.effort);
    if (reagent.fireEntity) parts.push(`<div class="ord-reagent-effect"><span>Тип пламени</span><b>${esc(pretty(reagent.fireEntity))}</b><small>приоритет определяется порядком реагентов в составе</small></div>`);
    if (reagent.penetrating) parts.push('<div class="ord-reagent-effect"><span>Особенность</span><b>Проникающее пламя</b><small>флаг реагента из данных форка</small></div>');
    if (reagent.color) parts.push(`<div class="ord-reagent-effect"><span>Цвет</span><b><i class="ord-swatch" style="background:${esc(reagent.color)}"></i> ${esc(reagent.color)}</b><small>вес цвета: ${fmt(reagent.colorWeight || 0, 2)}</small></div>`);
    if (Array.isArray(reagent.via) && reagent.via.length) parts.push(`<div class="ord-reagent-via"><b>Эффекты реагента</b><span>${reagent.via.map(x => `${esc(x.effect)}: ${fmt(x.potency, 1)}`).join(' · ')}</span></div>`);
    if (Array.isArray(reagent.steps) && reagent.steps.length) parts.push(`<div class="ord-reagent-via"><b>Цепочка получения</b><span>${reagent.steps.map(x => esc(name(x))).join(' → ')}</span></div>`);
    return parts.length ? parts.join('') : '<p class="muted">В модели нет дополнительных свойств для этого реагента.</p>';
  }

  function renderReagentCatalog() {
    const box = $('#ord-reagent-catalog');
    if (!box) return;
    box.querySelectorAll('details[data-reagent-card][open]').forEach(card => S.catalogOpen.add(card.dataset.reagentCard));
    const q = S.catalogQuery.trim().toLocaleLowerCase('ru');
    const ids = Object.keys(D.reagents).filter(id => !q || name(id).toLocaleLowerCase('ru').includes(q) || id.toLocaleLowerCase('ru').includes(q))
      .sort(comparePopularity);
    box.innerHTML = ids.length ? ids.map(id => {
      const r = D.reagents[id], qty = S.mix[id] || 0;
      const tags = [r.explosive ? 'взрыв' : '', (r.i || r.d || r.r) ? 'огонь' : '', id === D.formula.ironReagent ? 'осколки' : '', r.penetrating ? 'проникающий' : ''].filter(Boolean);
      const breakdown = D.ingredientsPerUnit && D.ingredientsPerUnit[id];
      const breakdownHtml = qty > 0 && breakdown ? `<div class="ord-reagent-breakdown"><b>Сырьё для ${fmt(qty, 2)} ед. ${esc(name(id))}</b><ul>${Object.entries(breakdown).sort((a, b) => a[0].localeCompare(b[0])).map(([baseId, perUnit]) => `<li><span>${esc((D.ingredientNames || {})[baseId] || name(baseId))}</span><b>${fmt(qty * perUnit, 3)} ед.</b></li>`).join('')}</ul></div>` : (qty > 0 ? '<p class="muted">Цепочка компонентов недоступна.</p>' : '');
      return `<details class="ord-reagent-catalog-card" data-reagent-card="${esc(id)}"${S.catalogOpen.has(id) ? ' open' : ''}><summary><span>${esc(name(id))}</span><small>${esc(tags.join(' · ') || 'вспомогательный')}</small></summary><div class="ord-reagent-card-body">${qty > 0 ? `<p class="ord-reagent-total">Количество в смеси: <b>${fmt(qty, 2)} ед.</b></p>` : '<p class="muted ord-reagent-total">Не добавлен в текущую смесь.</p>'}${reagentEffectMarkup(id, r, qty)}${breakdownHtml}</div></details>`;
    }).join('') : '<p class="muted">Реагенты не найдены.</p>';
    box.querySelectorAll('details[data-reagent-card]').forEach(card => card.addEventListener('toggle', () => {
      if (card.open) S.catalogOpen.add(card.dataset.reagentCard); else S.catalogOpen.delete(card.dataset.reagentCard);
      renderExpandedTotals();
    }));
    renderExpandedTotals();
  }

  function renderExpandedTotals() {
    const box = $('#ord-expanded-totals');
    if (!box) return;
    const totals = {}, opened = [];
    for (const id of S.catalogOpen) {
      const quantity = S.mix[id] || 0, breakdown = D.ingredientsPerUnit && D.ingredientsPerUnit[id];
      if (quantity <= 0 || !breakdown) continue;
      opened.push(id);
      for (const [baseId, perUnit] of Object.entries(breakdown)) totals[baseId] = (totals[baseId] || 0) + quantity * perUnit;
    }
    if (!opened.length) { box.innerHTML = '<p class="muted">Итоговое сырьё появится здесь для раскрытых карточек реагентов, которые входят в смесь.</p>'; return; }
    box.innerHTML = '<b>Итоговое количество сырья по раскрытым карточкам</b><ul>' + Object.entries(totals).sort((a, b) => b[1] - a[1]).map(([id, amount]) => `<li><span>${esc((D.ingredientNames || {})[id] || name(id))}</span><b>${fmt(amount, 3)} ед.</b></li>`).join('') + '</ul>';
  }

  // Быстрое обновление при вводе: синхронизируем максимумы и заливку всех ползунков без перерисовки списка.
  function syncRows() {
    app.querySelectorAll('[data-mix]').forEach(row => {
      const id = row.dataset.mix, rmax = rowMax(id);
      row.querySelectorAll('input').forEach(i => {
        i.max = rmax;
        if (document.activeElement !== i || i.type === 'range') i.value = S.mix[id] || 0;
      });
      const range = row.querySelector('input[type=range]');
      if (range) range.style.setProperty('--p', fillPct(id, rmax) + '%');
    });
  }

  function renderStatsOnly() {
    renderVol(); syncRows();
    renderStats(); renderReagentCatalog(); renderOutcome(); renderSurface(); renderRecipes(); renderCraft();
  }

  function cell(label, value, extra) {
    return `<div class="ord-cell"><small>${esc(label)}</small><b>${value}</b>${extra ? `<em>${esc(extra)}</em>` : ''}</div>`;
  }

  /** Карточка характеристик: значение и пояснение (потолок, база, форма огня и т.д.). */
  function cardCells(st) {
    return C.specCard(D, casing(), st, S.damp, cardOpts()).map(l => cell(l.label, esc(l.value), l.note)).join('');
  }

  function renderStats() {
    const st = stats(), c = casing();
    $('#ord-stats').innerHTML = cardCells(st)
      + phoronCell()
      + cell('Трудоёмкость', fmt(effortOf(S.mix), 1), 'количество × сложность получения')
      + cell('Цвет пламени', st.flame ? `<span class="ord-swatch" style="background:${esc(st.flame)}"></span> ${esc(st.flame)}` : '—');
    const w = [];
    if (st.power >= c.maxP && c.maxP > 0) w.push('Мощность упёрлась в потолок корпуса: лишняя взрывчатка не добавляет эффекта.');
    if (st.falloff <= c.minF && st.power > 0) w.push('Спад достиг минимума корпуса: больше «гасящих» реагентов нет смысла добавлять.');
    $('#ord-warn').innerHTML = w.map(esc).join('<br>');
  }

  // ─────────── урон по дистанции ───────────
  function renderOutcome() {
    $('#ord-dist-v').textContent = fmt(S.dist, 1); $('#ord-in-v').textContent = S.secIn; $('#ord-after-v').textContent = S.secAfter;
    const st = stats(), t = D.targets.find(x => x.id === S.target); if (!t) return;
    const o = C.outcome(D, st, t, S.dist, S.secIn, S.secAfter);
    $('#ord-outcome').innerHTML = [
      cell('Взрыв', fmt(o.blast, 0)),
      cell('Огонь: контакт', fmt(o.fire.contact, 0)),
      cell('Огонь: в пламени', fmt(o.fire.inside, 0)),
      cell('Огонь: горит после', fmt(o.fire.after, 0)),
      cell('Осколки: верхний предел', fmt(o.shrapnel.maxDamage, 0), `${o.shrapnel.count} × ${fmt(o.shrapnel.damagePerHit, 0)} пробивного урона · БП ${o.shrapnel.armorPen} · до ${o.shrapnel.maxRange} кл.; случайные попадания, не включено в итог`),
      cell('Итого урона', `<span class="ord-state ord-${o.state}">${fmt(o.dealt, 0)}</span>`, `${STATE_RU[o.state]} · порог смерти ${fmt(t.dead, 0)}${t.hasCrit ? ', крит ' + fmt(t.crit, 0) : ''}`),
    ].join('');
    renderChart();
    renderSim();
  }

  function renderChart() {
    const cv = $('#ord-chart'); if (!cv) return;
    const w = cv.width = cv.clientWidth || 600, h = cv.height = 220, g = cv.getContext('2d');
    const st = stats(), t = D.targets.find(x => x.id === S.target); if (!t) return;
    const maxD = Math.min(30, Math.max(6, Math.ceil(Math.max(st.blastRadius, st.reach) + 1)));
    const pts = []; let maxY = t.dead * 1.1;
    for (let d = 0; d <= maxD; d += 0.5) { const v = C.outcome(D, st, t, d, S.secIn, S.secAfter); pts.push([d, v.dealt]); maxY = Math.max(maxY, v.dealt); }
    const X = d => 36 + d / maxD * (w - 46), Y = v => h - 22 - v / maxY * (h - 34);
    g.clearRect(0, 0, w, h); g.font = '11px monospace'; g.fillStyle = '#7f9a9a'; g.strokeStyle = '#27414a'; g.lineWidth = 1;
    for (let d = 0; d <= maxD; d += Math.max(1, Math.ceil(maxD / 10))) { g.beginPath(); g.moveTo(X(d), 8); g.lineTo(X(d), h - 22); g.stroke(); g.fillText(d, X(d) - 3, h - 8); }
    const line = (v, col, label) => { g.strokeStyle = col; g.setLineDash([5, 4]); g.beginPath(); g.moveTo(36, Y(v)); g.lineTo(w - 10, Y(v)); g.stroke(); g.setLineDash([]); g.fillStyle = col; g.fillText(label, 40, Y(v) - 3); };
    line(t.dead, '#d65a5a', 'смерть ' + fmt(t.dead, 0));
    if (t.hasCrit) line(t.crit, '#e0b040', 'крит ' + fmt(t.crit, 0));
    g.strokeStyle = '#5cff9d'; g.lineWidth = 2; g.beginPath();
    pts.forEach(([d, v], i) => i ? g.lineTo(X(d), Y(v)) : g.moveTo(X(d), Y(v))); g.stroke();
    g.strokeStyle = '#7bd6df'; g.lineWidth = 1; g.beginPath(); g.moveTo(X(S.dist), 8); g.lineTo(X(S.dist), h - 22); g.stroke();
  }

  // ─────────── поверхность смесей ───────────
  const N = 34;
  function surfaceGrid() {
    const V = casing().vol, fixed = S.mode === 'fixed' ? Math.min(S.fixed, V) : 0, lim = V - fixed;
    const val = (a, b) => {
      const c = S.mode === 'fixed' ? fixed : V - a - b, mix = {};
      for (const [id, q] of [[S.sx, a], [S.sy, b], [S.sz, c]]) mix[id] = (mix[id] || 0) + q;
      const st = stats(mix); return { a, b, c, st, h: C.METRICS[S.hm].get(st), col: C.METRICS[S.cm].get(st) };
    };
    const grid = [];
    for (let i = 0; i <= N; i++) { grid[i] = []; for (let j = 0; i + j <= N; j++) grid[i][j] = val(i / N * lim, j / N * lim); }
    return { grid, lim, fixed };
  }

  let SURF = null;
  function renderSurface() {
    $('#sfixed-wrap').hidden = S.mode !== 'fixed'; $('#sfixed-v').textContent = fmt(S.fixed, 0);
    SURF = surfaceGrid(); drawSurface(); renderPin(); updateZoomLabel();
  }

  function updateZoomLabel() { const el = $('#ord-zoom-value'); if (el) el.textContent = Math.round(S.zoom * 100) + '%'; }

  function shade(t) { const a = [18, 49, 58], b = [92, 255, 157]; return 'rgb(' + a.map((x, k) => Math.round(x + (b[k] - x) * t)).join(',') + ')'; }

  function drawSurface() {
    const cv = $('#ord-surf'); if (!cv || !SURF) return;
    const w = cv.width = cv.clientWidth || 700, h = cv.height = 380, g = cv.getContext('2d'); g.clearRect(0, 0, w, h);
    const { grid } = SURF; let hmin = Infinity, hmax = -Infinity, cmin = Infinity, cmax = -Infinity;
    for (const row of grid) for (const p of row) { hmin = Math.min(hmin, p.h); hmax = Math.max(hmax, p.h); cmin = Math.min(cmin, p.col); cmax = Math.max(cmax, p.col); }
    const nz = (v, lo, hi) => hi > lo ? (v - lo) / (hi - lo) : 0;
    const tris = [];
    for (let i = 0; i < N; i++) for (let j = 0; i + j < N; j++) {
      tris.push([grid[i][j], grid[i + 1][j], grid[i][j + 1]]);
      if (i + j + 2 <= N) tris.push([grid[i + 1][j], grid[i + 1][j + 1], grid[i][j + 1]]);
    }
    SURF.tris = [];
    const lim = SURF.lim || 1, cy = Math.cos(S.yaw), sy = Math.sin(S.yaw), cp = Math.cos(S.pitch), sp = Math.sin(S.pitch);
    const scale = Math.min(w, h * 1.5) * 0.36 * S.zoom;
    const proj = p => {
      const x = p.a / lim * 2 - 1, z = p.b / lim * 2 - 1, y = S.view === '3d' ? nz(p.h, hmin, hmax) * 1.3 : 0;
      const x1 = x * cy - z * sy, z1 = x * sy + z * cy, y1 = y * cp - z1 * sp, z2 = y * sp + z1 * cp;
      return { x: w / 2 + x1 * scale, y: h * 0.62 - y1 * scale, d: z2 };
    };
    if (S.view === '2d') {
      const side = Math.min(w - 20, h - 20) * S.zoom, ox = (w - side) / 2, oy = (h - side) / 2, cell = side / N;
      for (let i = 0; i <= N; i++) for (let j = 0; i + j <= N; j++) {
        const p = grid[i][j]; g.fillStyle = shade(nz(p.col, cmin, cmax)); g.fillRect(ox + i * cell, oy + (N - j) * cell - cell, cell + .5, cell + .5);
        SURF.tris.push({ rect: [ox + i * cell, oy + (N - j) * cell - cell, cell, cell], p });
      }
    } else {
      const proj3 = tris.map(t => ({ t, q: t.map(proj) })).sort((u, v) => (v.q[0].d + v.q[1].d + v.q[2].d) - (u.q[0].d + u.q[1].d + u.q[2].d));
      for (const { t, q } of proj3) {
        const cavg = (t[0].col + t[1].col + t[2].col) / 3; g.fillStyle = shade(nz(cavg, cmin, cmax)); g.strokeStyle = 'rgba(0,0,0,.25)';
        g.beginPath(); g.moveTo(q[0].x, q[0].y); g.lineTo(q[1].x, q[1].y); g.lineTo(q[2].x, q[2].y); g.closePath(); g.fill(); g.stroke();
      }
      SURF.tris = proj3.reverse().map(({ t, q }) => ({ q, p: t[0] }));
    }
    g.fillStyle = '#9fc4c4'; g.font = '11px monospace';
    g.fillText(`высота: ${C.METRICS[S.hm].label} ${fmt(hmin, 1)}…${fmt(hmax, 1)}`, 10, h - 24);
    g.fillText(`цвет: ${C.METRICS[S.cm].label} ${fmt(cmin, 1)}…${fmt(cmax, 1)}`, 10, h - 10);
    g.fillText(`масштаб ${Math.round(S.zoom * 100)}% · ${S.view === '3d' ? 'вращение: перетаскивание' : 'карта 2D'}`, 10, 14);
    const lab = (id, p) => { const q = proj(p); g.fillText(name(id), q.x - 20, q.y + 14); };
    if (S.view === '3d') { lab(S.sx, grid[N][0]); lab(S.sy, grid[0][N]); lab(S.sz, grid[0][0]); }
    if (S.pin && S.view === '3d') { const q = proj(S.pin.at); g.fillStyle = '#fff'; g.beginPath(); g.arc(q.x, q.y, 4, 0, 7); g.fill(); }
  }

  function inTri(p, a, b, c) {
    const d = (p1, p2, p3) => (p1.x - p3.x) * (p2.y - p3.y) - (p2.x - p3.x) * (p1.y - p3.y);
    const d1 = d(p, a, b), d2 = d(p, b, c), d3 = d(p, c, a);
    return !((d1 < 0 || d2 < 0 || d3 < 0) && (d1 > 0 || d2 > 0 || d3 > 0));
  }

  function bindSurfaceMouse() {
    const cv = $('#ord-surf'); let drag = null, moved = false;
    cv.onmousedown = e => { drag = { x: e.clientX, y: e.clientY, yaw: S.yaw, pitch: S.pitch }; moved = false; };
    window.addEventListener('mouseup', () => { drag = null; });
    window.addEventListener('mousemove', e => {
      if (!drag || S.view !== '3d') return;
      if (Math.abs(e.clientX - drag.x) + Math.abs(e.clientY - drag.y) > 3) moved = true;
      S.yaw = drag.yaw + (e.clientX - drag.x) * 0.01; S.pitch = C.clamp(drag.pitch + (e.clientY - drag.y) * 0.01, 0.1, 1.5); drawSurface();
    });
    cv.onclick = e => {
      if (moved || !SURF || !SURF.tris) return;
      const r = cv.getBoundingClientRect(), pt = { x: (e.clientX - r.left) * cv.width / r.width, y: (e.clientY - r.top) * cv.height / r.height };
      let hit = null;
      for (const it of SURF.tris) {
        if (it.rect ? (pt.x >= it.rect[0] && pt.x <= it.rect[0] + it.rect[2] && pt.y >= it.rect[1] && pt.y <= it.rect[1] + it.rect[3]) : inTri(pt, it.q[0], it.q[1], it.q[2])) { hit = it.p; break; }
      }
      if (hit) { S.pin = { at: hit, mix: pinMix(hit) }; drawSurface(); renderPin(); }
    };
  }

  function pinMix(p) { const m = {}; for (const [id, q] of [[S.sx, p.a], [S.sy, p.b], [S.sz, p.c]]) m[id] = (m[id] || 0) + q; return m; }

  function renderPin() {
    const box = $('#ord-pin');
    if (!S.pin) { box.innerHTML = '<p class="muted">Кликните по поверхности, чтобы разобрать смесь.</p>'; return; }
    const st = stats(S.pin.mix), mixTxt = Object.keys(S.pin.mix).filter(k => S.pin.mix[k] > 0.05).map(k => `${fmt(S.pin.mix[k], 0)} ${name(k)}`).join(' + ');
    box.innerHTML = `<div class="ord-pinhead"><b>${esc(mixTxt)}</b> <button type="button" class="button button-outline button-small" id="ord-load">Загрузить смесь</button></div>`
      + Object.keys(C.METRICS).map(k => cell(C.METRICS[k].label, fmt(C.METRICS[k].get(st), 1))).join('');
    $('#ord-load').onclick = () => { S.mix = Object.fromEntries(Object.entries(S.pin.mix).map(([k, v]) => [k, Math.round(v)]).filter(([, v]) => v > 0)); clampMix(); renderAll(); };
  }

  // ─────────── готовые рецепты ───────────
  function renderRecipes() {
    const list = D.recipes.map((r, i) => ({ r, i })).filter(x => x.r.casing === S.casing);
    if (!list.length) { $('#ord-recipes').innerHTML = '<p class="muted">Для этого корпуса готовых рецептов в данных нет.</p>'; return; }
    $('#ord-recipes').innerHTML = '<table class="ord-table"><thead><tr><th>Назначение</th><th>Состав</th><th>Мощн.</th><th>Радиус</th><th>Огонь</th></tr></thead><tbody>'
      + list.map(({ r, i }) => {
        const st = C.stats(D, r.mix, casing(), S.damp);
        return `<tr data-recipe="${i}"><td>${esc((r.roles || []).map(k => ROLE_RU[k] || k).join(' + ') || '—')}</td>`
          + `<td>${esc(Object.keys(r.mix).map(k => fmt(r.mix[k], 0) + ' ' + name(k)).join(' + '))}</td>`
          + `<td>${fmt(st.power, 0)}</td><td>${st.hasBlast ? fmt(st.blastRadius, 2) : '—'}</td>`
          + `<td>${st.fireIntensity ? fmt(st.fireIntensity, 0) + '/' + st.reach + '/' + fmt(st.fireDuration, 0) + 'с' : '—'}</td></tr>`;
      }).join('') + '</tbody></table><p class="muted">Клик по строке загружает рецепт в сборщик. Рецепты из данных форка, пересчитаны с учётом гасителя.</p>';
  }

  // ─────────── симуляция на местности ───────────
  let SIM = null;
  const STATE_COLOR = { dead: [214, 90, 90], crit: [224, 150, 60], alive: [92, 255, 157] };

  function renderSim() {
    const cv = $('#ord-sim'); if (!cv) return;
    const st = stats(), t = D.targets.find(x => x.id === S.target); if (!t) return;
    const rings = [
      st.hasBlast ? { r: st.blastRadius, color: '#ffffff', label: 'волна ' + fmt(st.blastRadius, 1) } : null,
      (r => r > 0 ? { r, color: '#7bd6df', label: 'сбивание ' + fmt(r, 1) } : null)(C.knockdownRadius(D, st, S.goal.spec.knock.seconds, S.goal.spec.knock.target)),
      (r => r > 0 ? { r, color: '#c9a063', label: cap(sName(S.goal.spec.wall.structure)) + ' ' + fmt(r, 1) } : null)(C.structureRadius(D, st, S.goal.spec.wall.structure)),
    ].filter(Boolean);
    const R = Math.max(4, Math.min(22, Math.ceil(Math.max(st.hasBlast ? st.blastRadius : 0, st.reach, ...rings.map(x => x.r)) + 1)));
    const sim = C.simulate(D, st, t, S.secIn, S.secAfter, R);
    const side = cv.clientWidth || 420, n = 2 * R + 1, cell = Math.max(6, Math.floor(side / n)), px = cell * n;
    cv.width = px; cv.height = px;
    const g = cv.getContext('2d'), flame = st.flame || '#ff8a30';
    g.fillStyle = '#070d11'; g.fillRect(0, 0, px, px);
    for (const c of sim.cells) {
      const x = (c.dx + R) * cell, y = (c.dy + R) * cell;
      if (c.dealt > 0) {
        const col = STATE_COLOR[c.state], a = c.state === 'alive' ? 0.15 + 0.5 * Math.min(1, c.dealt / (t.hasCrit ? t.crit : t.dead)) : (c.state === 'crit' ? 0.7 : 0.85);
        g.fillStyle = `rgba(${col[0]},${col[1]},${col[2]},${a})`; g.fillRect(x, y, cell, cell);
      }
      if (c.inFire) { g.fillStyle = flame + '99'; g.fillRect(x, y, cell, cell); g.strokeStyle = flame; g.lineWidth = 1; g.strokeRect(x + 0.5, y + 0.5, cell - 1, cell - 1); }
    }
    g.strokeStyle = 'rgba(255,255,255,.06)'; g.lineWidth = 1;
    for (let i = 0; i <= n; i++) { g.beginPath(); g.moveTo(i * cell + .5, 0); g.lineTo(i * cell + .5, px); g.stroke(); g.beginPath(); g.moveTo(0, i * cell + .5); g.lineTo(px, i * cell + .5); g.stroke(); }
    const mid = (R + 0.5) * cell;
    g.font = '11px monospace'; g.setLineDash([5, 4]); g.lineWidth = 1.5;
    rings.forEach((rg, i) => { g.strokeStyle = rg.color; g.beginPath(); g.arc(mid, mid, rg.r * cell, 0, Math.PI * 2); g.stroke(); g.fillStyle = rg.color; g.fillText(rg.label, 6, 14 + i * 13); });
    g.setLineDash([]); g.fillStyle = '#fff'; g.beginPath(); g.arc(mid, mid, Math.max(2, cell / 4), 0, 7); g.fill();
    SIM = { sim, cell, R, t, st };
    const cnt = sim.stateCount;
    $('#ord-sim-legend').innerHTML = [
      ['rgb(92,255,157)', 'урон ниже крита'], ['rgb(224,150,60)', `Крит: ${cnt.crit} кл.`], ['rgb(214,90,90)', `Мгновенная смерть: ${cnt.dead} кл.`], [flame, `Огонь: ${sim.fireCount} кл.${st.star ? ' (звезда, схема)' : (st.fireIntensity ? ' (ромб)' : '')}`],
    ].map(([c, l]) => `<span><i style="background:${esc(c)}"></i>${esc(l)}</span>`).join('');
    if (!cv.dataset.bound) {
      cv.dataset.bound = '1';
      cv.addEventListener('mousemove', e => {
        if (!SIM) return;
        const r = cv.getBoundingClientRect(), k = cv.width / r.width;
        const dx = Math.floor((e.clientX - r.left) * k / SIM.cell) - SIM.R, dy = Math.floor((e.clientY - r.top) * k / SIM.cell) - SIM.R;
        const c = SIM.sim.cells.find(x => x.dx === dx && x.dy === dy);
        if (c) $('#ord-sim-info').textContent = `Клетка (${dx}; ${dy}), расстояние ${fmt(c.d, 1)}: взрыв ${fmt(c.blast, 0)}${c.inFire ? ', огонь ' + fmt(c.fire, 0) : ''}, всего ${fmt(c.dealt, 0)} из ${fmt(SIM.t.dead, 0)}${SIM.t.hasCrit ? ' (крит ' + fmt(SIM.t.crit, 0) + ')' : ''}: ${STATE_RU[c.state]}`;
      });
    }
  }

  // ─────────── древо синтеза ───────────
  const cname = id => (D.craft && D.craft.names && D.craft.names[id]) || name(id);
  const qty = n => Math.round(n).toLocaleString('ru-RU');
  const MIXER_RU = { Stir: 'перемешивание', Centrifuge: 'центрифуга', Electrolysis: 'электролиз' };

  function treeNode(n, depth) {
    const nm = `<span class="ord-tree-name">${esc(cname(n.id))}</span>`;
    if (n.base) {
      const tag = n.dispenser ? 'из раздатчика' : (n.unknown ? 'рецепт не найден' : 'базовый реагент');
      return `<li class="ord-tree-leaf">${nm}<b class="ord-tree-need">${qty(n.need)} ед.</b><span class="ord-tree-source">${tag}</span></li>`;
    }
    const ex = [`${qty(n.batches)} ${n.batches === 1 ? 'реакция' : 'реакций'} → ${qty(n.produced)} ед.`];
    if (n.surplus > 0) ex.push(`лишних ${qty(n.surplus)}`);
    if (n.minTemp != null) ex.push('от ' + qty(n.minTemp) + ' К');
    if (n.maxTemp != null) ex.push('до ' + qty(n.maxTemp) + ' К');
    if (n.cat) ex.push('катализатор: ' + Object.keys(n.cat).map(k => cname(k) + (n.cat[k] > 1 ? ' ×' + n.cat[k] : '')).join(', '));
    if (n.mixer) ex.push('аппарат: ' + [].concat(n.mixer).map(m => MIXER_RU[m] || m).join(', '));
    return `<li class="ord-tree-item"><details${depth < 3 ? ' open' : ''}><summary>${nm}<b class="ord-tree-need">нужно ${qty(n.need)} ед.</b><small class="ord-tree-meta">${esc(ex.join(' · '))}</small></summary><ul class="ord-tree">${n.inputs.map(c => treeNode(c, depth + 1)).join('')}</ul></details></li>`;
  }

  function renderCraft(keepSelect) {
    const box = $('#craft-out'); if (!box) return;
    const ids = Object.keys(S.mix).sort((a, b) => S.mix[b] - S.mix[a]);
    if (!keepSelect) {
      if (S.craft.what !== 'all' && !(S.craft.what in S.mix)) S.craft.what = 'all';
      $('#craft-what').innerHTML = '<option value="all">Вся смесь из сборщика</option>' + ids.map(k => `<option value="${esc(k)}"${S.craft.what === k ? ' selected' : ''}>${esc(name(k))}</option>`).join('');
      $('#craft-n').value = S.craft.n;
    }
    if (!D.craft) { box.innerHTML = '<p class="muted">Данные рецептов не загружены.</p>'; return; }
    if (!ids.length) { box.innerHTML = '<p class="muted">Соберите смесь в сборщике: древо строится по её составу.</p>'; return; }
    const n = S.craft.n, picked = S.craft.what === 'all' ? ids : [S.craft.what];
    const demand = {}; picked.forEach(k => { demand[k] = S.mix[k] * n; });
    const plan = C.craftPlan(D.craft, demand);
    const word = (n % 10 === 1 && n % 100 !== 11) ? 'гранату' : ((n % 10 >= 2 && n % 10 <= 4 && (n % 100 < 12 || n % 100 > 14)) ? 'гранаты' : 'гранат');
    let html = `<h3>Потребность на ${qty(n)} ${word}</h3><div class="ord-table-wrap"><table class="ord-table"><thead><tr><th>Реагент</th><th>На 1 гранату</th><th>На ${qty(n)}</th></tr></thead><tbody>`
      + picked.map(k => `<tr><td>${reagentCard(k) || esc(cname(k))}</td><td>${qty(S.mix[k])} ед.</td><td><b>${qty(demand[k])} ед.</b></td></tr>`).join('') + '</tbody></table></div>';
    html += '<h3>Как изготовить</h3><ul class="ord-tree ord-tree-root">' + picked.map(k => treeNode(C.craftTree(D.craft, k, demand[k]), 0)).join('') + '</ul>';
    if (plan.steps.length) {
      html += '<details class="ord-details"><summary>Общий порядок реакций (от простых к сложным), общие реагенты посчитаны вместе</summary><ol class="ord-steps">'
        + plan.steps.map(st => `<li><b>${qty(st.batches)}× ${esc(cname(st.id))}</b>: ${Object.keys(st.inputs).map(k => `${qty(st.inputs[k])} ${esc(cname(k))}`).join(' + ')} → ${qty(st.produced)} ед.${st.surplus > 0 ? ` <small class="muted">(нужно ${qty(st.need)}, лишних ${qty(st.surplus)})</small>` : ''}</li>`).join('') + '</ol></details>';
    }
    const bases = Object.keys(plan.base).sort((a, b) => plan.base[b] - plan.base[a]);
    if (bases.length) {
      html += '<h3>Итого базовых реагентов</h3><div class="ord-table-wrap"><table class="ord-table"><thead><tr><th>Реагент</th><th>Количество</th><th>Откуда</th></tr></thead><tbody>'
        + bases.map(k => { const b = D.craft.base[k] || {}; return `<tr><td>${esc(cname(k))}</td><td><b>${qty(plan.base[k])} ед.</b></td><td>${plan.unknown.includes(k) ? 'рецепт в данных не найден' : (b.dispenser ? 'раздатчик' : 'базовый реагент')}</td></tr>`; }).join('') + '</tbody></table></div>';
    }
    box.innerHTML = html;
  }

  // ─────────── подбор под желаемый эффект ───────────
  const tick = () => new Promise(r => setTimeout(r, 0));
  const goalOpts = () => ({ budgetMs: 700, exclude: S.goal.exclude, maxSteps: S.goal.maxSteps == null ? undefined : S.goal.maxSteps });

  /** Быстрые наборы: заполняют форму цели. */
  function presets() {
    const c = casing(), t = D.targets.find(x => !x.igniteImmune) || D.targets[0];
    const P = (label, mod, obj, kills) => ({ label, obj: obj || { kind: 'effort' }, kills: kills || [], spec: (() => { const s = blankSpec(); mod(s); return s; })() });
    return [
      P('Максимальный радиус волны', () => {}, { kind: 'max', metric: 'blastRadius' }),
      P('Максимальная мощность', () => {}, { kind: 'max', metric: 'power' }),
      P('Радиус волны не меньше 6', s => { s.blast = { op: 'min', value: 6 }; }),
      P('Зажигательная: без волны, огонь на потолке', s => { s.blast = { op: 'none', value: 0 }; s.fire = { mode: 'set' }; s.fireI = { op: 'min', value: c.fi[1] }; s.fireR = { op: 'min', value: c.fr[1] }; s.fireD = { op: 'min', value: c.fd[1] }; }),
      P('Огонь на потолке корпуса', s => { s.fire = { mode: 'set' }; s.fireI = { op: 'min', value: c.fi[1] }; s.fireR = { op: 'min', value: c.fr[1] }; s.fireD = { op: 'min', value: c.fd[1] }; }),
      P('Осколочная: осколки на пределе', s => { s.shards = { op: 'min', value: c.shards }; s.power = { op: 'min', value: 1 }; }),
      P('Сбить воина с ног на 4+ клетках', s => { s.knock = { op: 'min', value: 4, seconds: 2, target: D.formula.knockdownRef }; }),
      P('Разрушить смоляную стену на 3+ клетках', s => { s.wall = { op: 'min', value: 3, structure: D.formula.wallRef }; }),
      P('Убить цель на дистанции', () => {}, { kind: 'effort' }, [{ metric: 'kill', target: t.id, dist: 2, secIn: 3, secAfter: 5, level: 'dead' }]),
    ];
  }

  const selOpts = (list, cur) => list.map(([v, l]) => `<option value="${esc(v)}"${String(cur) === String(v) ? ' selected' : ''}>${esc(l)}</option>`).join('');
  const OPS = [['any', 'не важно'], ['min', 'не меньше'], ['max', 'не больше'], ['eq', 'точно']];

  function numCtl(path, t, extraOps) {
    const ops = OPS.concat(extraOps || []);
    const off = t.op === 'any' || t.op === 'none';
    return `<div class="goal-ctl"><select data-g="${path}.op" aria-label="Условие">${selOpts(ops, t.op)}</select><input type="number" step="any" data-g="${path}.value" value="${t.value}"${off ? ' disabled' : ''} aria-label="Значение"></div>`;
  }
  const isSet = t => t.op !== 'any';

  function tile(key, label, hint, body, enabled, set) {
    return `<div class="goal-tile${enabled ? ' is-enabled' : ''}${set ? ' is-set' : ''}">
      <label class="goal-tile-toggle"><input type="checkbox" data-goal-enable="${key}"${enabled ? ' checked' : ''}> <small>${esc(label)}</small></label>
      <div class="goal-tile-body"${enabled ? '' : ' style="display:none"'}>${body}<em>${esc(hint)}</em></div></div>`;
  }

  function enabledFromSpec(sp) {
    return {
      power: sp.power.op !== 'any', falloff: sp.falloff.op !== 'any',
      blast: sp.blast.op !== 'any', epicenter: sp.epicenter.op !== 'any', shards: sp.shards.op !== 'any',
      fire: sp.fire.mode !== 'any' || sp.shape !== 'any', knock: sp.knock.op !== 'any', wall: sp.wall.op !== 'any',
    };
  }

  function renderGoalForm() {
    const g = S.goal, sp = g.spec, c = casing(), F = D.formula;
    $('#goal-presets').innerHTML = `<label class="goal-presets-label" for="goal-preset-select">Быстрый выбор</label><select id="goal-preset-select" class="goal-preset-select"><option value="">Выбрать готовую задачу…</option>${presets().map((p, i) => `<option value="${i}">${esc(p.label)}</option>`).join('')}</select>`;

    const fireBody = `<div class="goal-ctl"><select data-g="fire.mode" aria-label="Огонь">${selOpts([['any', 'не важно'], ['none', 'без огня'], ['set', 'задать']], sp.fire.mode)}</select>
        <select data-g="shape" aria-label="Форма огня">${selOpts([['any', 'форма любая'], ['diamond', 'ромб'], ['star', 'звезда']], sp.shape)}</select></div>`
      + (sp.fire.mode === 'set' ? `
        <div class="goal-sub"><span>интенсивность</span>${numCtl('fireI', sp.fireI)}</div>
        <div class="goal-sub"><span>охват, кл.</span>${numCtl('fireR', sp.fireR)}</div>
        <div class="goal-sub"><span>длительность, с</span>${numCtl('fireD', sp.fireD)}</div>` : '');
    const knockBody = `<div class="goal-ctl"><select data-g="knock.op" aria-label="Сбивание">${selOpts([['any', 'не важно'], ['min', 'радиус не меньше'], ['none', 'не сбивает']], sp.knock.op)}</select>
        <input type="number" step="any" data-g="knock.value" value="${sp.knock.value}"${sp.knock.op !== 'min' ? ' disabled' : ''} aria-label="Радиус"></div>
      <div class="goal-sub"><span>цель</span><select data-g="knock.target">${selOpts(D.targets.filter(t => t.weak).concat(D.targets.filter(t => !t.weak)).map(t => [t.id, tName(t.id)]), sp.knock.target)}</select></div>
      <div class="goal-sub"><span>лежит ≥ с</span><input type="number" min="1" max="8" step="1" data-g="knock.seconds" value="${sp.knock.seconds}"></div>`;
    const wallBody = `<div class="goal-ctl"><select data-g="wall.op" aria-label="Конструкция">${selOpts([['any', 'не важно'], ['min', 'радиус не меньше'], ['none', 'не разрушает']], sp.wall.op)}</select>
        <input type="number" step="any" data-g="wall.value" value="${sp.wall.value}"${sp.wall.op !== 'min' ? ' disabled' : ''} aria-label="Радиус"></div>
      <div class="goal-sub"><span>что</span><select data-g="wall.structure">${selOpts(D.structures.map(s => [s.id, cap(sName(s.id))]), sp.wall.structure)}</select></div>`;

    $('#goal-tiles').innerHTML = [
      tile('power', 'Мощность', 'потолок корпуса ' + fmt(c.maxP, 0), numCtl('power', sp.power), g.enabled.power, isSet(sp.power)),
      tile('falloff', 'Спад', `база ${fmt(c.base, 0)}, минимум ${fmt(c.minF, 0)}${S.damp ? ', гаситель ×2' : ''}`, numCtl('falloff', sp.falloff) + `<label class="goal-strict-toggle"><input type="checkbox" data-goal-strict-falloff${g.strictFalloff ? ' checked' : ''}> Только спад: игнорировать остальные требования</label>`, g.enabled.falloff, isSet(sp.falloff)),
      tile('blast', 'Радиус волны, кл.', 'без волны, если радиус ≤ 1', numCtl('blast', sp.blast, [['none', 'волны нет']]), g.enabled.blast, isSet(sp.blast)),
      tile('epicenter', 'Урон в эпицентре', 'дробящий + ожоги; ' + fmt(F.damagePerIntensity / F.intensityDivisor, 0) + ' × мощность', numCtl('epicenter', sp.epicenter), g.enabled.epicenter, isSet(sp.epicenter)),
      tile('shards', 'Осколки', 'предел корпуса ' + c.shards, numCtl('shards', sp.shards), g.enabled.shards, isSet(sp.shards)),
      tile('fire', 'Огонь: интенсивность / охват / длительность', `потолок ${fmt(c.fi[1], 0)} / ${fmt(c.fr[1], 0)} / ${fmt(c.fd[1], 0)} с${c.star ? '; звезда при интенсивности > ' + F.starIntensity : ''}`, fireBody, g.enabled.fire, sp.fire.mode !== 'any' || sp.shape !== 'any'),
      tile('knock', 'Сбивает с ног', 'цель лежит не меньше указанного времени', knockBody, g.enabled.knock, sp.knock.op !== 'any'),
      tile('wall', 'Разрушает конструкции', 'по порогу прочности конструкции', wallBody, g.enabled.wall, sp.wall.op !== 'any'),
    ].join('');

    $('#goal-kills').innerHTML = g.kills.map((k, i) => `
      <div class="goal-row" data-k="${i}"><b>Поражение цели:</b>
        <select data-gk="target">${selOpts(D.targets.map(t => [t.id, tName(t.id)]), k.target)}</select>
        <label class="ord-inline">на дистанции <input type="number" data-gk="dist" min="0" max="30" step="0.5" value="${k.dist}"> кл.</label>
        <label class="ord-inline">в огне <input type="number" data-gk="secIn" min="0" max="60" step="1" value="${k.secIn}"> с</label>
        <label class="ord-inline">горит после <input type="number" data-gk="secAfter" min="0" max="60" step="1" value="${k.secAfter}"> с</label>
        <select data-gk="level">${selOpts([['dead', 'до смерти'], ['crit', 'до крита']], k.level)}</select>
        <button type="button" class="button button-outline button-small" data-goal-kill-remove="${i}" aria-label="Убрать">✕</button></div>`).join('');

    const metrics = Object.keys(C.REQ);
    const objSel = selOpts([['effort', 'Дешевле всего (по трудоёмкости)'], ['volume', 'Минимум реагентов (объём)']]
      .concat(metrics.map(m => ['max:' + m, 'Максимум: ' + C.REQ[m].label.replace(', кл.', '').replace(' (кл.)', '')])), g.obj.kind === 'max' ? 'max:' + g.obj.metric : g.obj.kind);
    const stepSel = selOpts([['', 'Авто: сначала дешёвое, потом сложнее'], ['0', 'Только базовые реагенты (без синтеза)'], ['2', 'Цепочка до 2 шагов'], ['4', 'Цепочка до 4 шагов (как АНФО)'], ['6', 'Цепочка до 6 шагов'], ['10', 'Любая цепочка']], g.maxSteps == null ? '' : g.maxSteps);
    const ids = Object.keys(D.reagents).filter(k => D.reagents[k].obtainable === true).sort((a, b) => name(a).localeCompare(name(b), 'ru'));
    $('#goal-controls').innerHTML = `
      <label>Цель подбора<select id="goal-obj"${g.strictFalloff ? ' disabled' : ''}>${objSel}</select>${g.strictFalloff ? '<em class="muted">В строгом режиме выбирается наиболее дешёвая смесь, соответствующая спаду.</em>' : ''}</label>
      <label>Сложность получения<select id="goal-steps">${stepSel}</select></label>
      <button type="button" class="button button-outline button-small" id="goal-add-kill">+ Поражение цели</button>
      <button type="button" class="button button-outline button-small" id="goal-clear">Сбросить</button>
      <details class="ord-details"><summary>Исключить реагенты${g.exclude.size ? ' (' + g.exclude.size + ')' : ''}</summary><div class="ord-excl">${ids.map(k => `<label class="ord-check"><input type="checkbox" data-goal-excl="${esc(k)}"${g.exclude.has(k) ? ' checked' : ''}> ${esc(name(k))}</label>`).join('')}</div></details>
      <button type="button" class="button" id="goal-run"${g.busy ? ' disabled' : ''}>${g.busy ? 'Идёт подбор…' : 'Подобрать смесь'}</button>
      <button type="button" class="button button-outline" id="goal-compare"${g.busy ? ' disabled' : ''}>Подобрать корпус</button>`;
  }

  /** Форма цели → список требований для решателя. */
  function specToReqs() {
    const g = S.goal, sp = g.spec, out = [];
    if (g.strictFalloff) {
      if (!g.enabled.falloff || sp.falloff.op === 'any') return [];
      return [{ metric: 'falloff', op: sp.falloff.op, value: Number(sp.falloff.value) || 0 }];
    }
    const num = (metric, t, extra) => {
      if (t.op === 'any') return;
      if (t.op === 'none') { out.push(Object.assign({ metric, op: 'max', value: 0 }, extra)); return; }
      out.push(Object.assign({ metric, op: t.op, value: Number(t.value) || 0 }, extra));
    };
    if (g.enabled.power) num('power', sp.power);
    if (g.enabled.falloff) num('falloff', sp.falloff);
    if (g.enabled.blast) num('blastRadius', sp.blast);
    if (g.enabled.epicenter) num('epicenter', sp.epicenter);
    if (g.enabled.shards) num('shards', sp.shards);
    if (g.enabled.fire) {
      if (sp.fire.mode === 'none') out.push({ metric: 'fireIntensity', op: 'max', value: 0 });
      if (sp.fire.mode === 'set') { num('fireIntensity', sp.fireI); num('reach', sp.fireR); num('fireDuration', sp.fireD); }
      if (sp.shape !== 'any') out.push({ metric: 'shape', value: sp.shape });
    }
    if (g.enabled.knock && sp.knock.op !== 'any') out.push({ metric: 'knockdown', op: sp.knock.op === 'none' ? 'max' : 'min', value: sp.knock.op === 'none' ? 0 : Number(sp.knock.value) || 0, seconds: Number(sp.knock.seconds) || 2, target: sp.knock.target });
    if (g.enabled.wall && sp.wall.op !== 'any') out.push({ metric: 'wall', op: sp.wall.op === 'none' ? 'max' : 'min', value: sp.wall.op === 'none' ? 0 : Number(sp.wall.value) || 0, structure: sp.wall.structure });
    g.kills.forEach(k => out.push(Object.assign({}, k)));
    return out;
  }

  function setPath(obj, path, raw, isNum) {
    const [a, b] = path.split('.');
    obj[a][b] = isNum ? (parseFloat(raw) || 0) : raw;
  }

  function applyPreset(index) {
    const g = S.goal, pr = presets()[index];
    if (!pr) return;
    g.spec = pr.spec; g.enabled = enabledFromSpec(pr.spec); g.strictFalloff = false;
    g.kills = pr.kills; g.obj = pr.obj; resetGoalResult();
    renderGoalForm(); renderGoalResult(); renderStats(); runGoal();
  }

  function bindGoal() {
    const root = $('#ord-goal');
    root.addEventListener('change', e => {
      if (e.target.id === 'goal-preset-select' && e.target.value !== '') applyPreset(Number(e.target.value));
    });
    root.addEventListener('click', e => {
      const g = S.goal;
      const rm = e.target.closest('[data-goal-kill-remove]');
      if (rm) { g.kills.splice(+rm.dataset.goalKillRemove, 1); resetGoalResult(); renderGoalForm(); renderGoalResult(); return; }
      if (e.target.closest('#goal-add-kill')) { g.kills.push({ metric: 'kill', target: S.target, dist: 2, secIn: 3, secAfter: 5, level: 'dead' }); renderGoalForm(); return; }
      if (e.target.closest('#goal-clear')) { g.spec = blankSpec(); g.enabled = enabledFromSpec(g.spec); g.strictFalloff = false; g.kills = []; g.obj = { kind: 'effort' }; resetGoalResult(); renderGoalForm(); renderGoalResult(); renderStats(); return; }
      if (e.target.closest('#goal-run')) { runGoal(); return; }
      if (e.target.closest('#goal-compare')) { runCompare(); return; }
      const ap = e.target.closest('[data-goal-apply]');
      if (ap) {
        const src = ap.dataset.goalApply.split(':');
        applyMix(src[0] === 'cmp' ? g.compare[+src[1]] : (src[1] === '0' ? g.result.best : (src[1] === 'cheap' ? g.result.cheaper : g.result.alternatives[+src[1] - 1])));
      }
    });
    root.addEventListener('change', e => {
      const g = S.goal, t = e.target;
      if (t.dataset.goalEnable) {
        const key = t.dataset.goalEnable;
        g.enabled[key] = t.checked;
        if (t.checked) {
          // Включение плитки сразу задаёт минимальное требование вместо «не важно».
          if (['power', 'falloff', 'blast', 'epicenter', 'shards'].includes(key)) {
            if (g.spec[key].op === 'any') g.spec[key].op = 'min';
          } else if (key === 'knock' || key === 'wall') {
            if (g.spec[key].op === 'any') g.spec[key].op = 'min';
          } else if (key === 'fire') {
            if (g.spec.fire.mode === 'any') g.spec.fire.mode = 'set';
            for (const field of ['fireI', 'fireR', 'fireD']) {
              if (g.spec[field].op === 'any') g.spec[field].op = 'min';
            }
          }
        }
        if (g.strictFalloff && key === 'falloff') g.enabled.falloff = true;
        resetGoalResult(); renderGoalForm(); renderGoalResult(); return;
      }
      if (t.dataset.goalStrictFalloff !== undefined) {
        g.strictFalloff = t.checked;
        if (t.checked) { g.enabled.falloff = true; if (g.spec.falloff.op === 'any') g.spec.falloff.op = 'eq'; }
        resetGoalResult(); renderGoalForm(); renderGoalResult(); return;
      }
      if (t.id === 'goal-obj') { g.obj = t.value.startsWith('max:') ? { kind: 'max', metric: t.value.slice(4) } : { kind: t.value }; return; }
      if (t.id === 'goal-steps') { g.maxSteps = t.value === '' ? null : parseInt(t.value, 10); return; }
      if (t.dataset.goalExcl !== undefined) { t.checked ? g.exclude.add(t.dataset.goalExcl) : g.exclude.delete(t.dataset.goalExcl); return; }
      if (t.dataset.g) {
        const path = t.dataset.g, numeric = t.type === 'number';
        if (path === 'shape') g.spec.shape = t.value;
        else if (path === 'fire.mode') g.spec.fire.mode = t.value;
        else setPath(g.spec, path, t.value, numeric);
        if (g.strictFalloff && path === 'falloff.op' && t.value === 'any') g.spec.falloff.op = 'eq';
        if (path === 'knock.seconds' || path === 'knock.target' || path === 'wall.structure') renderStats();
        resetGoalResult(); renderGoalForm(); renderGoalResult(); return;
      }
      if (t.dataset.gk) {
        const row = t.closest('[data-k]'), k = g.kills[+row.dataset.k];
        k[t.dataset.gk] = t.type === 'number' ? (parseFloat(t.value) || 0) : t.value;
        resetGoalResult(); renderGoalResult();
      }
    });
  }

  async function runGoal() {
    const g = S.goal; g.busy = true; g.compare = null; g.result = null; renderGoalForm(); renderGoalResult(); await tick();
    const reqs = specToReqs();
    const obj = g.strictFalloff ? { kind: 'effort' } : g.obj;
    const res = C.solveAuto(D, casing(), S.damp, reqs, obj, goalOpts());
    res.reqs = reqs; res.limits = [];
    if (res.best && !res.best.feasible) {
      for (const r of reqs) if (C.REQ[r.metric] && !['knockdown', 'wall'].includes(r.metric) && (r.op || C.REQ[r.metric].dir) !== 'max') {
        const lim = C.maxAchievable(D, casing(), S.damp, r.metric, goalOpts()); if (lim) res.limits.push({ metric: r.metric, value: lim.value });
      }
    }
    g.result = res; g.busy = false; renderGoalForm(); renderGoalResult();
  }

  async function runCompare() {
    const g = S.goal; g.busy = true; g.result = null; g.compare = []; renderGoalForm(); renderGoalResult();
    const reqs = specToReqs(), rows = [];
    for (const id of C.fillableCasings(D)) {
      await tick();
      const obj = g.strictFalloff ? { kind: 'effort' } : g.obj;
      const res = C.solveAuto(D, D.casings[id], S.damp, reqs, obj, Object.assign(goalOpts(), { budgetMs: 450 }));
      if (res.best) rows.push({ casingId: id, best: res.best, feasible: res.best.feasible, steps: res.neededSteps });
    }
    g.compare = rows; g.busy = false; renderGoalForm(); renderGoalResult();
  }

  function applyMix(item) {
    if (!item) return;
    if (item.casingId) S.casing = item.casingId;
    S.mix = Object.assign({}, item.best ? item.best.mix : item.mix);
    S.pin = null; clampMix(); $('#sfixed').max = casing().vol; renderAll();
    const b = $('#ord-builder'); if (b && b.scrollIntoView) b.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  const mixText = mix => Object.keys(mix).sort((a, b) => mix[b] - mix[a]).map(k => `${fmt(mix[k], 0)}× ${name(k)}`).join(' + ');
  const stepsText = n => n === 0 ? 'только базовые реагенты' : 'цепочка синтеза до ' + n + ' ' + (n === 1 ? 'шага' : 'шагов');

  function checkLine(ch) {
    const q = ch.req;
    let label, got, need;
    if (q.metric === 'shape') { label = 'Форма огня'; got = ch.got === 'star' ? 'звезда' : 'ромб'; need = 'нужна: ' + (q.value === 'star' ? 'звезда' : 'ромб'); return `<li class="${ch.ok ? 'effect-good' : 'effect-bad'}">${ch.ok ? '✓' : '✗'} ${label}: получилась ${got}, ${need}</li>`; }
    if (q.metric === 'kill') {
      label = `Поражение цели «${tName(q.target)}» на ${fmt(q.dist, 1)} кл.`; got = fmt(ch.got, 0); need = 'не меньше ' + fmt(ch.need, 0);
    } else if (q.metric === 'knockdown') {
      label = `Сбивание с ног: «${tName(q.target)}» лежит ≥ ${q.seconds} с, радиус`; got = fmt(ch.got, 2); need = q.op === 'max' ? 'не сбивает' : 'не меньше ' + fmt(ch.need, 2);
    } else if (q.metric === 'wall') {
      label = `${cap(sName(q.structure))}: радиус разрушения`; got = fmt(ch.got, 2); need = q.op === 'max' ? 'не разрушает' : 'не меньше ' + fmt(ch.need, 2);
    } else {
      label = C.REQ[q.metric].label; got = fmt(ch.got, 2);
      if (q.metric === 'blastRadius' && q.op === 'max' && q.value === 0) { label = 'Радиус волны'; need = 'волны нет'; got = ch.got > 0 ? fmt(ch.got, 2) : 'волны нет'; }
      else if (q.metric === 'fireIntensity' && q.op === 'max' && q.value === 0) { label = 'Огонь'; need = 'без огня'; got = ch.got > 0 ? fmt(ch.got, 1) : 'нет'; }
      else need = (OP_RU[q.op || C.REQ[q.metric].dir] || '') + ' ' + fmt(ch.need, 2) + (q.op === 'eq' ? ` (±${fmt(ch.tol, 2)})` : '');
    }
    return `<li class="${ch.ok ? 'effect-good' : 'effect-bad'}">${ch.ok ? '✓' : '✗'} ${esc(label)}: получено ${esc(got)}, нужно ${esc(need)}</li>`;
  }

  function resultBlock(b, applyKey, title) {
    return `<h3>${title}</h3>
      ${b.checks.length ? '<ul class="reagent-effects-detail">' + b.checks.map(checkLine).join('') + '</ul>' : ''}
      <div class="ord-pinhead"><b>Состав</b> <button type="button" class="button" data-goal-apply="${applyKey}">Применить в сборщик</button></div>
      ${reagentCards(b.mix)}
      <div class="ord-stats">${C.specCard(D, casing(), b.stats, S.damp, cardOpts()).map(l => cell(l.label, esc(l.value), l.note)).join('')}${cell('Объём', fmt(b.volume, 0) + ' / ' + fmt(casing().vol, 0))}${cell('Трудоёмкость', fmt(b.effort, 1), 'количество × сложность получения')}</div>`;
  }

  function renderGoalResult() {
    const g = S.goal, box = $('#goal-result');
    if (g.busy && !g.compare) { box.innerHTML = '<p class="muted">Идёт подбор…</p>'; return; }
    if (g.compare) {
      if (g.busy) { box.innerHTML = '<p class="muted">Сравниваю корпуса…</p>'; return; }
      const rows = g.compare.slice().sort((a, b) => (b.feasible - a.feasible) || (a.best.effort - b.best.effort));
      g.compare = rows;
      box.innerHTML = '<h3>Корпуса под задачу</h3><div class="ord-table-wrap"><table class="ord-table"><thead><tr><th>Корпус</th><th>Итог</th><th>Объём</th><th>Трудоёмкость</th><th>Состав</th><th></th></tr></thead><tbody>'
        + rows.map((r, i) => `<tr><td>${esc(CASING_RU[r.casingId] || pretty(r.casingId))}</td><td>${r.feasible ? '✓ подходит' : '✗ не хватает'}</td><td>${fmt(r.best.volume, 0)} / ${fmt(D.casings[r.casingId].vol, 0)}</td><td>${fmt(r.best.effort, 1)}</td><td>${reagentCards(r.best.mix)}</td><td><button type="button" class="button button-outline button-small" data-goal-apply="cmp:${i}">Применить</button></td></tr>`).join('')
        + '</tbody></table></div><p class="muted">Сначала подходящие, затем по меньшей трудоёмкости.</p>';
      return;
    }
    const r = g.result;
    if (!r) { box.innerHTML = ''; return; }
    if (!r.best) { box.innerHTML = '<p class="effect-bad ord-note">Не найдено ни одного реагента под заданные ограничения. Выберите другую «Сложность получения» или уберите исключения.</p>'; return; }
    const b = r.best;
    let html = resultBlock(b, 'res:0', b.feasible ? '✓ Смесь найдена' : '✗ Все требования выполнить нельзя: ближайший вариант');
    if (b.feasible && g.obj.kind !== 'max' && g.maxSteps == null) {
      html += r.escalated
        ? `<p class="ord-note effect-bad">Самый дешёвый крафт нужного эффекта не даёт. Предложен более сложный вариант: ${esc(stepsText(r.neededSteps))}.</p>`
        : `<p class="muted ord-note">Это самый дешёвый вариант: ${esc(stepsText(r.neededSteps))}.</p>`;
    }
    if (!b.feasible && r.limits && r.limits.length) {
      html += '<p class="muted">Предел для этого корпуса: ' + r.limits.map(l => `${esc(C.REQ[l.metric].label)} — ${fmt(l.value, 2)}`).join('; ') + '. Попробуйте «Подобрать корпус».</p>';
    }
    if (r.cheaper) html += `<details class="ord-details"><summary>Что дал бы более дешёвый крафт (не подходит)</summary><div class="my-row"><div>✗ ${reagentCards(r.cheaper.mix)} <small class="muted">· объём ${fmt(r.cheaper.volume, 0)}, трудоёмкость ${fmt(r.cheaper.effort, 1)}</small></div><button type="button" class="button button-outline button-small" data-goal-apply="res:cheap">Применить</button></div><ul class="reagent-effects-detail">${r.cheaper.checks.filter(c => !c.ok).map(checkLine).join('')}</ul></details>`;
    if (r.alternatives.length) {
      html += '<details class="ord-details"><summary>Другие варианты (' + r.alternatives.length + ')</summary>' + r.alternatives.map((a, i) =>
        `<div class="my-row"><div>${a.feasible ? '✓' : '✗'} ${reagentCards(a.mix)} <small class="muted">· объём ${fmt(a.volume, 0)}, трудоёмкость ${fmt(a.effort, 1)}</small></div><button type="button" class="button button-outline button-small" data-goal-apply="res:${i + 1}">Применить</button></div>`).join('') + '</details>';
    }
    html += '<p class="muted ord-note">Если несколько реагентов задают тип огня, берётся последний в списке (как в игре). Найдено за ' + Math.round(r.ms) + ' мс на последней ступени, проверено смесей: ' + r.evaluations + '.</p>';
    box.innerHTML = html;
  }
})();
