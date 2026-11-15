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
      const dealt = blast + fire.total;
      const state = dealt >= target.dead ? 'dead' : (target.hasCrit && dealt >= target.crit) ? 'crit' : 'alive';
      return { blast, fire, dealt, state };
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

  if (typeof module !== 'undefined' && module.exports) { module.exports = OrdCalc; }
  root.OrdCalc = OrdCalc;
})(typeof window !== 'undefined' ? window : globalThis);
