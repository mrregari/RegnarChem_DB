/* Интерфейс раздела «Взрывное дело». Расчёты — в ordnance.js (OrdCalc). */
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

  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = (n, d = 1) => (Math.round(n * Math.pow(10, d)) / Math.pow(10, d)).toString().replace('.', ',');
  const $ = (sel, root) => (root || app).querySelector(sel);

  let D = null;
  const S = { casing: null, damp: false, mix: {}, target: null, dist: 2, secIn: 3, secAfter: 5,
    sx: null, sy: null, sz: null, mode: 'fill', fixed: 0, hm: 'power', cm: 'power', view: '3d', yaw: 0.7, pitch: 0.75, pin: null };

  const name = id => (D.names && D.names[id]) || id;
  const casing = () => D.casings[S.casing];
  const used = () => Object.values(S.mix).reduce((a, b) => a + b, 0);
  const stats = (mix) => C.stats(D, mix || S.mix, casing(), S.damp);

  // ─────────── загрузка ───────────
  fetch(app.dataset.src, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
    .then(r => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
    .then(data => { D = data; init(); })
    .catch(e => { app.innerHTML = '<p class="muted">Не удалось загрузить данные калькулятора: ' + esc(e.message) + '</p>'; });

  function init() {
    const fillable = Object.keys(D.casings).filter(k => !(D.nonFillable || []).includes(k));
    S.casing = fillable.includes('RMCM15GrenadeCasing') ? 'RMCM15GrenadeCasing' : fillable[0];
    S.target = D.targets[0] && D.targets[0].id;
    const ids = Object.keys(D.reagents);
    S.sx = ids.includes('RMCANFO') ? 'RMCANFO' : ids[0];
    S.sy = ids.includes('RMCCyclonite') ? 'RMCCyclonite' : ids[1];
    S.sz = ids.includes('RMCPhoron') ? 'RMCPhoron' : ids[2];
    S.mix = { RMCANFO: 100, RMCCyclonite: 80 };
    clampMix();
    app.innerHTML = layout(fillable);
    bind();
    bindSurfaceMouse();
    renderAll();
  }

  function layout(fillable) {
    const opt = (list, cur, label) => list.map(k => `<option value="${esc(k)}"${k === cur ? ' selected' : ''}>${esc(label(k))}</option>`).join('');
    const ids = Object.keys(D.reagents).sort((a, b) => name(a).localeCompare(name(b), 'ru'));
    const metrics = Object.keys(C.METRICS);
    return `
<section class="panel ord-panel"><h2>Сборщик смеси</h2>
  <div class="ord-controls">
    <label>Корпус<select id="ord-casing">${opt(fillable, S.casing, k => CASING_RU[k] || k)}</select></label>
    <label class="ord-check"><input type="checkbox" id="ord-damp"> Гаситель (спад ×2)</label>
    <label>Добавить реагент<select id="ord-add"></select></label>
    <button type="button" class="button button-outline button-small" id="ord-reset">Очистить</button>
  </div>
  <div id="ord-vol" class="ord-vol"></div>
  <div id="ord-mix" class="ord-mix"></div>
  <div id="ord-stats" class="ord-stats"></div>
  <div id="ord-warn" class="muted"></div>
</section>

<section class="panel ord-panel"><h2>Урон по дистанции</h2>
  <div class="ord-controls">
    <label>Цель<select id="ord-target">${opt(D.targets.map(t => t.id), S.target, k => D.targets.find(t => t.id === k).name)}</select></label>
    <label>Дистанция: <b id="ord-dist-v"></b> кл.<input type="range" id="ord-dist" min="0" max="20" step="0.5" value="${S.dist}"></label>
    <label>В огне: <b id="ord-in-v"></b> с<input type="range" id="ord-in" min="0" max="30" step="1" value="${S.secIn}"></label>
    <label>Горит после: <b id="ord-after-v"></b> с<input type="range" id="ord-after" min="0" max="30" step="1" value="${S.secAfter}"></label>
  </div>
  <div id="ord-outcome" class="ord-stats"></div>
  <canvas id="ord-chart" class="ord-canvas" height="220"></canvas>
</section>

<section class="panel ord-panel"><h2>Поверхность смесей (3 реагента)</h2>
  <div class="ord-controls">
    <label>По горизонтали<select id="sx">${opt(ids, S.sx, name)}</select></label>
    <label>По вертикали<select id="sy">${opt(ids, S.sy, name)}</select></label>
    <label>Третий реагент<select id="sz">${opt(ids, S.sz, name)}</select></label>
    <label>Как задан<select id="smode"><option value="fill">Заполняет остаток</option><option value="fixed">Фиксированное количество</option></select></label>
    <label id="sfixed-wrap" hidden>Количество: <b id="sfixed-v"></b><input type="range" id="sfixed" min="0" max="${casing().vol}" step="1" value="0"></label>
    <label>Высота по<select id="shm">${opt(metrics, S.hm, k => C.METRICS[k].label)}</select></label>
    <label>Цвет по<select id="scm">${opt(metrics, S.cm, k => C.METRICS[k].label)}</select></label>
    <label>Вид<select id="sview"><option value="3d">3D-поверхность</option><option value="2d">2D-карта</option></select></label>
  </div>
  <canvas id="ord-surf" class="ord-canvas ord-surf" height="380"></canvas>
  <div id="ord-pin" class="ord-stats"></div>
  <p class="muted">В 3D: тяните мышью для вращения, клик по поверхности закрепляет смесь. Если корпус не вмещает три реагента, область смесей сжимается.</p>
</section>

<section class="panel ord-panel"><h2>Готовые рецепты для корпуса</h2><div id="ord-recipes" class="ord-table-wrap"></div></section>`;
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

  function bind() {
    $('#ord-casing').onchange = e => { S.casing = e.target.value; clampMix(); $('#sfixed').max = casing().vol; renderAll(); };
    $('#ord-damp').onchange = e => { S.damp = e.target.checked; renderAll(); };
    $('#ord-reset').onclick = () => { S.mix = {}; S.pin = null; renderAll(); };
    $('#ord-add').onchange = e => { if (e.target.value) { S.mix[e.target.value] = Math.min(10, casing().vol - used()); clampMix(); renderAll(); } };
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
      renderStatsOnly(row, id);
    });
    app.addEventListener('click', e => {
      const rm = e.target.closest('[data-remove]');
      if (rm) { delete S.mix[rm.dataset.remove]; renderAll(); return; }
      const rec = e.target.closest('[data-recipe]');
      if (rec) { S.mix = Object.assign({}, D.recipes[+rec.dataset.recipe].mix); clampMix(); renderAll(); }
    });
    window.addEventListener('resize', () => { renderChart(); drawSurface(); });
  }

  function renderAll() {
    $('#ord-casing').value = S.casing;
    renderMix(); renderStats(); renderOutcome(); renderSurface(); renderRecipes();
  }

  // ─────────── сборщик ───────────
  function renderMix() {
    const vol = casing().vol, u = used();
    $('#ord-vol').innerHTML = `<div class="ord-bar"><i style="width:${Math.min(100, u / vol * 100)}%"></i></div><span>${fmt(u, 0)} / ${fmt(vol, 0)} ед.</span>`;
    const ids = Object.keys(S.mix).sort((a, b) => S.mix[b] - S.mix[a]);
    $('#ord-mix').innerHTML = ids.length ? ids.map(id => `
      <div class="ord-row" data-mix="${esc(id)}"><span class="ord-rname">${esc(name(id))}</span>
        <input type="range" min="0" max="${vol}" step="1" value="${S.mix[id]}" aria-label="${esc(name(id))}">
        <input type="number" min="0" max="${vol}" step="1" value="${S.mix[id]}" aria-label="Количество">
        <button type="button" class="button button-outline button-small" data-remove="${esc(id)}" aria-label="Убрать">✕</button></div>`).join('')
      : '<p class="muted">Корпус пуст: добавьте реагент.</p>';
    const rest = Object.keys(D.reagents).filter(k => !(k in S.mix)).sort((a, b) => name(a).localeCompare(name(b), 'ru'));
    $('#ord-add').innerHTML = '<option value="">— выбрать —</option>' + rest.map(k => `<option value="${esc(k)}">${esc(name(k))}</option>`).join('');
  }

  // Быстрое обновление при вводе: синхронизируем оба поля строки и пересчитываем без перерисовки списка.
  function renderStatsOnly(row, id) {
    row.querySelectorAll('input').forEach(i => { if (document.activeElement !== i) i.value = S.mix[id]; });
    const vol = casing().vol, u = used();
    $('#ord-vol').innerHTML = `<div class="ord-bar"><i style="width:${Math.min(100, u / vol * 100)}%"></i></div><span>${fmt(u, 0)} / ${fmt(vol, 0)} ед.</span>`;
    renderStats(); renderOutcome(); renderSurface(); renderRecipes();
  }

  function cell(label, value, extra) {
    return `<div class="ord-cell"><small>${esc(label)}</small><b>${value}</b>${extra ? `<em>${extra}</em>` : ''}</div>`;
  }

  function renderStats() {
    const st = stats(), c = casing();
    $('#ord-stats').innerHTML = [
      cell('Мощность', fmt(st.power, 0), `потолок корпуса ${fmt(c.maxP, 0)}`),
      cell('Спад', fmt(st.falloff, 1), `минимум ${fmt(c.minF, 0)}`),
      cell('Радиус волны', st.hasBlast ? fmt(st.blastRadius, 2) + ' кл.' : '—'),
      cell('Урон в эпицентре', st.hasBlast ? fmt(st.epicenter, 0) : '—'),
      cell('Осколки', fmt(st.shards, 0), `до ${c.shards}`),
      cell('Огонь: интенсивность', st.fireIntensity ? fmt(st.fireIntensity, 1) : '—'),
      cell('Огонь: длительность', st.fireIntensity ? fmt(st.fireDuration, 1) + ' с' : '—'),
      cell('Огонь: охват', st.fireIntensity ? st.reach + ' кл.' + (st.star ? ' ✶' : '') : '—', st.star ? 'огненная звезда' : ''),
      cell('Цвет пламени', st.flame ? `<span class="ord-swatch" style="background:${esc(st.flame)}"></span> ${esc(st.flame)}` : '—'),
    ].join('');
    const w = [];
    if (st.power > 0 && !st.hasBlast) w.push('Взрывной волны нет: радиус волны не превышает 1 клетки.');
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
      cell('Итого урона', `<span class="ord-state ord-${o.state}">${fmt(o.dealt, 0)}</span>`, `${STATE_RU[o.state]} · порог смерти ${fmt(t.dead, 0)}${t.hasCrit ? ', крит ' + fmt(t.crit, 0) : ''}`),
    ].join('');
    renderChart();
  }

  function renderChart() {
    const cv = $('#ord-chart'); if (!cv) return;
    const w = cv.width = cv.clientWidth || 600, h = cv.height = 220, g = cv.getContext('2d');
    const st = stats(), t = D.targets.find(x => x.id === S.target); if (!t) return;
    const maxD = Math.min(30, Math.max(6, Math.ceil(Math.max(st.blastRadius, st.reach) + 1)));
    const pts = []; let maxY = t.dead * 1.1;
    for (let d = 0; d <= maxD; d += 0.5) { const v = C.outcome(D, st, t, d, S.secIn, S.secAfter); pts.push([d, v.dealt]); maxY = Math.max(maxY, v.dealt); }
    const X = d => 36 + d / maxD * (w - 46), Y = v => h - 22 - v / maxY * (h - 34);
    const css = getComputedStyle(document.documentElement);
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
    const V = casing().vol, fixed = S.mode === 'fixed' ? Math.min(S.fixed, V) : 0, lim = V - fixed, cells = [];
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
    SURF = surfaceGrid(); drawSurface(); renderPin();
  }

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
    const scale = Math.min(w, h * 1.5) * 0.36;
    const proj = p => {
      const x = p.a / lim * 2 - 1, z = p.b / lim * 2 - 1, y = S.view === '3d' ? nz(p.h, hmin, hmax) * 1.3 : 0;
      const x1 = x * cy - z * sy, z1 = x * sy + z * cy, y1 = y * cp - z1 * sp, z2 = y * sp + z1 * cp;
      return { x: w / 2 + x1 * scale, y: h * 0.62 - y1 * scale, d: z2 };
    };
    if (S.view === '2d') {
      const side = Math.min(w - 20, h - 20), ox = (w - side) / 2, oy = 10, cell = side / N;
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
})();
