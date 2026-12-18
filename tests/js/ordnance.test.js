// Запуск: node tests/js/ordnance.test.js (зависимостей нет). Проверяет расчёт и подбор под желаемый эффект.
import assert from 'node:assert';
import { createRequire } from 'node:module';
import '../../public/js/ordnance.js';

// Игровой модуль публикует OrdCalc глобально, а JSON читаем через загрузчик Node.js.
const require = createRequire(import.meta.url);
const C = globalThis.OrdCalc;
const D = require('../../resources/data/ordnance/stories_cm.json');
const casing = id => D.casings[id];
const M15 = casing('RMCM15GrenadeCasing'), MORTAR = casing('RMC80mmMortarWarhead');
const total = m => Object.values(m).reduce((a, b) => a + b, 0);
let passed = 0;
const test = (name, fn) => { try { fn(); passed++; console.log('ok   ' + name); } catch (e) { console.error('FAIL ' + name + '\n     ' + e.message); process.exitCode = 1; } };

// ── расчёт: контрольные значения из описания механики ──
test('M15: 100 АНФО + 80 циклонита → мощность 220, радиус 7,86', () => {
  const s = C.stats(D, { RMCANFO: 100, RMCCyclonite: 80 }, M15, false);
  assert.strictEqual(s.power, 220); assert.strictEqual(+s.blastRadius.toFixed(2), 7.86);
});
test('M15: 144 АНФО + 36 циклонита → мощность 198, радиус 7,92 (спад упёрся в минимум)', () => {
  const s = C.stats(D, { RMCANFO: 144, RMCCyclonite: 36 }, M15, false);
  assert.strictEqual(s.power, 198); assert.strictEqual(+s.blastRadius.toFixed(2), 7.92);
});
test('миномёт: 240 циклонита → мощность 360, радиус 10,59', () => {
  const s = C.stats(D, { RMCCyclonite: 240 }, MORTAR, false);
  assert.strictEqual(s.power, 360); assert.strictEqual(+s.blastRadius.toFixed(2), 10.59);
});

