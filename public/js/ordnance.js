/*
 * Калькулятор боеприпасов (раздел «Взрывное дело»).
 * Формулы взяты из описания механики Ordnance форка Space Stories — Marine Corps Core
 * (данные: resources/data/ordnance/stories_cm.json, автор данных MikameO, GPL-3.0).
 * Код написан отдельно; чистые функции расчёта вынесены в OrdCalc и покрыты тестом на Node.
 */
(function (root) {
  'use strict';

  const clamp = (v, lo, hi) => Math.min(Math.max(v, lo), hi);

  // ───────────────────────── расчёт ─────────────────────────
  const OrdCalc = {
    clamp,

    engine(power, falloff, F) {
      if (power <= 0 || falloff <= 0) return { radius: 0, maxIntensity: 0, totalIntensity: 0 };
      const maxIntensity = power / F.intensityDivisor;
      const slope = Math.max(falloff / F.intensityDivisor, F.minSlope);
      const radius = maxIntensity / slope;
      return { radius, maxIntensity, totalIntensity: Math.PI / 3 * slope * Math.pow(Math.max(0, radius - 1), 3) };
    },

    /** mix: {reagentId: количество}; casing: запись из data.casings; damp: гаситель (спад ×2). */
    stats(D, mix, casing, damp) {
      const F = D.formula;
      let power = 0, falloff = casing.base, fi = 0, fd = 0, fr = 0, shards = 0, fireEntity = F.defaultFire;
      let cr = 0, cg = 0, cb = 0, cw = 0;
      for (const id in mix) {
        const qty = mix[id];
        const spec = D.reagents[id];
        if (!(qty > 0) || !spec) continue;
        if (spec.explosive) { power += qty * spec.power; falloff += qty * spec.falloff; }
        fi += qty * spec.i; fd += qty * spec.d; fr += qty * spec.r;
        if (spec.color && spec.colorWeight > 0) {
          const w = Math.max(qty, 1) * spec.colorWeight, n = parseInt(spec.color.slice(1), 16);
          cr += ((n >> 16) & 255) * w; cg += ((n >> 8) & 255) * w; cb += (n & 255) * w; cw += w;
        }
        if (id === F.ironReagent) shards += Math.floor(qty * F.shardsPerUnit);
        if (spec.fireEntity) fireEntity = spec.fireEntity;
      }
      if (power <= 0) shards = 0;
      power = Math.min(power, casing.maxP);
      falloff = Math.max(falloff, casing.minF);
      if (damp) falloff *= 2;
      shards = Math.min(shards, casing.shards);
      if (fi > 0) {
        fi = clamp(fi, casing.fi[0], casing.fi[1]);
        fd = clamp(fd, casing.fd[0], casing.fd[1]);
        fr = clamp(fr, casing.fr[0], casing.fr[1]);
      } else { fi = fd = fr = 0; }
      const eng = OrdCalc.engine(power, falloff, F);
      const star = !!casing.star && fi > F.starIntensity;
      const reach = star ? Math.min(Math.round(fr * 1.5), casing.fr[1]) : Math.floor(fr);
      const hex = v => Math.round(clamp(v, 0, 255)).toString(16).padStart(2, '0');
      return {
        power, falloff, shards, fireIntensity: fi, fireDuration: fd, fireRadius: fr, star, reach, fireEntity,
        blastRadius: eng.radius, hasBlast: eng.totalIntensity > 0,
        epicenter: F.damagePerIntensity * eng.maxIntensity,
        flame: cw > 0 ? '#' + hex(cr / cw) + hex(cg / cw) + hex(cb / cw) : null,
      };
    },

    blastAt(D, st, dist) {
      const F = D.formula;
      if (st.power <= 0 || st.falloff <= 0) return 0;
      const top = st.power / F.intensityDivisor, slope = Math.max(st.falloff / F.intensityDivisor, F.minSlope);
      return F.damagePerIntensity * Math.max(0, top - slope * dist);
    },

    /** Огонь: контакт + время в пламени + горение после выхода (тик 1 с). */
    fire(D, st, target, dist, secIn, secAfter) {
      const F = D.formula, none = { contact: 0, inside: 0, after: 0, total: 0, caught: false };
      if (st.fireIntensity <= 0 || dist > st.reach) return none;
      const fire = (D.fires || {})[st.fireEntity] || (D.fires || {})[F.defaultFire];
      if (!fire) return none;
      if (target.fireImmune && !fire.bypass) return none;
      const contact = fire.contactHeat || 0;
      if (target.igniteImmune && !fire.bypass) return { contact, inside: 0, after: 0, total: contact, caught: true };
      const I = st.fireIntensity, Dur = st.fireDuration, heat = target.fireHeat || 1;
      const stacks = Math.min(Dur, fire.maxStacks, F.fireMaxStacks);
      const rate = s => I * (s / Dur * F.fireBurnSpan + F.fireBurnFloor) * heat / F.fireBurnDivisor;
      const inside = Math.min(secIn, Dur) * (rate(stacks) + I * (fire.tileHeat || 0) / F.fireTileDivisor);
      let after = 0;
      for (let s = 0; s < secAfter; s++) {
        const left = stacks - F.fireStackDecay * s;
        if (left <= 0) break;
        after += rate(left);
      }
      return { contact, inside, after, total: contact + inside + after, caught: true };
    },

    outcome(D, st, target, dist, secIn, secAfter) {
      const blast = OrdCalc.blastAt(D, st, dist) * target.coefficient;
      const fire = OrdCalc.fire(D, st, target, dist, secIn, secAfter);
      const F = D.formula;
      const maxRange = F.shrapnelMaxRange || 8;
      const shardCount = dist <= maxRange ? st.shards : 0;
      const shrapnel = {
        count: shardCount,
        damagePerHit: F.shrapnelDamage || 25,
        armorPen: F.shrapnelArmorPen || 20,
        maxRange,
        maxDamage: shardCount * (F.shrapnelDamage || 25),
      };
      // Осколки летят в случайных направлениях: верхний предел не является гарантированным уроном.
      // Он показывается отдельно и не прибавляется к гарантированному урону взрыва/огня.
      const dealt = blast + fire.total;
      const state = dealt >= target.dead ? 'dead' : (target.hasCrit && dealt >= target.crit) ? 'crit' : 'alive';
      return { blast, fire, shrapnel, dealt, state };
    },

    /** Показатели для осей поверхности смесей. */
    METRICS: {
      power: { label: 'Мощность', get: s => s.power },
      falloff: { label: 'Спад волны', get: s => s.falloff },
      blastRadius: { label: 'Радиус волны (клеток)', get: s => s.hasBlast ? s.blastRadius : 0 },
      epicenter: { label: 'Урон в эпицентре', get: s => s.epicenter },
      shards: { label: 'Осколки', get: s => s.shards },
      fireIntensity: { label: 'Интенсивность огня', get: s => s.fireIntensity },
      fireDuration: { label: 'Длительность горения (с)', get: s => s.fireDuration },
      reach: { label: 'Охват огня (клеток)', get: s => s.reach },
    },
  };


  // ───────────────────────── подбор под желаемый эффект ─────────────────────────
  // Требования ограничивают итоговые показатели смеси, цель оптимизации выбирает лучшую из подходящих смесей.
  // Показатели линейны по количествам реагентов (кроме радиуса волны и урона по цели), поэтому работает
  // многостартовый спуск по целым количествам с обменами между реагентами и уменьшением шага.
  OrdCalc.REQ = {
    power: { label: 'Мощность', dir: 'min', tol: 1, get: s => s.power },
    falloff: { label: 'Спад', dir: 'max', tol: 1, get: s => s.falloff },
    blastRadius: { label: 'Радиус волны, кл.', dir: 'min', tol: 0.05, get: s => (s.hasBlast ? s.blastRadius : 0) },
    epicenter: { label: 'Урон в эпицентре', dir: 'min', tol: 2, get: s => s.epicenter },
    shards: { label: 'Осколки', dir: 'min', tol: 0.5, get: s => s.shards },
    fireIntensity: { label: 'Интенсивность огня', dir: 'min', tol: 0.5, get: s => s.fireIntensity },
    reach: { label: 'Охват огня, кл.', dir: 'min', tol: 0.5, get: s => s.reach },
    fireDuration: { label: 'Длительность горения, с', dir: 'min', tol: 0.5, get: s => s.fireDuration },
    knockdown: { label: 'Сбивание с ног, радиус (кл.)', dir: 'min', tol: 0.05, get: (s, D, r) => OrdCalc.knockdownRadius(D, s, (r && r.seconds) || D.formula.knockdownSeconds, (r && r.target) || D.formula.knockdownRef) },
    wall: { label: 'Разрушение конструкции, радиус (кл.)', dir: 'min', tol: 0.05, get: (s, D, r) => OrdCalc.structureRadius(D, s, (r && r.structure) || D.formula.wallRef) },
  };

  // ── сбивание с ног и разрушение конструкций ──
  function roundHalfEven(x) { const r = Math.round(x); return (Math.abs(x % 1) === 0.5 && r % 2 !== 0) ? r - 1 : r; }

  /** Расстояние, до которого взрыв ещё наносит «сырой» урон raw (до множителя цели). */
  OrdCalc.radiusWhere = function (D, st, raw) {
    const F = D.formula;
    if (st.power <= 0 || st.falloff <= 0) return 0;
    const top = st.power / F.intensityDivisor, need = raw / F.damagePerIntensity;
    if (top < need) return 0;
    return (top - need) / Math.max(st.falloff / F.intensityDivisor, F.minSlope);
  };

  /** Сколько секунд цель лежит после удара силой dealt (уже умноженной на коэффициент цели). */
  OrdCalc.knockSeconds = function (D, dealt, target) {
    const F = D.formula;
    if (!(F.stunScale > 0)) return 0;
    const factor = Math.min(F.stunCap, roundHalfEven(dealt * F.stunScale) / 2);
    if (factor > 0 && target.weak) return factor / F.stunWeakDivisor;
    if (factor > F.stunStrongGate) return factor / F.stunStrongDivisor;
    return 0;
  };

  /** До какой дистанции цель лежит не меньше seconds секунд (0 — вообще не сбивает). */
  OrdCalc.knockdownRadius = function (D, st, seconds, targetId) {
    const F = D.formula, t = D.targets.find(x => x.id === targetId) || D.targets.find(x => x.id === F.knockdownRef);
    if (!t || !(F.stunScale > 0)) return 0;
    let n;
    if (t.weak) n = Math.ceil(seconds * F.stunWeakDivisor * 2 - 1e-9);
    else n = Math.max(Math.ceil(seconds * F.stunStrongDivisor * 2 - 1e-9), Math.floor(F.stunStrongGate * 2) + 1);
    if (n / 2 > F.stunCap) return 0;
    return OrdCalc.radiusWhere(D, st, (n - 0.5) / F.stunScale / t.coefficient);
  };

  OrdCalc.structureRadius = function (D, st, id) {
    const s = (D.structures || []).find(x => x.id === id);
    return s ? OrdCalc.radiusWhere(D, st, s.hp / s.coefficient) : 0;
  };

  const nowMs = () => (typeof performance !== 'undefined' ? performance.now() : Date.now());
  function rngFor(seed) {
    let a = seed >>> 0;
    return function () { a = (a + 0x6D2B79F5) >>> 0; let t = a; t = Math.imul(t ^ (t >>> 15), t | 1); t ^= t + Math.imul(t ^ (t >>> 7), t | 61); return ((t ^ (t >>> 14)) >>> 0) / 4294967296; };
  }

  /** Оценка одного требования: {got, need, ok, rel} (rel > 0 — насколько не хватает, в долях нормы). */
  OrdCalc.measure = function (D, st, req) {
    if (req.metric === 'kill') {
      const t = D.targets.find(x => x.id === req.target);
      if (!t) return { got: 0, need: 1, ok: false, rel: 1 };
      const need = (req.level === 'crit' && t.hasCrit) ? t.crit : t.dead;
      const got = OrdCalc.outcome(D, st, t, req.dist || 0, req.secIn || 0, req.secAfter || 0).dealt;
      return { got, need, ok: got >= need, rel: Math.max(0, (need - got) / need) };
    }
    if (req.metric === 'shape') {
      const got = st.star ? 'star' : 'diamond', ok = got === req.value;
      return { got, need: req.value, ok, rel: ok ? 0 : 1 };
    }
    const spec = OrdCalc.REQ[req.metric];
    const got = spec.get(st, D, req), op = req.op || spec.dir;
    const v = req.value, norm = Math.max(Math.abs(v), 1);
    if (op === 'eq') {
      const tol = req.tol != null ? req.tol : (spec.tol != null ? spec.tol : 0.5), d = Math.abs(got - v);
      return { got, need: v, op, tol, ok: d <= tol + 1e-9, rel: Math.max(0, (d - tol) / norm) };
    }
    if (op === 'min') return { got, need: v, op, ok: got >= v - 1e-9, rel: Math.max(0, (v - got) / norm) };
    return { got, need: v, op: 'max', ok: got <= v + 1e-9, rel: Math.max(0, (got - v) / norm) };
  };

  /** Сокращает перебор до реагентов, влияющих на нужные оси (ядро взрыва, огонь, осколки). */
  OrdCalc.pool = function (D, reqs, obj, exclude, onlyObtainable, maxSteps) {
    const axes = new Set();
    const note = m => {
      if (['power', 'blastRadius', 'epicenter', 'falloff', 'knockdown', 'wall'].includes(m)) axes.add('blast');
      if (m === 'shape') axes.add('fi');
      if (m === 'shards') { axes.add('blast'); axes.add('iron'); }
      if (m === 'fireIntensity') axes.add('fi');
      if (m === 'fireDuration') axes.add('fd');
      if (m === 'reach') axes.add('fr');
      if (m === 'kill') { axes.add('blast'); axes.add('fi'); axes.add('fd'); axes.add('fr'); }
    };
    reqs.forEach(r => note(r.metric));
    if (obj && obj.kind === 'max') note(obj.metric);
    if (!axes.size) axes.add('blast');
    const ex = exclude || new Set();
    const ids = Object.keys(D.reagents).filter(id => !ex.has(id) && (!onlyObtainable || D.reagents[id].obtainable === true)
      && (maxSteps == null || (D.reagents[id].steps || []).length <= maxSteps));
    const R = id => D.reagents[id];
    const top = (list, key, n) => list.slice().sort((a, b) => key(b) - key(a)).slice(0, n);
    const out = new Set();
    const exp = ids.filter(id => R(id).explosive);
    if (axes.has('blast')) {
      top(exp, id => R(id).power, 5).forEach(id => out.add(id));
      top(exp, id => -R(id).falloff, 4).forEach(id => out.add(id));
      top(exp, id => R(id).power / Math.max(0.5, R(id).effort), 3).forEach(id => out.add(id));
    }
    if (axes.has('fi')) top(ids, id => R(id).i, 5).forEach(id => out.add(id));
    if (axes.has('fd')) top(ids, id => R(id).d, 4).forEach(id => out.add(id));
    if (axes.has('fr')) top(ids, id => R(id).r, 4).forEach(id => out.add(id));
    if (axes.has('fi') || axes.has('fd') || axes.has('fr')) {
      // дешёвые источники огня по отношению к вкладу
      top(ids, id => (R(id).i + R(id).d + R(id).r) / Math.max(0.5, R(id).effort), 4).forEach(id => out.add(id));
    }
    if (axes.has('iron') && ids.includes(D.formula.ironReagent)) out.add(D.formula.ironReagent);
    return Array.from(out);
  };

  /**
   * Подбор смеси под требования.
   * reqs: [{metric, value}] или [{metric:'kill', target, dist, secIn, secAfter, level}]
   * obj: {kind:'volume'} | {kind:'effort'} | {kind:'max', metric}
   * opts: {budgetMs, seed, exclude:Set, onlyObtainable}
   */
  OrdCalc.solve = function (D, casing, damp, reqs, obj, opts) {
    opts = opts || {};
    const timed = opts.starts == null;
    const t0 = nowMs(), deadline = timed ? t0 + (opts.budgetMs || 350) : Infinity;
    const rng = rngFor(opts.seed || 12345);
    const ids = OrdCalc.pool(D, reqs, obj, opts.exclude, opts.onlyObtainable !== false, opts.maxSteps);
    if (!ids.length) return { best: null, alternatives: [], evaluations: 0, ms: 0, pool: ids };
    const vol = casing.vol;
    let evals = 0;
    const effort = id => D.reagents[id].effort || 0;
    const total = m => { let s = 0; for (const k in m) s += m[k]; return s; };
    const objective = (mix, st) => {
      const v = total(mix); let e = 0; for (const k in mix) e += mix[k] * effort(k);
      if (obj.kind === 'effort') return e + 1e-4 * v;
      if (obj.kind === 'max') return -OrdCalc.REQ[obj.metric].get(st) + 1e-4 * v + 1e-6 * e;
      return v + 1e-4 * e;
    };
    // фиксированный порядок реагентов (порядок пула): тип огня берётся по последнему реагенту, поэтому порядок важен
    const ordered = mix => { const o = {}; for (const k of ids) if (mix[k] > 0) o[k] = mix[k]; return o; };
    const evalMix = mix => {
      evals++;
      const st = OrdCalc.stats(D, ordered(mix), casing, damp);
      let viol = 0;
      for (const r of reqs) viol += OrdCalc.measure(D, st, r).rel;
      const f = objective(mix, st);
      return { st, viol, f, score: viol > 1e-12 ? 1e6 * viol + f : f };
    };
    const clean = m => ordered(m);
    const supportKey = m => Object.keys(clean(m)).sort().join('+');

    function climb(start) {
      let cur = Object.assign({}, start), cs = evalMix(cur);
      for (const step of [32, 16, 8, 4, 2, 1]) {
        let improved = true, guard = 0;
        while (improved && guard++ < 200 && nowMs() < deadline + 400) {
          improved = false;
          const order = ids.slice().sort(() => rng() - 0.5);
          for (const a of order) {
            // добавить
            if (total(cur) + step <= vol) {
              const n = Object.assign({}, cur); n[a] = (n[a] || 0) + step;
              const r = evalMix(n); if (r.score < cs.score - 1e-9) { cur = n; cs = r; improved = true; }
            }
            // убавить
            if ((cur[a] || 0) >= step) {
              const n = Object.assign({}, cur); n[a] -= step;
              const r = evalMix(n); if (r.score < cs.score - 1e-9) { cur = n; cs = r; improved = true; }
            }
            // обмен a -> b
            if ((cur[a] || 0) >= step) {
              for (const b of order) {
                if (b === a) continue;
                const n = Object.assign({}, cur); n[a] -= step; n[b] = (n[b] || 0) + step;
                const r = evalMix(n); if (r.score < cs.score - 1e-9) { cur = n; cs = r; improved = true; break; }
              }
            }
          }
        }
      }
      return { mix: clean(cur), res: cs };
    }

    const found = new Map(); // лучшие локальные оптимумы по составу
    const keep = r => {
      const key = supportKey(r.mix);
      if (!found.has(key) || r.res.score < found.get(key).res.score) found.set(key, r);
    };
    const seeds = [];
    ids.forEach(a => seeds.push({ [a]: Math.round(vol * 0.5) }));
    const topIds = ids.slice(0, 8);
    for (let i = 0; i < topIds.length; i++) for (let j = i + 1; j < topIds.length; j++) seeds.push({ [topIds[i]]: Math.round(vol * 0.35), [topIds[j]]: Math.round(vol * 0.25) });
    let idx = 0, randomLeft = timed ? Infinity : opts.starts, started = 0;
    while (timed ? nowMs() < deadline : (idx < seeds.length || randomLeft > 0)) {
      let seed;
      if (idx < seeds.length) seed = seeds[idx++];
      else {
        randomLeft--;
        seed = {}; const k = 2 + Math.floor(rng() * 3); const budget = vol * (0.3 + rng() * 0.7);
        for (let i = 0; i < k; i++) seed[ids[Math.floor(rng() * ids.length)]] = Math.round(budget / k * (0.5 + rng()));
      }
      const sum = total(seed);
      if (sum > vol) for (const k in seed) seed[k] = Math.floor(seed[k] * vol / sum);
      keep(climb(seed));
      if (timed && ++started > seeds.length + 400) break;
    }
    const all = Array.from(found.values()).sort((a, b) => a.res.score - b.res.score);
    const pack = r => {
      const st = OrdCalc.stats(D, r.mix, casing, damp); // r.mix уже в порядке пула
      const checks = reqs.map(q => Object.assign({ req: q }, OrdCalc.measure(D, st, q)));
      const volume = total(r.mix); let e = 0; for (const k in r.mix) e += r.mix[k] * effort(k);
      return { mix: r.mix, stats: st, checks, feasible: checks.every(c => c.ok), volume, effort: e };
    };
    const best = all.length ? pack(all[0]) : null;
    return { best, alternatives: all.slice(1, 4).map(pack), evaluations: evals, ms: nowMs() - t0, pool: ids };
  };

  /** Предельное значение показателя для корпуса (если требование недостижимо, показываем, что возможно). */
  OrdCalc.maxAchievable = function (D, casing, damp, metric, opts) {
    const r = OrdCalc.solve(D, casing, damp, [], { kind: 'max', metric }, Object.assign({ budgetMs: 150 }, opts || {}));
    return r.best ? { value: OrdCalc.REQ[metric].get(r.best.stats), mix: r.best.mix } : null;
  };

  /** Минимальное значение спада (для требования «спад не больше»): ограничено корпусом. */
  OrdCalc.fillableCasings = function (D) { return Object.keys(D.casings).filter(k => !(D.nonFillable || []).includes(k)); };


  // ───────────────────────── поиск «сначала самое дешёвое» ─────────────────────────
  /** Ступени сложности получения: длина цепочки синтеза реагента (0 — базовые, без реакций). */
  OrdCalc.TIERS = [0, 2, 4, 6, 10];

  OrdCalc.stepsUsed = function (D, mix) {
    let m = 0;
    for (const k in mix) if (mix[k] > 0) m = Math.max(m, ((D.reagents[k] || {}).steps || []).length);
    return m;
  };

  /**
   * Сначала ищет самую дешёвую смесь из простых реагентов; если эффект так получить нельзя,
   * переходит на следующую ступень сложности. Для целей «максимум…» используются все реагенты сразу.
   * Результат: как у solve, плюс tierLog, neededSteps, escalated (нужен крафт сложнее SIMPLE_STEPS) и cheaper (лучшая попытка на простых ступенях).
   */
  OrdCalc.SIMPLE_STEPS = 4; // «простой» крафт: цепочка не длиннее, чем у АНФО

  OrdCalc.solveAuto = function (D, casing, damp, reqs, obj, opts) {
    opts = opts || {};
    const tiers = opts.maxSteps != null ? [opts.maxSteps] : (obj.kind === 'max' ? [undefined] : OrdCalc.TIERS);
    const per = Math.max(120, Math.floor((opts.budgetMs || 600) / tiers.length));
    const log = []; let last = null, simple = null;
    for (const t of tiers) {
      const r = OrdCalc.solve(D, casing, damp, reqs, obj, Object.assign({}, opts, { maxSteps: t, budgetMs: per }));
      log.push({ maxSteps: t, feasible: !!(r.best && r.best.feasible) });
      if (t !== undefined && t <= OrdCalc.SIMPLE_STEPS && r.best) simple = r; // лучшая попытка на простых ступенях
      last = r;
      if (r.best && r.best.feasible) {
        r.tierLog = log; r.neededSteps = OrdCalc.stepsUsed(D, r.best.mix);
        r.escalated = tiers.length > 1 && r.neededSteps > OrdCalc.SIMPLE_STEPS;
        r.cheaper = (r.escalated && simple && simple.best) ? simple.best : null;
        return r;
      }
    }
    last.tierLog = log; last.neededSteps = last.best ? OrdCalc.stepsUsed(D, last.best.mix) : 0; last.escalated = false;
    last.cheaper = null;
    return last;
  };

  // ───────────────────────── карточка характеристик ─────────────────────────
  const DMG_RU = { Blunt: 'дробящий', Heat: 'ожоги', Slash: 'режущий', Piercing: 'колющий', Shock: 'электрический', Cold: 'холодовой', Poison: 'токсины', Caustic: 'едкий' };
  const num = (n, d) => (Math.round(n * Math.pow(10, d)) / Math.pow(10, d)).toString().replace('.', ',');
  function cap(t) { return t.charAt(0).toUpperCase() + t.slice(1); }

  /**
   * Строки карточки: {key, label, value, note}.
   * opts: {knockSeconds, knockTarget, wall, structureNames}
   */
  OrdCalc.specCard = function (D, casing, st, damp, opts) {
    opts = opts || {}; const F = D.formula, sn = opts.structureNames || {};
    const secs = opts.knockSeconds || F.knockdownSeconds, kt = opts.knockTarget || F.knockdownRef;
    const lines = [];
    lines.push({ key: 'power', label: 'Мощность', value: num(st.power, 1), note: (st.power >= casing.maxP ? 'на потолке корпуса ' : 'потолок ') + num(casing.maxP, 0) });
    lines.push({ key: 'falloff', label: 'Спад', value: num(st.falloff, 1), note: st.falloff <= casing.minF ? 'на нижнем пределе ' + num(casing.minF, 0) : 'база ' + num(casing.base, 0) + (damp ? ', с гасителем' : '') });
    lines.push({ key: 'blast', label: 'Радиус волны', value: st.hasBlast ? num(st.blastRadius, 2) + ' кл.' : 'волны нет', note: st.hasBlast ? '' : 'радиус ≤ 1: осколки и огонь всё равно срабатывают' });
    const types = Object.keys(F.damageTypes || {}).map(k => DMG_RU[k] || k);
    lines.push({ key: 'epicenter', label: 'Урон в эпицентре', value: num(st.epicenter, 0), note: types.length ? types.join(' + ') + ' в центре' : '' });
    lines.push({ key: 'shards', label: 'Осколки', value: String(st.shards), note: (st.shards >= casing.shards ? 'на пределе корпуса ' : 'предел ') + casing.shards });
    lines.push({ key: 'fire', label: 'Огонь', value: st.fireIntensity ? `${num(st.fireIntensity, 1)} / ${st.reach} / ${num(st.fireDuration, 0)} с` : 'нет',
      note: st.fireIntensity ? (st.star ? 'звезда: лучи ' + st.reach + ' кл.' : 'ромб') : '' });
    const kd = OrdCalc.knockdownRadius(D, st, secs, kt);
    lines.push({ key: 'knock', label: 'Сбивает с ног', value: kd > 0 ? num(kd, 1) + ' кл.' : 'нет', note: 'цель на земле ≥' + num(secs, 0) + ' с' });
    const wall = (D.structures || []).find(x => x.id === (opts.wall || F.wallRef));
    if (wall) {
      const r = OrdCalc.structureRadius(D, st, wall.id);
      const others = (D.structures || []).filter(x => x !== wall && OrdCalc.structureRadius(D, st, x.id) > 0).map(x => (sn[x.id] || x.name) + ' ' + num(OrdCalc.structureRadius(D, st, x.id), 1)).join(' · ');
      lines.push({ key: 'wall', label: sn[wall.id] ? cap(sn[wall.id]) : 'Смоляные стены', value: r > 0 ? num(r, 1) + ' кл.' : 'нет', note: others });
    }
    return lines;
  };


  // ───────────────────────── древо синтеза ─────────────────────────
  // craft: {recipes: {id: {out, in:{id:кол-во}, cat?, minTemp?, maxTemp?, mixer?, src?}}, base: {id:{dispenser, base}}, names}
  // Количества в рецепте — на одну реакцию: из in получается out единиц продукта; катализатор не расходуется.

  /** Дерево для одного реагента: сколько реакций и каких ингредиентов нужно, чтобы получить amount единиц. */
  OrdCalc.craftTree = function (craft, id, amount, path) {
    path = path || [];
    const r = craft.recipes[id], b = craft.base && craft.base[id];
    const fromDispenser = !!(b && b.dispenser);
    const node = { id, need: amount, base: fromDispenser || !r, dispenser: fromDispenser };
    if (fromDispenser || !r) { node.unknown = !(b && (b.dispenser || b.base)); return node; }
    if (path.includes(id) || path.length > 14) { node.base = true; node.unknown = true; return node; }
    node.batches = Math.ceil(amount / r.out - 1e-9);
    node.out = r.out; node.produced = node.batches * r.out; node.surplus = node.produced - amount;
    ['minTemp', 'maxTemp', 'mixer', 'cat', 'src'].forEach(k => { if (r[k] != null) node[k] = r[k]; });
    node.inputs = Object.keys(r.in).map(k => OrdCalc.craftTree(craft, k, node.batches * r.in[k], path.concat(id)));
    return node;
  };

  /**
   * Общий план: общие промежуточные реагенты считаются один раз (партии округляются по суммарной потребности).
   * demand: {id: нужно единиц}. Возвращает steps (от простого к сложному), base (итого базовых), unknown.
   */
  OrdCalc.craftPlan = function (craft, demand) {
    const need = {}; Object.keys(demand).forEach(k => { need[k] = (need[k] || 0) + demand[k]; });
    const order = [], seen = {};
    const visit = id => {
      if (seen[id]) return; seen[id] = 1;
      const r = craft.recipes[id], b = craft.base && craft.base[id];
      if (r && !(b && b.dispenser)) Object.keys(r.in).forEach(visit);
      order.push(id);
    };
    Object.keys(demand).forEach(visit);
    order.reverse(); // сначала продукты, потом их ингредиенты: к моменту обработки реагента вся потребность уже накоплена
    const steps = [], base = {}, unknown = [];
    for (const id of order) {
      const n = need[id] || 0, r = craft.recipes[id], b = craft.base && craft.base[id];
      if ((b && b.dispenser) || !r) { base[id] = n; if (!(b && (b.dispenser || b.base))) unknown.push(id); continue; }
      const batches = Math.ceil(n / r.out - 1e-9), inputs = {};
      Object.keys(r.in).forEach(k => { inputs[k] = batches * r.in[k]; need[k] = (need[k] || 0) + inputs[k]; });
      const st = { id, need: n, batches, out: r.out, produced: batches * r.out, surplus: batches * r.out - n, inputs };
      ['minTemp', 'maxTemp', 'mixer', 'cat', 'src'].forEach(k => { if (r[k] != null) st[k] = r[k]; });
      steps.push(st);
    }
    steps.reverse();
    return { steps, base, unknown, need };
  };


  // ───────────────────────── симуляция на местности ─────────────────────────
  /** Клетки, охваченные огнём: ромб (|dx|+|dy| ≤ r) или схематичная «звезда» из 8 лучей длиной r. */
  OrdCalc.fireTiles = function (st) {
    const set = new Set();
    if (!(st.fireIntensity > 0)) return set;
    const r = Math.floor(st.reach);
    if (st.star) {
      for (let k = 0; k <= r; k++) for (const [sx, sy] of [[1, 0], [-1, 0], [0, 1], [0, -1], [1, 1], [1, -1], [-1, 1], [-1, -1]]) set.add((k * sx) + ',' + (k * sy));
    } else {
      for (let dx = -r; dx <= r; dx++) for (let dy = -r; dy <= r; dy++) if (Math.abs(dx) + Math.abs(dy) <= r) set.add(dx + ',' + dy);
    }
    return set;
  };

  /**
   * Карта урона вокруг боеприпаса на открытой местности (без стен): расстояние считается между центрами клеток по прямой.
   * Возвращает {R, cells:[{dx,dy,d,blast,fire,dealt,state,inFire}], fireCount, stateCount}.
   */
  OrdCalc.simulate = function (D, st, target, secIn, secAfter, R) {
    const fire = OrdCalc.fireTiles(st), cells = [], count = { alive: 0, crit: 0, dead: 0 };
    for (let dx = -R; dx <= R; dx++) for (let dy = -R; dy <= R; dy++) {
      const d = Math.hypot(dx, dy), inFire = fire.has(dx + ',' + dy);
      const blast = OrdCalc.blastAt(D, st, d) * target.coefficient;
      const f = inFire ? OrdCalc.fire(D, st, target, 0, secIn, secAfter) : { total: 0 };
      const dealt = blast + f.total;
      const state = dealt >= target.dead ? 'dead' : (target.hasCrit && dealt >= target.crit) ? 'crit' : 'alive';
      if (dealt > 0) count[state]++;
      cells.push({ dx, dy, d, blast, fire: f.total, dealt, state, inFire });
    }
    return { R, cells, fireCount: fire.size, stateCount: count };
  };

  if (typeof module !== 'undefined' && module.exports) { module.exports = OrdCalc; }
  root.OrdCalc = OrdCalc;
})(typeof window !== 'undefined' ? window : globalThis);
