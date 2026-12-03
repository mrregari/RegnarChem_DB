#!/usr/bin/env python3
"""Собирает resources/data/ordnance/recipes_stories_cm.json: рецепты для древа синтеза боеприпасов.
Берёт реакции форка из data.json и оставляет только те, что нужны реагентам калькулятора (с вложенными ингредиентами).
Запуск из корня проекта: python tools/build_ordnance_recipes.py [fork_id]"""
import json, sys
from pathlib import Path

root = Path(__file__).resolve().parent.parent
fork = sys.argv[1] if len(sys.argv) > 1 else 'stories_cm'
data = json.load(open(root / 'data.json', encoding='utf-8'))
ordn = json.load(open(root / 'resources/data/ordnance/stories_cm.json', encoding='utf-8'))

# Приоритет источников: сам форк, затем его родители по линейке RMC и ваниль (часть реагентов объявлена там).
priority = [fork, 'rmc14', 'cmu', 'vanilla']
by_product = {}
for src in priority + [None]:
    for rid, r in data['reactions'].items():
        if src is not None and r.get('source') != src:
            continue
        for pid, amount in (r.get('products') or {}).items():
            if pid not in by_product or (src in priority and rid == pid and by_product[pid][3] != src):
                if pid not in by_product:
                    by_product[pid] = (rid, r, amount, src or r.get('source'))

recipes, base, queue, seen = {}, {}, list(ordn['reagents'].keys()), set()
while queue:
    rid = queue.pop()
    if rid in seen:
        continue
    seen.add(rid)
    rec0 = data['reagents'].get(rid) or {}
    is_base = bool(rec0.get('isDispenser') or rec0.get('isBase'))
    if rid in by_product and not is_base:
        _, r, amount, src_used = by_product[rid]
        inputs = {k: v['amount'] for k, v in r['reactants'].items() if not v.get('catalyst')}
        catalysts = {k: v['amount'] for k, v in r['reactants'].items() if v.get('catalyst')}
        recipes[rid] = {'out': amount, 'in': inputs}
        if src_used != fork: recipes[rid]['src'] = src_used
        if catalysts: recipes[rid]['cat'] = catalysts
        if r.get('minTemp') is not None: recipes[rid]['minTemp'] = r['minTemp']
        if r.get('maxTemp') is not None: recipes[rid]['maxTemp'] = r['maxTemp']
        if r.get('mixer'): recipes[rid]['mixer'] = r['mixer']
        queue.extend(list(inputs) + list(catalysts))
    else:
        rec = data['reagents'].get(rid) or {}
        base[rid] = {'dispenser': bool(rec.get('isDispenser')), 'base': bool(rec.get('isBase'))}

names = {}
for rid in list(recipes) + list(base):
    rec = data['reagents'].get(rid) or {}
    n = (rec.get('nameRu') or rec.get('name') or rid)
    names[rid] = n[:1].upper() + n[1:]
out = {'fork': fork, 'recipes': recipes, 'base': base, 'names': names}
json.dump(out, open(root / 'resources/data/ordnance/recipes_stories_cm.json', 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))
print(len(recipes), 'рецептов,', len(base), 'базовых реагентов')