// ── подбор ──
const OPT = { starts: 60, seed: 7 };
test('максимум радиуса M15: уложились в объём корпуса и не хуже 8,4', () => {
  const r = C.solve(D, M15, false, [], { kind: 'max', metric: 'blastRadius' }, OPT);
  assert.ok(r.best, 'решение найдено'); assert.ok(total(r.best.mix) <= M15.vol, 'объём ' + total(r.best.mix));
  assert.ok(r.best.stats.blastRadius >= 8.4, 'радиус ' + r.best.stats.blastRadius);
});
test('потолок огня 30/32/6 в M15 за разумный объём из реагентов с цепочкой до 4 шагов', () => {
  const reqs = [{ metric: 'fireIntensity', value: 30 }, { metric: 'fireDuration', value: 32 }, { metric: 'reach', value: 6 }];
  const r = C.solve(D, M15, false, reqs, { kind: 'volume' }, Object.assign({ maxSteps: 4 }, OPT));
  assert.ok(r.best.feasible, 'требования выполнены'); assert.ok(r.best.volume <= 130, 'объём ' + r.best.volume);
  for (const id of Object.keys(r.best.mix)) assert.ok((D.reagents[id].steps || []).length <= 4, id + ' длиннее цепочки АНФО');
});
test('найденная смесь воспроизводится расчётом интерфейса (тот же порядок реагентов)', () => {
  const reqs = [{ metric: 'power', value: 150 }, { metric: 'blastRadius', value: 6 }];
  const r = C.solve(D, M15, false, reqs, { kind: 'volume' }, OPT);
  const again = C.stats(D, r.best.mix, M15, false);
  assert.strictEqual(again.power, r.best.stats.power); assert.strictEqual(again.fireEntity, r.best.stats.fireEntity);
  assert.ok(again.power >= 150 && again.blastRadius >= 6);
});
test('минимум объёма не больше, чем у «первой попавшейся» смеси', () => {
  const reqs = [{ metric: 'power', value: 100 }];
  const r = C.solve(D, M15, false, reqs, { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible && r.best.volume <= 100, 'объём ' + r.best.volume); // ≥1 мощности на единицу у лучшего реагента
});
test('осколки: требование выполнено и учтён нужный реагент (железо)', () => {
  const r = C.solve(D, M15, false, [{ metric: 'shards', value: 10 }, { metric: 'power', value: 50 }], { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible); assert.ok(r.best.mix[D.formula.ironReagent] > 0);
});
test('осколки: урон за попадание, бронепробитие и дальность', () => {
  const st = C.stats(D, { RMCANFO: 100, RMCIron: 80 }, M15, false);
  const target = D.targets[0];
  const near = C.outcome(D, st, target, 8, 0, 0).shrapnel;
  const far = C.outcome(D, st, target, 8.5, 0, 0).shrapnel;
  assert.strictEqual(near.count, 20); assert.strictEqual(near.damagePerHit, 25);
  assert.strictEqual(near.armorPen, 20); assert.strictEqual(near.maxDamage, 500);
  assert.strictEqual(far.count, 0); assert.strictEqual(far.maxDamage, 0);
});
test('поражение цели: смесь убивает выбранную цель на дистанции', () => {
  const t = D.targets.find(x => !x.igniteImmune) || D.targets[0];
  const req = { metric: 'kill', target: t.id, dist: 1, secIn: 3, secAfter: 5, level: 'dead' };
  const r = C.solve(D, MORTAR, false, [req], { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible, 'цель ' + t.id + ' поражена');
  const o = C.outcome(D, r.best.stats, t, 1, 3, 5); assert.ok(o.dealt >= t.dead);
});
test('недостижимое требование отмечается как невыполненное, а предел известен', () => {
  const r = C.solve(D, M15, false, [{ metric: 'blastRadius', value: 30 }], { kind: 'volume' }, OPT);
  assert.strictEqual(r.best.feasible, false);
  const lim = C.maxAchievable(D, M15, false, 'blastRadius', OPT);
  assert.ok(lim.value > 8 && lim.value < 30);
});
test('гаситель уменьшает достижимый радиус', () => {
  const a = C.maxAchievable(D, M15, false, 'blastRadius', OPT).value, b = C.maxAchievable(D, M15, true, 'blastRadius', OPT).value;
  assert.ok(b < a);
});
test('исключённый реагент не используется', () => {
  const r = C.solve(D, M15, false, [], { kind: 'max', metric: 'power' }, Object.assign({ exclude: new Set(['RMCOctogen']) }, OPT));
  assert.ok(!('RMCOctogen' in r.best.mix));
});

// ── операторы требований, форма огня, сбивание с ног, стены ──
test('оператор «точно»: мощность 150 ±1', () => {
  const r = C.solve(D, M15, false, [{ metric: 'power', op: 'eq', value: 150 }], { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible && Math.abs(r.best.stats.power - 150) <= 1, 'мощность ' + r.best.stats.power);
});
test('подбор по спаду: точное значение удовлетворяет требованию', () => {
  const r = C.solve(D, M15, false, [{ metric: 'falloff', op: 'eq', value: 60, tol: 1 }], { kind: 'effort' }, OPT);
  assert.ok(r.best.feasible, 'спад ' + r.best.stats.falloff);
  assert.ok(Math.abs(r.best.stats.falloff - 60) <= 1, 'полученный спад ' + r.best.stats.falloff);
});
test('спад работает как ограничение вместе с другими требованиями', () => {
  const reqs = [{ metric: 'falloff', op: 'eq', value: 60, tol: 1 }, { metric: 'power', op: 'min', value: 100 }];
  const r = C.solve(D, M15, false, reqs, { kind: 'effort' }, OPT);
  assert.ok(r.best.feasible, 'мощность ' + r.best.stats.power + ', спад ' + r.best.stats.falloff);
  assert.ok(r.best.stats.power >= 100 && Math.abs(r.best.stats.falloff - 60) <= 1);
});
test('оператор «не больше»: без осколков и без волны', () => {
  const r = C.solve(D, M15, false, [{ metric: 'shards', op: 'max', value: 0 }, { metric: 'blastRadius', op: 'max', value: 0 }, { metric: 'power', op: 'min', value: 1 }], { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible); assert.strictEqual(r.best.stats.shards, 0); assert.strictEqual(r.best.stats.hasBlast, false);
});
test('форма огня «ромб» на звёздном корпусе не допускает интенсивности выше порога звезды', () => {
  const diamond = { metric: 'shape', value: 'diamond' };
  const ok = C.solve(D, MORTAR, false, [{ metric: 'fireIntensity', op: 'min', value: 25 }, diamond], { kind: 'volume' }, OPT);
  assert.ok(ok.best.feasible && !ok.best.stats.star, 'интенсивность 25 с ромбом достижима');
  const bad = C.solve(D, MORTAR, false, [{ metric: 'fireIntensity', op: 'min', value: 40 }, diamond], { kind: 'volume' }, OPT);
  assert.strictEqual(bad.best.feasible, false);
  const star = C.solve(D, MORTAR, false, [{ metric: 'fireIntensity', op: 'min', value: 40 }, { metric: 'shape', value: 'star' }], { kind: 'volume' }, OPT);
  assert.ok(star.best.feasible && star.best.stats.star);
});
test('радиус сбивания с ног: на границе воин лежит ровно 2 с, дальше меньше', () => {
  const st = C.stats(D, { RMCANFO: 100, RMCCyclonite: 80 }, M15, false), w = D.targets.find(t => t.id === D.formula.knockdownRef);
  const r = C.knockdownRadius(D, st, 2, w.id), at = d => C.knockSeconds(D, C.blastAt(D, st, d) * w.coefficient, w);
  assert.ok(r > 4 && r < 4.5, 'радиус ' + r); assert.ok(at(r - 0.01) >= 2 - 1e-9); assert.ok(at(r + 0.02) < 2);
});
test('радиус разрушения смоляной стены: на границе урон равен прочности', () => {
  const st = C.stats(D, { RMCANFO: 100, RMCCyclonite: 80 }, M15, false), s = D.structures.find(x => x.id === D.formula.wallRef);
  const r = C.structureRadius(D, st, s.id);
  assert.ok(Math.abs(C.blastAt(D, st, r) * s.coefficient - s.hp) < 1e-6, 'урон на границе');
});
test('подбор по требованию «сбивать с ног»: радиус выполнен', () => {
  const req = { metric: 'knockdown', op: 'min', value: 4, seconds: 2, target: D.formula.knockdownRef };
  const r = C.solve(D, M15, false, [req], { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible); assert.ok(C.knockdownRadius(D, r.best.stats, 2, D.formula.knockdownRef) >= 4 - 1e-9);
});
test('подбор по требованию «разрушать стену»: радиус выполнен', () => {
  const r = C.solve(D, M15, false, [{ metric: 'wall', op: 'min', value: 3, structure: D.formula.wallRef }], { kind: 'volume' }, OPT);
  assert.ok(r.best.feasible); assert.ok(C.structureRadius(D, r.best.stats, D.formula.wallRef) >= 3 - 1e-9);
});

// ── «сначала самое дешёвое» ──
test('простой эффект получается из реагентов с короткой цепочкой и без «эскалации»', () => {
  const r = C.solveAuto(D, M15, false, [{ metric: 'power', op: 'min', value: 80 }], { kind: 'effort' }, OPT);
  assert.ok(r.best.feasible); assert.strictEqual(r.escalated, false); assert.ok(r.neededSteps <= 2, 'шагов ' + r.neededSteps);
});
test('сложный эффект: радиус волны ≥ 8 в M15 требует более сложного крафта, и это отмечено', () => {
  const r = C.solveAuto(D, M15, false, [{ metric: 'blastRadius', op: 'min', value: 8 }], { kind: 'effort' }, OPT);
  assert.ok(r.best.feasible, 'решение найдено'); assert.strictEqual(r.escalated, true); assert.ok(r.neededSteps > 4, 'шагов ' + r.neededSteps);
  assert.ok(r.cheaper && !r.cheaper.feasible, 'дешёвый вариант показан как не подходящий');
});
test('результат дешёвой ступени не дороже результата более сложной', () => {
  const reqs = [{ metric: 'power', op: 'min', value: 100 }];
  const cheap = C.solve(D, M15, false, reqs, { kind: 'effort' }, Object.assign({ maxSteps: 2 }, OPT)).best;
  const any = C.solve(D, M15, false, reqs, { kind: 'effort' }, Object.assign({ maxSteps: 10 }, OPT)).best;
  assert.ok(any.effort <= cheap.effort + 1e-6, 'при большем выборе не хуже');
});
test('карточка характеристик: «волны нет» и пояснение при радиусе ≤ 1', () => {
  const st = C.stats(D, { RMCANFO: 5 }, M15, false), card = C.specCard(D, M15, st, false, {});
  const blast = card.find(l => l.key === 'blast'); assert.strictEqual(blast.value, 'волны нет'); assert.ok(/осколки и огонь/.test(blast.note));
  assert.ok(/дробящий \+ ожоги/.test(card.find(l => l.key === 'epicenter').note));
});

// ── древо синтеза ──
const CRAFT = require('../../resources/data/ordnance/recipes_stories_cm.json');
test('древо АНФО: 1000 ед. = 500 реакций, каждая даёт 2 ед. из 2 селитры и 1 топлива', () => {
  const t = C.craftTree(CRAFT, 'RMCANFO', 1000);
  assert.strictEqual(t.batches, 500); assert.strictEqual(t.produced, 1000); assert.strictEqual(t.surplus, 0);
  const an = t.inputs.find(n => n.id === 'RMCAmmoniumNitrate'), fuel = t.inputs.find(n => n.id === 'RMCWeldingFuel');
  assert.strictEqual(an.need, 1000); assert.strictEqual(fuel.need, 500); assert.strictEqual(fuel.base, true);
});
test('округление партий: 3 ед. АНФО = 2 партии, остаток 1', () => {
  const t = C.craftTree(CRAFT, 'RMCANFO', 3);
  assert.strictEqual(t.batches, 2); assert.strictEqual(t.produced, 4); assert.strictEqual(t.surplus, 1);
});
test('общий план: количества сходятся, каждый реагент производится не меньше потребности', () => {
  const plan = C.craftPlan(CRAFT, { RMCANFO: 1000, RMCCyclonite: 800, RMCOctogen: 100 });
  assert.ok(plan.steps.length >= 5);
  for (const s of plan.steps) { assert.ok(s.produced >= s.need, s.id); assert.ok(s.surplus >= 0); }
  // порядок «от простого к сложному»: ингредиент производится раньше продукта
  const pos = Object.fromEntries(plan.steps.map((s, i) => [s.id, i]));
  for (const s of plan.steps) for (const k of Object.keys(s.inputs)) if (k in pos) assert.ok(pos[k] < pos[s.id], k + ' раньше ' + s.id);
  assert.deepStrictEqual(plan.unknown, []);
});
test('общий план считает общий промежуточный реагент один раз', () => {
  // ANFO и октоген оба требуют аммиачную селитру: потребность складывается до округления партий
  const plan = C.craftPlan(CRAFT, { RMCANFO: 2, RMCOctogen: 2 });
  const an = plan.steps.find(s => s.id === 'RMCAmmoniumNitrate');
  assert.strictEqual(an.need, 2 + 1); // 2 для АНФО (одна партия) и 1 для октогена
  assert.strictEqual(plan.steps.filter(s => s.id === 'RMCAmmoniumNitrate').length, 1);
});
test('базовый реагент не раскладывается, неизвестный отмечается', () => {
  const p1 = C.craftPlan(CRAFT, { RMCWeldingFuel: 10 }); assert.strictEqual(p1.steps.length, 0); assert.strictEqual(p1.base.RMCWeldingFuel, 10);
  const p2 = C.craftPlan(CRAFT, { RMCNapalmWeak: 5 }); assert.deepStrictEqual(p2.unknown, ['RMCNapalmWeak']);
});
test('ингредиенты из любого раздатчика не раскладываются по рецептам', () => {
  const tree = C.craftTree(CRAFT, 'ArnoldPalmer', 2);
  const icedTea = tree.inputs.find(n => n.id === 'IcedTea');
  const ice = icedTea.inputs.find(n => n.id === 'Ice');
  const tea = icedTea.inputs.find(n => n.id === 'Tea');
  assert.strictEqual(ice.base, true); assert.strictEqual(ice.dispenser, true);
  assert.strictEqual(tea.base, true); assert.strictEqual(tea.dispenser, true);
  const plan = C.craftPlan(CRAFT, { ArnoldPalmer: 2 });
  assert.strictEqual(plan.base.Ice, 1); assert.strictEqual(plan.base.Tea, 2);
  assert.strictEqual(plan.base.JuiceLemon, 1); assert.strictEqual(plan.base.Sugar, 1);
  assert.ok(!plan.steps.some(step => ['Fresium', 'TeaPowder', 'PowderedJuiceLemon'].includes(step.id)));
});

// ── симуляция ──
test('форма огня: ромб радиуса r содержит 2r²+2r+1 клеток, звезда 8r+1', () => {
  const diamond = C.fireTiles({ fireIntensity: 10, reach: 4, star: false }), star = C.fireTiles({ fireIntensity: 10, reach: 4, star: true });
  assert.strictEqual(diamond.size, 2 * 16 + 2 * 4 + 1); assert.strictEqual(star.size, 8 * 4 + 1);
  assert.strictEqual(C.fireTiles({ fireIntensity: 0, reach: 4, star: false }).size, 0);
});
test('симуляция: центр получает урон эпицентра, карта симметрична, смерть только внутри радиуса', () => {
  const st = C.stats(D, { RMCANFO: 100, RMCCyclonite: 80 }, M15, false), t = D.targets.find(x => x.id === D.formula.knockdownRef);
  const sim = C.simulate(D, st, t, 0, 0, 10), at = (x, y) => sim.cells.find(c => c.dx === x && c.dy === y);
  assert.ok(Math.abs(at(0, 0).blast - st.epicenter * t.coefficient) < 1e-9);
  assert.strictEqual(at(3, 2).dealt, at(-3, -2).dealt); assert.strictEqual(at(3, 2).dealt, at(2, 3).dealt);
  for (const c of sim.cells) if (c.d > st.blastRadius + 1e-9) assert.strictEqual(c.blast, 0);
});
test('симуляция с огнём: огонь наносит урон только в клетках формы огня', () => {
  const st = C.stats(D, { RMCNapalm: 40, RMCANFO: 10 }, M15, false), t = D.targets.find(x => !x.igniteImmune && !x.fireImmune) || D.targets[0];
  assert.ok(st.fireIntensity > 0, 'смесь даёт огонь');
  const sim = C.simulate(D, st, t, 4, 4, 8);
  const inside = sim.cells.filter(c => c.inFire), outside = sim.cells.filter(c => !c.inFire);
  assert.strictEqual(inside.length, sim.fireCount); assert.ok(inside.some(c => c.fire > 0)); assert.ok(outside.every(c => c.fire === 0));
});

console.log('\nПройдено тестов: ' + passed);
