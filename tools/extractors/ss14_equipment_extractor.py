#!/usr/bin/env python3
"""Извлекает прототипы экипировки из настроенных форков SS14.

Сохраняются исходные компоненты YAML, а не имитация полного наследования
RobustToolbox. Идентификаторы родителей позволяют постепенно разрешать
наследование и отличать подтверждённые значения от отсутствующих данных.
"""
from __future__ import annotations
import argparse, hashlib, json, os, re, sys, tempfile, time, subprocess, urllib.error, urllib.parse, urllib.request
from pathlib import Path
from concurrent.futures import ThreadPoolExecutor, as_completed
import yaml

ROOT = Path(os.environ.get('SS14_PROJECT_ROOT') or Path(__file__).resolve().parents[2])
CACHE = ROOT / 'cache' / 'equipment'
OUT = ROOT / 'storage' / 'app' / 'equipment-items.json'

class SS14Loader(yaml.SafeLoader):
    pass

def type_constructor(loader, suffix, node):
    if isinstance(node, yaml.MappingNode):
        value = loader.construct_mapping(node, deep=True); value['_type'] = suffix; return value
    if isinstance(node, yaml.SequenceNode):
        return {'_type': suffix, '_items': loader.construct_sequence(node, deep=True)}
    return {'_type': suffix, '_value': loader.construct_scalar(node)}
SS14Loader.add_multi_constructor('!type:', type_constructor)

KEYWORDS = re.compile(r'(clothing|weapon|gun|ammo|ammunition|grenade|explos|armor|armour|backpack|belt|storage|security|tactical|implant|shield|helmet|suit|medical|medkit|tool|melee|sword|mech|combat|equipment|handcuff|restraint|bullet|magazine|cartridge|bomb|ordnance|holster|flashbang|riot|space\s*marine)', re.I)
# Отбор предметов выполняется отдельно от поиска файлов. Каталог YAML или
# один компонент Item сами по себе не подтверждают принадлежность прототипа
# к экипировке. Проверяем явные игровые компоненты после разрешения наследования.
PORTABLE_COMPONENTS = frozenset({'Item', 'Clothing', 'Implant', 'SubdermalImplant'})
NON_ITEM_COMPONENTS = frozenset({'MobState', 'Body', 'MapGrid', 'StationData'})
PROTECTION_COMPONENTS = frozenset({
    'Armor', 'ArmorComponent', 'PressureProtection', 'TemperatureProtection',
    'FireProtection', 'RadiationProtection', 'GasMask', 'BreathMask',
    'EyeProtection', 'FlashProtection', 'WeldingMask', 'Reflect',
})
FUNCTIONAL_CATEGORIES = (
    ('implant', frozenset({'Implant', 'SubdermalImplant'})),
    ('shield', frozenset({'Shield', 'Blocking'})),
    ('medical', frozenset({'MedicalScanner', 'HealthAnalyzer', 'Healing', 'Medkit',
                            'Injector', 'Hypospray', 'Syringe', 'Defibrillator'})),
    ('weapon', frozenset({'Gun'})),
    ('ammo', frozenset({'BallisticAmmoProvider', 'Cartridge', 'MagazineAmmoProvider',
                         'SpeedLoader', 'AmmoCounter'})),
    ('grenade', frozenset({'Grenade'})),
    ('explosive', frozenset({'Explosive'})),
    ('melee', frozenset({'MeleeWeapon'})),
    ('tool', frozenset({'Tool', 'HandheldLight', 'Welder', 'Multitool'})),
    ('equipment', frozenset({'Handcuff', 'Radio', 'RadioMicrophone', 'RadioSpeaker',
                             'Headset', 'NightVision', 'ThermalVision', 'GasTank',
                             'Jetpack', 'ItemMapper', 'Geiger', 'GPS', 'HandheldGPS'})),
    ('storage', frozenset({'Storage', 'StorageFill'})),
)


def armor_category(slots):
    # Используем метаданные слотов, а не предположения по названию.
    normalized = {str(slot).casefold().replace('_', '').replace(' ', '') for slot in slots}
    for names, category in (
        ({'head'}, 'armor_head'), ({'eyes', 'eye'}, 'armor_eyes'),
        ({'mask'}, 'armor_mask'), ({'neck'}, 'armor_neck'),
        ({'back'}, 'armor_back'), ({'belt', 'waist'}, 'armor_belt'),
        ({'gloves', 'hands'}, 'armor_gloves'), ({'feet', 'shoes'}, 'armor_shoes'),
        ({'outerclothing', 'outer'}, 'armor_outer'),
        ({'innerclothing', 'jumpsuit', 'uniform'}, 'armor_clothing'),
        ({'chest', 'torso', 'body'}, 'armor_chest'),
    ):
        if normalized & names:
            return category
    return 'armor_other'


def equipment_category(row):
    components = set(row.get('components') or {})
    if row.get('_abstract'):
        return None, 'abstract'
    if components & NON_ITEM_COMPONENTS:
        return None, 'non_item_entity'
    if not components & PORTABLE_COMPONENTS:
        return None, 'no_portable_component'
    # Снаряды, визуальные эффекты и установленные объекты не становятся экипировкой
    # только из-за расположения файла. Общие компоненты Item/Stack и
    # декоративная одежда также недостаточны для отбора.
    if 'Projectile' in components and not components & {'Cartridge', 'BallisticAmmoProvider'}:
        return None, 'projectile_entity'
    if 'Clothing' in components and components & PROTECTION_COMPONENTS:
        return armor_category(row.get('slots') or []), 'protective_clothing'
    for category, evidence in FUNCTIONAL_CATEGORIES:
        if components & evidence:
            # MeleeWeapon встречается и у бытовых инструментов. Проверяем
            # конкретную игровую область для этого общего компонента; не определяем
            # назначение только по имени предмета. Явные функциональные компоненты
            # могут подтвердить пригодность предмета при последующих проверках.
            if category == 'melee':
                path = str(row.get('source_file') or '').casefold().split('/')
                if not any(part in {'weapons', 'weapon', 'melee', 'swords', 'combat'} for part in path):
                    continue
            return category, 'functional_component'
    return None, 'no_confirmed_equipment_role'


def select_equipment(rows):
    """Сохраняем конкретные предметы, базовые записи нужны только для наследования."""
    selected, excluded = [], {}
    for row in resolve_inheritance(rows):
        category, reason = equipment_category(row)
        if category is None:
            excluded[reason] = excluded.get(reason, 0) + 1
            continue
        row['category'] = category
        row.pop('_abstract', None)
        row.pop('_remove_components', None)
        selected.append(row)
    return selected, dict(sorted(excluded.items()))


def get_json(url, cache_path=None, headers=None):
    if cache_path and cache_path.exists():
        try: return json.loads(cache_path.read_text(encoding='utf-8'))
        except Exception: pass
    request_headers = {'User-Agent': 'SS14-Tactical-DB/1.0', 'Accept': 'application/vnd.github+json', **(headers or {})}
    # Токен используется только для API GitHub, не для загрузки исходных YAML.
    parsed = urllib.parse.urlsplit(url)
    if parsed.scheme == 'https' and parsed.netloc == 'api.github.com':
        token = os.environ.get('GH_TOKEN') or os.environ.get('GITHUB_TOKEN')
        if token:
            request_headers['Authorization'] = 'Bearer ' + token
    req = urllib.request.Request(url, headers=request_headers)
    try:
        with urllib.request.urlopen(req, timeout=45) as response:
            raw = response.read()
    except urllib.error.HTTPError as exc:
        message = f'GitHub API HTTP {exc.code}: {exc.reason}'
        if exc.headers and exc.headers.get('X-RateLimit-Remaining') == '0':
            message += '; исчерпан лимит API. Повторите после сброса лимита или задайте GH_TOKEN.'
        elif exc.code == 429:
            message += '; превышена частота запросов. Повторите позднее.'
        raise RuntimeError(message) from exc
    if cache_path:
        cache_path.parent.mkdir(parents=True, exist_ok=True); cache_path.write_bytes(raw)
    return json.loads(raw.decode('utf-8'))

def blob_sha(raw):
    return hashlib.sha1(f'blob {len(raw)}\0'.encode('ascii') + raw).hexdigest()

def get_text(url, cache_path, expected_sha, legacy_path=None):
    if cache_path.exists():
        try:
            raw = cache_path.read_bytes()
            if blob_sha(raw) == expected_sha:
                return raw.decode('utf-8')
        except (OSError, UnicodeError):
            pass
    # Старые файлы кэша одного форка также можно использовать после проверки SHA.
    raw = None
    if legacy_path is not None and legacy_path.is_file():
        try:
            candidate = legacy_path.read_bytes()
            if blob_sha(candidate) == expected_sha:
                raw = candidate
        except OSError:
            pass
    if raw is None:
        req = urllib.request.Request(url, headers={'User-Agent':'SS14-Tactical-DB/1.0'})
        with urllib.request.urlopen(req, timeout=45) as response:
            raw = response.read()
    if blob_sha(raw) != expected_sha:
        raise ValueError('YAML blob changed during scan; retry with a fresh tree')
    text = raw.decode('utf-8')
    cache_path.parent.mkdir(parents=True, exist_ok=True)
    # Атомарная запись защищает параллельные проверки от неполного файла кэша YAML.
    with tempfile.NamedTemporaryFile(dir=cache_path.parent, delete=False) as handle:
        temp_path = Path(handle.name)
        handle.write(raw)
    try:
        temp_path.replace(cache_path)
    finally:
        temp_path.unlink(missing_ok=True)
    return text

def fork_registry():
    """Читаем тот же PHP-реестр источников, который использует импорт химии Laravel."""
    php = os.environ.get('SS14_PHP', 'php')
    config_path = ROOT / 'config' / 'game_sources.php'
    code = '$config = require $argv[1]; echo json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);'
    result = subprocess.run([php, '-r', code, str(config_path)], cwd=ROOT, capture_output=True, text=True, timeout=30)
    if result.returncode:
        raise RuntimeError(result.stderr.strip() or 'Не удалось прочитать config/game_sources.php через PHP')
    registry = json.loads(result.stdout)
    if not isinstance(registry, dict) or not registry:
        raise RuntimeError('config/game_sources.php пуст или повреждён')
    return registry

def relevant_path(path):
    if not path.startswith('Resources/Prototypes/') or not path.lower().endswith(('.yml', '.yaml')):
        return False
    lower = path.lower()
    # Оставляем подходящие области экипировки и общие базовые прототипы.
    if '/entities/' not in lower:
        return False
    if KEYWORDS.search(lower): return True
    base_name = Path(lower).name
    return base_name.startswith('base_') and any(word in base_name for word in ('item','clothing','weapon','gun','armor','armour','storage','ammo','grenade','magazine'))

def flatten_components(value):
    if isinstance(value, list):
        for item in value:
            if isinstance(item, dict): yield item
    elif isinstance(value, dict):
        yield value

def extract_proto(proto, fork_id, fork_name):
    if not isinstance(proto, dict) or proto.get('type') != 'entity' or not isinstance(proto.get('id'), str): return None
    proto_id = proto['id'].strip()
    if not proto_id: return None
    path = str(proto.get('_source_file',''))
    components = list(flatten_components(proto.get('components', [])))
    # Сохраняем кандидатов, включая абстрактных родителей, до разрешения наследования.
    parent = proto.get('parent', [])
    if isinstance(parent, str): parent = [parent]
    if not isinstance(parent, list): parent = []
    name = proto.get('name') if isinstance(proto.get('name'), str) else proto_id
    desc = proto.get('description') if isinstance(proto.get('description'), str) else None
    component_map = {}
    sprite = None
    slots = []
    tags = []
    for comp in components:
        ctype = str(comp.get('_type') or comp.get('type') or '')
        # Нормализованное представление ускоряет фильтрацию и сравнение, исходные данные сохраняются.
        # Сохраняем все компоненты, а не только ограниченный список: новые компоненты форков
        # остаются доступны универсальному представлению характеристик.
        if ctype:
            component_map[ctype] = comp
        if ctype == 'Sprite' and isinstance(comp.get('sprite'), str): sprite = comp.get('sprite')
        if ctype == 'Clothing':
            slots_value = comp.get('slots', [])
            if isinstance(slots_value, str): slots_value = [slots_value]
            if isinstance(slots_value, list): slots.extend(str(s) for s in slots_value)
        if ctype == 'Tag':
            tv = comp.get('tags', [])
            if isinstance(tv, list): tags.extend(str(t) for t in tv)
    return {
      'source_fork': fork_id, 'source_name': fork_name, 'prototype_id': proto_id,
      'name': name[:255], 'description': desc[:5000] if desc else None,
      'category': 'equipment', 'prototype_type': proto.get('type','entity'),
      '_abstract': proto.get('abstract') is True,
      '_remove_components': proto.get('removeComponents', []),
      'parent_ids': [str(p) for p in parent if isinstance(p, (str,int))],
      'sprite_path': sprite, 'slots': sorted(set(slots)), 'tags': sorted(set(tags)),
      'components': component_map, 'source_file': path,
      'source_url': None
    }

def prototype_blobs(repo, branch):
    """Получаем только дерево игровых прототипов, не всё дерево репозитория."""
    ref = urllib.parse.quote(branch, safe='')
    resources = get_json(f'https://api.github.com/repos/{repo}/contents/Resources?ref={ref}')
    if not isinstance(resources, list):
        raise ValueError('GitHub не вернул список Resources')
    prototype = next((entry for entry in resources if isinstance(entry, dict)
                      and entry.get('name') == 'Prototypes' and entry.get('type') == 'dir'), None)
    if not prototype:
        raise ValueError('В указанной ветке не найден каталог Resources/Prototypes')
    sha = prototype.get('sha')
    if not isinstance(sha, str) or not re.fullmatch(r'[0-9a-f]{40}', sha):
        raise ValueError('GitHub не вернул SHA дерева Resources/Prototypes')
    # При переносе репозитория API перенаправляет запрос. Берём актуальное имя
    # из официального URL каталога; исходное имя остаётся в отчёте для --resume.
    actual_repo = repo
    location = urllib.parse.urlsplit(prototype.get('url') or '')
    match = re.fullmatch(r'/repos/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/contents/Resources/Prototypes', location.path)
    if location.scheme == 'https' and location.netloc == 'api.github.com' and match:
        actual_repo = match.group(1)
    base = f'https://api.github.com/repos/{actual_repo}/git/trees/'
    blobs = {}

    def collect(entries, prefix):
        for entry in entries:
            if not isinstance(entry, dict) or not isinstance(entry.get('path'), str):
                raise ValueError('Некорректная запись дерева GitHub')
            path = prefix + entry['path']
            if entry.get('type') == 'blob' and relevant_path(path):
                blobs[path] = entry.get('sha')

    # Обычно хватает двух запросов API на форк. Если даже дерево прототипов
    # обрезано, разбиваем его на поддеревья; неполные ответы не используются.
    pending = [(sha, 'Resources/Prototypes/')]
    while pending:
        identity, prefix = pending.pop()
        tree = get_json(base + identity + '?recursive=1')
        if not isinstance(tree, dict) or not isinstance(tree.get('tree'), list):
            raise ValueError('GitHub не вернул дерево прототипов')
        if tree.get('truncated') is not True:
            collect(tree['tree'], prefix)
            continue
        print(f'  Разбиваем неполное поддерево: {prefix}', flush=True)
        tree = get_json(base + identity)
        if not isinstance(tree, dict) or tree.get('truncated') is True or not isinstance(tree.get('tree'), list):
            raise ValueError('GitHub вернул неполное даже нерекурсивное дерево прототипов')
        collect(tree['tree'], prefix)
        for entry in reversed(tree['tree']):
            if entry.get('type') != 'tree':
                continue
            child_sha = entry.get('sha')
            if not isinstance(child_sha, str) or not re.fullmatch(r'[0-9a-f]{40}', child_sha):
                raise ValueError('GitHub не вернул SHA поддерева прототипов')
            pending.append((child_sha, prefix + entry['path'] + '/'))
    if not blobs:
        raise ValueError('В дереве Resources/Prototypes не найдено подходящих YAML-файлов')
    return blobs, actual_repo


def fetch_fork(fork_id, conf, max_files=0, workers=2):
    repo = conf.get('repo'); branch = conf.get('branch') or 'master'; fork_name = conf.get('name') or fork_id
    if not repo:
        return [], {'fork':fork_id,'error':'Не указан репозиторий'}
    safe = re.sub(r'[^a-zA-Z0-9_.-]+','_', fork_id)
    try:
        blobs, actual_repo = prototype_blobs(repo, branch)
        paths = sorted(blobs)
        if actual_repo != repo:
            print(f'  Репозиторий перенесён: {repo} -> {actual_repo}', flush=True)
    except Exception as exc:
        return [], {'fork':fork_id,'name':fork_name,'repo':repo,'branch':branch,'error':f'Дерево прототипов: {exc}'}
    truncated = bool(max_files and len(paths) > max_files)
    if max_files: paths = paths[:max_files]
    out, failures = [], 0
    def fetch_one(path):
        sha = blobs[path]
        if not isinstance(sha, str) or not re.fullmatch(r'[0-9a-f]{40}', sha):
            raise ValueError('Missing Git blob identity')
        # Одинаковые Git-блобы разных форков не скачиваем повторно.
        local = CACHE / 'blobs' / f'{sha}.txt'
        legacy = CACHE / safe / f'{sha}.txt'
        url = f'https://raw.githubusercontent.com/{actual_repo}/{urllib.parse.quote(branch, safe="/")}/{urllib.parse.quote(path, safe="/")}'
        return path, get_text(url, local, sha, legacy), url
    # Не держим Future с содержимым всех YAML-файлов до конца обхода.
    workers = max(1, min(8, workers))
    done = 0
    with ThreadPoolExecutor(max_workers=workers) as pool:
        for start in range(0, len(paths), workers * 2):
            batch = paths[start:start + workers * 2]
            futures = {pool.submit(fetch_one, path): path for path in batch}
            for future in as_completed(futures):
                original_path = futures.pop(future)
                done += 1
                try:
                    path, content, url = future.result()
                    for doc in yaml.load_all(content, Loader=SS14Loader):
                        docs = doc if isinstance(doc, list) else [doc]
                        for proto in docs:
                            if not isinstance(proto, dict): continue
                            proto['_source_file'] = path
                            row = extract_proto(proto, fork_id, fork_name)
                            if row:
                                row['source_url'] = url
                                out.append(row)
                except Exception as exc:
                    failures += 1
                    if failures <= 3: print(f'  WARN {fork_id}: {original_path}: {exc}', file=sys.stderr, flush=True)
                if done % 25 == 0 or done == len(paths):
                    print(f'  {fork_name}: {done}/{len(paths)} files, {len(out)} candidates', flush=True)
    # Убираем повторные ID внутри форка, оставляя последнее определение в стабильном порядке путей.
    by_id = {}
    for row in sorted(out, key=lambda row: row['source_file']):
        by_id[row['prototype_id']] = row
    unresolved_parents = {parent for row in by_id.values() for parent in row['parent_ids'] if parent not in by_id}
    result, excluded = select_equipment(list(by_id.values()))
    return result, {'fork':fork_id,'name':fork_name,'repo':repo,'branch':branch,'resolved_repo':actual_repo,'files':len(paths),'items':len(result),
                    'candidates':len(by_id),'excluded':excluded,
                    'unresolved_parent_count':len(unresolved_parents),
                    'failed_files':failures,'truncated':truncated}

def deep_merge(base, override):
    if not isinstance(base, dict) or not isinstance(override, dict): return override
    merged = dict(base)
    for key, value in override.items():
        merged[key] = deep_merge(merged[key], value) if key in merged and isinstance(merged[key], dict) and isinstance(value, dict) else value
    return merged

def resolve_inheritance(rows):
    """Разрешаем цепочку родителей для нормализованного описания компонентов."""
    by_id = {row['prototype_id']: row for row in rows}
    resolved, visiting = {}, set()
    def visit(proto_id, depth=0):
        if proto_id in resolved: return resolved[proto_id]
        row = by_id.get(proto_id)
        if not row: return {}
        if proto_id in visiting or depth > 30: return row.get('components') or {}
        visiting.add(proto_id)
        effective = {}
        for parent_id in row.get('parent_ids') or []:
            parent = visit(parent_id, depth + 1)
            for component_type, component in parent.items():
                effective[component_type] = deep_merge(effective.get(component_type, {}), component)
        removed = row.get('_remove_components')
        if isinstance(removed, list):
            for entry in removed:
                component_type = entry if isinstance(entry, str) else entry.get('type') if isinstance(entry, dict) else None
                if isinstance(component_type, str):
                    effective.pop(component_type, None)
        for component_type, component in (row.get('components') or {}).items():
            effective[component_type] = deep_merge(effective.get(component_type, {}), component)
        visiting.discard(proto_id)
        resolved[proto_id] = effective
        return effective
    for row in rows:
        row['components'] = visit(row['prototype_id'])
        # Унаследованные слоты одежды и спрайты используются в конструкторе наборов.
        clothing = row['components'].get('Clothing', {})
        if not row.get('slots') and isinstance(clothing, dict):
            slots = clothing.get('slots', [])
            if isinstance(slots, str): slots = [slots]
            if isinstance(slots, list): row['slots'] = sorted(set(str(slot) for slot in slots))
        sprite = row['components'].get('Sprite', {})
        if not row.get('sprite_path') and isinstance(sprite, dict) and isinstance(sprite.get('sprite'), str):
            row['sprite_path'] = sprite['sprite']
    return rows

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--fork', required=True, help='ID одного форка из config/game_sources.php')
    parser.add_argument('--output', required=True, help='Путь к JSON-выгрузке одного форка')
    parser.add_argument('--max-files-per-fork', type=int, default=0, help='Ограничение для диагностики; 0 — все подходящие файлы')
    parser.add_argument('--workers', type=int, choices=range(1, 9), default=2, help='Число параллельных загрузок YAML')
    args = parser.parse_args()
    if args.fork == 'all':
        parser.error('Для всех форков используйте php artisan equipment:sync --fork=all: он запускает отдельные процессы.')
    if args.max_files_per_fork < 0:
        parser.error('--max-files-per-fork должен быть неотрицательным')
    registry = fork_registry()
    if args.fork not in registry:
        parser.error(f'Неизвестный форк {args.fork}. Доступны: {", ".join(registry)}')
    conf = registry[args.fork]
    print(f'[{args.fork}] {conf.get("repo")} @ {conf.get("branch", "master")}; workers={args.workers}', flush=True)
    items, report = fetch_fork(args.fork, conf, args.max_files_per_fork, args.workers)
    if report.get('error'):
        print(f'  ОШИБКА {args.fork}: {report["error"]}', file=sys.stderr, flush=True)
    print(f'  RESULT: {report.get("items",0)} selected / {report.get("candidates",0)} candidates', flush=True)
    if report.get('excluded'):
        print('  EXCLUDED: ' + json.dumps(report['excluded'], sort_keys=True), flush=True)
    if report.get('unresolved_parent_count'):
        print(f'  Unresolved parent IDs: {report["unresolved_parent_count"]} (selection may be incomplete)', flush=True)
    # Записываем JSON потоком, не создавая вторую большую строку в памяти.
    items.sort(key=lambda r: (r['category'], r['name'].casefold(), r['prototype_id']))
    payload = {'schema_version':1,'selection_profile':'functional_equipment_v1','generated_at':time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime()),'items':items,'reports':[report]}
    target = Path(args.output); target.parent.mkdir(parents=True, exist_ok=True)
    temp = target.with_suffix(target.suffix+'.tmp')
    try:
        with temp.open('w', encoding='utf-8') as handle:
            json.dump(payload, handle, ensure_ascii=False, separators=(',',':'))
        temp.replace(target)
    finally:
        temp.unlink(missing_ok=True)
    print(f'Wrote {len(items)} item prototypes to {target}', flush=True)
    # Нулевой результат допустим только после успешного чтения файлов.
    # Окончательная проверка отчёта, включая частичные выгрузки, выполняется в PHP.
    return 0 if not report.get('error') and report.get('files', 0) > 0 else 1

if __name__ == '__main__':
    raise SystemExit(main())
LOCALE_FALLBACKS = {
    'vanilla': [('space-syndicate/space-station-14', 'master')],
    'rmc14': [('flex5hybrid/RussianCM', 'master')],
    'cmu': [('flex5hybrid/RussianCM', 'master')],
    'stories_cm': [('flex5hybrid/RussianCM', 'master')],
}
def parse_ftl(content):
    """Извлекает значения Fluent и атрибуты .desc из FTL."""
    values = {}
    current_key = None
    current_target = None
    for line in content.splitlines():
        if not line.strip() or line.lstrip().startswith('#'):
            continue
        entry = re.match(r'^([A-Za-z0-9_.-]+)\s*=\s*(.*)$', line)
        if entry:
            current_key = entry.group(1)
            current_target = current_key
            values[current_target] = entry.group(2).strip()
            continue
        attribute = re.match(r'^\s+\.([A-Za-z0-9_-]+)\s*=\s*(.*)$', line)
        if attribute and current_key:
            current_target = current_key + '.' + attribute.group(1)
            values[current_target] = attribute.group(2).strip()
            continue
        if line[:1].isspace() and current_target and line.strip():
            values[current_target] = (values.get(current_target, '') + ' ' + line.strip()).strip()
    return {key: value for key, value in values.items() if value}


def locale_tree(repo, branch):
    """Возвращает FTL-файлы ru-RU и актуальное имя репозитория."""
    ref = urllib.parse.quote(branch, safe='')
    locale_dirs = get_json(f'https://api.github.com/repos/{repo}/contents/Resources/Locale?ref={ref}')
    if not isinstance(locale_dirs, list):
        return {}, repo
    ru_dir = next((entry for entry in locale_dirs if isinstance(entry, dict)
                   and entry.get('name', '').casefold() == 'ru-ru'
                   and entry.get('type') == 'dir'), None)
    if not ru_dir:
        return {}, repo
    actual_repo = repo
    location = urllib.parse.urlsplit(ru_dir.get('url') or '')
    match = re.fullmatch(r'/repos/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/contents/Resources/Locale/ru-RU', location.path)
    if location.scheme == 'https' and location.netloc == 'api.github.com' and match:
        actual_repo = match.group(1)
    tree = get_json(f'https://api.github.com/repos/{actual_repo}/git/trees/{ru_dir["sha"]}?recursive=1')
    if not isinstance(tree, dict) or not isinstance(tree.get('tree'), list):
        raise ValueError('GitHub не вернул дерево ru-RU')
    if tree.get('truncated') is True:
        raise ValueError('Дерево ru-RU слишком большое и было обрезано GitHub')
    files = {
        entry['path']: entry['sha']
        for entry in tree['tree']
        if isinstance(entry, dict) and entry.get('type') == 'blob'
        and isinstance(entry.get('path'), str) and entry['path'].lower().endswith('.ftl')
        and isinstance(entry.get('sha'), str)
    }
    return files, actual_repo


def locale_candidates(locale_files, prototype_paths):
    """Сопоставляет FTL с YAML по относительному пути, затем по имени файла."""
    selected = set()
    for source_path in prototype_paths:
        if not source_path.startswith('Resources/Prototypes/'):
            continue
        relative = source_path[len('Resources/Prototypes/'):].rsplit('.', 1)[0] + '.ftl'
        suffix = '/' + relative.lower()
        matches = [path for path in locale_files if path.lower().endswith(suffix)]
        if not matches:
            stem = Path(relative).stem.lower()
            matches = [path for path in locale_files if Path(path).stem.lower() == stem]
        selected.update(matches)
    return sorted(selected)


def fetch_locale_catalog(repo, branch, prototype_paths, cache_key):
    """Загружает только FTL, соответствующие файлам извлечённых прототипов."""
    files, actual_repo = locale_tree(repo, branch)
    if not files:
        return {}, {'repo': repo, 'files': 0, 'translated_keys': 0}
    candidates = locale_candidates(files, prototype_paths)
    catalog = {}
    def fetch_one(path):
        sha = files[path]
        cache_path = CACHE / 'locale' / cache_key / f'{sha}.ftl'
        url = f'https://raw.githubusercontent.com/{actual_repo}/{urllib.parse.quote(branch, safe="/")}/Resources/Locale/ru-RU/{urllib.parse.quote(path, safe="/")}'
        return parse_ftl(get_text(url, cache_path, sha))
    with ThreadPoolExecutor(max_workers=4) as pool:
        futures = {pool.submit(fetch_one, path): path for path in candidates}
        for future in as_completed(futures):
            try:
                catalog.update(future.result())
            except Exception as exc:
                print(f'  WARN locale {repo}/{futures[future]}: {exc}', file=sys.stderr, flush=True)
    return catalog, {'repo': actual_repo, 'files': len(candidates), 'translated_keys': len(catalog)}


def localize_equipment(rows, fork_id, conf, prototype_paths):
    """Применяет перевод из ru-RU; при его отсутствии использует русский родственный форк."""
    sources = []
    if conf.get('repo'):
        sources.append((conf['repo'], conf.get('branch') or 'master', 'own'))
    for repo, branch in LOCALE_FALLBACKS.get(fork_id, [('space-syndicate/space-station-14', 'master')]):
        if not any(existing[0] == repo for existing in sources):
            sources.append((repo, branch, 'fallback'))
    combined = {}
    reports = []
    # Перевод самого форка имеет приоритет над резервным источником.
    for repo, branch, source_type in reversed(sources):
        cache_key = re.sub(r'[^a-zA-Z0-9_.-]+', '_', repo.replace('/', '_'))
        try:
            catalog, report = fetch_locale_catalog(repo, branch, prototype_paths, cache_key)
            combined.update(catalog)
            report['type'] = source_type
            reports.append(report)
        except Exception as exc:
            reports.append({'repo': repo, 'type': source_type, 'error': str(exc)})
    translated_names = translated_descriptions = 0
    for row in rows:
        proto_id = row.get('prototype_id')
        if not proto_id:
            continue
        name_keys = (f'ent-{proto_id}', f'entity-name-{proto_id}')
        desc_keys = (f'ent-{proto_id}.desc', f'entity-description-{proto_id}')
        translated_name = next((combined[key] for key in name_keys if combined.get(key)), None)
        translated_desc = next((combined[key] for key in desc_keys if combined.get(key)), None)
        if translated_name:
            row['name'] = translated_name[:255]
            translated_names += 1
        if translated_desc:
            row['description'] = translated_desc[:5000]
            translated_descriptions += 1
    return {
        'locale_sources': reports,
        'translated_names': translated_names,
        'translated_descriptions': translated_descriptions,
    }

    locale_report = localize_equipment(result, fork_id, conf, paths)
    print(f"  RU: {locale_report['translated_names']} names, {locale_report['translated_descriptions']} descriptions")
LOCALE_FALLBACKS = {
    'vanilla': [('space-syndicate/space-station-14', 'master')],
    'rmc14': [('flex5hybrid/RussianCM', 'master')],
    'cmu': [('flex5hybrid/RussianCM', 'master')],
    'stories_cm': [('flex5hybrid/RussianCM', 'master')],
}
def parse_ftl(content):
    """Извлекает значения Fluent и атрибуты .desc из FTL."""
    values = {}
    current_key = None
    current_target = None
    for line in content.splitlines():
        if not line.strip() or line.lstrip().startswith('#'):
            continue
        entry = re.match(r'^([A-Za-z0-9_.-]+)\s*=\s*(.*)$', line)
        if entry:
            current_key = entry.group(1)
            current_target = current_key
            values[current_target] = entry.group(2).strip()
            continue
        attribute = re.match(r'^\s+\.([A-Za-z0-9_-]+)\s*=\s*(.*)$', line)
        if attribute and current_key:
            current_target = current_key + '.' + attribute.group(1)
            values[current_target] = attribute.group(2).strip()
            continue
        if line[:1].isspace() and current_target and line.strip():
            values[current_target] = (values.get(current_target, '') + ' ' + line.strip()).strip()
    return {key: value for key, value in values.items() if value}


def locale_tree(repo, branch):
    """Возвращает FTL-файлы ru-RU и актуальное имя репозитория."""
    ref = urllib.parse.quote(branch, safe='')
    locale_dirs = get_json(f'https://api.github.com/repos/{repo}/contents/Resources/Locale?ref={ref}')
    if not isinstance(locale_dirs, list):
        return {}, repo
    ru_dir = next((entry for entry in locale_dirs if isinstance(entry, dict)
                   and entry.get('name', '').casefold() == 'ru-ru'
                   and entry.get('type') == 'dir'), None)
    if not ru_dir:
        return {}, repo
    actual_repo = repo
    location = urllib.parse.urlsplit(ru_dir.get('url') or '')
    match = re.fullmatch(r'/repos/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/contents/Resources/Locale/ru-RU', location.path)
    if location.scheme == 'https' and location.netloc == 'api.github.com' and match:
        actual_repo = match.group(1)
    tree = get_json(f'https://api.github.com/repos/{actual_repo}/git/trees/{ru_dir["sha"]}?recursive=1')
    if not isinstance(tree, dict) or not isinstance(tree.get('tree'), list):
        raise ValueError('GitHub не вернул дерево ru-RU')
    if tree.get('truncated') is True:
        raise ValueError('Дерево ru-RU слишком большое и было обрезано GitHub')
    files = {
        entry['path']: entry['sha']
        for entry in tree['tree']
        if isinstance(entry, dict) and entry.get('type') == 'blob'
        and isinstance(entry.get('path'), str) and entry['path'].lower().endswith('.ftl')
        and isinstance(entry.get('sha'), str)
    }
    return files, actual_repo


def locale_candidates(locale_files, prototype_paths):
    """Сопоставляет FTL с YAML по относительному пути, затем по имени файла."""
    selected = set()
    for source_path in prototype_paths:
        if not source_path.startswith('Resources/Prototypes/'):
            continue
        relative = source_path[len('Resources/Prototypes/'):].rsplit('.', 1)[0] + '.ftl'
        suffix = '/' + relative.lower()
        matches = [path for path in locale_files if path.lower().endswith(suffix)]
        if not matches:
            stem = Path(relative).stem.lower()
            matches = [path for path in locale_files if Path(path).stem.lower() == stem]
        selected.update(matches)
    return sorted(selected)


def fetch_locale_catalog(repo, branch, prototype_paths, cache_key):
    """Загружает только FTL, соответствующие файлам извлечённых прототипов."""
    files, actual_repo = locale_tree(repo, branch)
    if not files:
        return {}, {'repo': repo, 'files': 0, 'translated_keys': 0}
    candidates = locale_candidates(files, prototype_paths)
    catalog = {}
    def fetch_one(path):
        sha = files[path]
        cache_path = CACHE / 'locale' / cache_key / f'{sha}.ftl'
        url = f'https://raw.githubusercontent.com/{actual_repo}/{urllib.parse.quote(branch, safe="/")}/Resources/Locale/ru-RU/{urllib.parse.quote(path, safe="/")}'
        return parse_ftl(get_text(url, cache_path, sha))
    with ThreadPoolExecutor(max_workers=4) as pool:
        futures = {pool.submit(fetch_one, path): path for path in candidates}
        for future in as_completed(futures):
            try:
                catalog.update(future.result())
            except Exception as exc:
                print(f'  WARN locale {repo}/{futures[future]}: {exc}', file=sys.stderr, flush=True)
    return catalog, {'repo': actual_repo, 'files': len(candidates), 'translated_keys': len(catalog)}


def localize_equipment(rows, fork_id, conf, prototype_paths):
    """Применяет перевод из ru-RU; при его отсутствии использует русский родственный форк."""
    sources = []
    if conf.get('repo'):
        sources.append((conf['repo'], conf.get('branch') or 'master', 'own'))
    for repo, branch in LOCALE_FALLBACKS.get(fork_id, [('space-syndicate/space-station-14', 'master')]):
        if not any(existing[0] == repo for existing in sources):
            sources.append((repo, branch, 'fallback'))
    combined = {}
    reports = []
    # Перевод самого форка имеет приоритет над резервным источником.
    for repo, branch, source_type in reversed(sources):
        cache_key = re.sub(r'[^a-zA-Z0-9_.-]+', '_', repo.replace('/', '_'))
        try:
            catalog, report = fetch_locale_catalog(repo, branch, prototype_paths, cache_key)
            combined.update(catalog)
            report['type'] = source_type
            reports.append(report)
        except Exception as exc:
            reports.append({'repo': repo, 'type': source_type, 'error': str(exc)})
    translated_names = translated_descriptions = 0
    for row in rows:
        proto_id = row.get('prototype_id')
        if not proto_id:
            continue
        name_keys = (f'ent-{proto_id}', f'entity-name-{proto_id}')
        desc_keys = (f'ent-{proto_id}.desc', f'entity-description-{proto_id}')
        translated_name = next((combined[key] for key in name_keys if combined.get(key)), None)
        translated_desc = next((combined[key] for key in desc_keys if combined.get(key)), None)
        if translated_name:
            row['name'] = translated_name[:255]
            translated_names += 1
        if translated_desc:
            row['description'] = translated_desc[:5000]
            translated_descriptions += 1
    return {
        'locale_sources': reports,
        'translated_names': translated_names,
        'translated_descriptions': translated_descriptions,
    }

    locale_report = localize_equipment(result, fork_id, conf, paths)
    print(f"  RU: {locale_report['translated_names']} names, {locale_report['translated_descriptions']} descriptions")
LOCALE_FALLBACKS = {
    'vanilla': [('space-syndicate/space-station-14', 'master')],
    'rmc14': [('flex5hybrid/RussianCM', 'master')],
    'cmu': [('flex5hybrid/RussianCM', 'master')],
    'stories_cm': [('flex5hybrid/RussianCM', 'master')],
}
def parse_ftl(content):
    """Извлекает значения Fluent и атрибуты .desc из FTL."""
    values = {}
    current_key = None
    current_target = None
    for line in content.splitlines():
        if not line.strip() or line.lstrip().startswith('#'):
            continue
        entry = re.match(r'^([A-Za-z0-9_.-]+)\s*=\s*(.*)$', line)
        if entry:
            current_key = entry.group(1)
            current_target = current_key
            values[current_target] = entry.group(2).strip()
            continue
        attribute = re.match(r'^\s+\.([A-Za-z0-9_-]+)\s*=\s*(.*)$', line)
        if attribute and current_key:
            current_target = current_key + '.' + attribute.group(1)
            values[current_target] = attribute.group(2).strip()
            continue
        if line[:1].isspace() and current_target and line.strip():
            values[current_target] = (values.get(current_target, '') + ' ' + line.strip()).strip()
    return {key: value for key, value in values.items() if value}


def locale_tree(repo, branch):
    """Возвращает FTL-файлы ru-RU и актуальное имя репозитория."""
    ref = urllib.parse.quote(branch, safe='')
    locale_dirs = get_json(f'https://api.github.com/repos/{repo}/contents/Resources/Locale?ref={ref}')
    if not isinstance(locale_dirs, list):
        return {}, repo
    ru_dir = next((entry for entry in locale_dirs if isinstance(entry, dict)
                   and entry.get('name', '').casefold() == 'ru-ru'
                   and entry.get('type') == 'dir'), None)
    if not ru_dir:
        return {}, repo
    actual_repo = repo
    location = urllib.parse.urlsplit(ru_dir.get('url') or '')
    match = re.fullmatch(r'/repos/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/contents/Resources/Locale/ru-RU', location.path)
    if location.scheme == 'https' and location.netloc == 'api.github.com' and match:
        actual_repo = match.group(1)
    tree = get_json(f'https://api.github.com/repos/{actual_repo}/git/trees/{ru_dir["sha"]}?recursive=1')
    if not isinstance(tree, dict) or not isinstance(tree.get('tree'), list):
        raise ValueError('GitHub не вернул дерево ru-RU')
    if tree.get('truncated') is True:
        raise ValueError('Дерево ru-RU слишком большое и было обрезано GitHub')
    files = {
        entry['path']: entry['sha']
        for entry in tree['tree']
        if isinstance(entry, dict) and entry.get('type') == 'blob'
        and isinstance(entry.get('path'), str) and entry['path'].lower().endswith('.ftl')
        and isinstance(entry.get('sha'), str)
    }
    return files, actual_repo


def locale_candidates(locale_files, prototype_paths):
    """Сопоставляет FTL с YAML по относительному пути, затем по имени файла."""
    selected = set()
    for source_path in prototype_paths:
        if not source_path.startswith('Resources/Prototypes/'):
            continue
        relative = source_path[len('Resources/Prototypes/'):].rsplit('.', 1)[0] + '.ftl'
        suffix = '/' + relative.lower()
        matches = [path for path in locale_files if path.lower().endswith(suffix)]
        if not matches:
            stem = Path(relative).stem.lower()
            matches = [path for path in locale_files if Path(path).stem.lower() == stem]
        selected.update(matches)
    return sorted(selected)


def fetch_locale_catalog(repo, branch, prototype_paths, cache_key):
    """Загружает только FTL, соответствующие файлам извлечённых прототипов."""
    files, actual_repo = locale_tree(repo, branch)
    if not files:
        return {}, {'repo': repo, 'files': 0, 'translated_keys': 0}
    candidates = locale_candidates(files, prototype_paths)
    catalog = {}
    def fetch_one(path):
        sha = files[path]
        cache_path = CACHE / 'locale' / cache_key / f'{sha}.ftl'
        url = f'https://raw.githubusercontent.com/{actual_repo}/{urllib.parse.quote(branch, safe="/")}/Resources/Locale/ru-RU/{urllib.parse.quote(path, safe="/")}'
        return parse_ftl(get_text(url, cache_path, sha))
    with ThreadPoolExecutor(max_workers=4) as pool:
        futures = {pool.submit(fetch_one, path): path for path in candidates}
        for future in as_completed(futures):
            try:
                catalog.update(future.result())
            except Exception as exc:
                print(f'  WARN locale {repo}/{futures[future]}: {exc}', file=sys.stderr, flush=True)
    return catalog, {'repo': actual_repo, 'files': len(candidates), 'translated_keys': len(catalog)}


def localize_equipment(rows, fork_id, conf, prototype_paths):
    """Применяет перевод из ru-RU; при его отсутствии использует русский родственный форк."""
    sources = []
    if conf.get('repo'):
        sources.append((conf['repo'], conf.get('branch') or 'master', 'own'))
    for repo, branch in LOCALE_FALLBACKS.get(fork_id, [('space-syndicate/space-station-14', 'master')]):
        if not any(existing[0] == repo for existing in sources):
            sources.append((repo, branch, 'fallback'))
    combined = {}
    reports = []
    # Перевод самого форка имеет приоритет над резервным источником.
    for repo, branch, source_type in reversed(sources):
        cache_key = re.sub(r'[^a-zA-Z0-9_.-]+', '_', repo.replace('/', '_'))
        try:
            catalog, report = fetch_locale_catalog(repo, branch, prototype_paths, cache_key)
            combined.update(catalog)
            report['type'] = source_type
            reports.append(report)
        except Exception as exc:
            reports.append({'repo': repo, 'type': source_type, 'error': str(exc)})
    translated_names = translated_descriptions = 0
    for row in rows:
        proto_id = row.get('prototype_id')
        if not proto_id:
            continue
        name_keys = (f'ent-{proto_id}', f'entity-name-{proto_id}')
        desc_keys = (f'ent-{proto_id}.desc', f'entity-description-{proto_id}')
        translated_name = next((combined[key] for key in name_keys if combined.get(key)), None)
        translated_desc = next((combined[key] for key in desc_keys if combined.get(key)), None)
        if translated_name:
            row['name'] = translated_name[:255]
            translated_names += 1
        if translated_desc:
            row['description'] = translated_desc[:5000]
            translated_descriptions += 1
    return {
        'locale_sources': reports,
        'translated_names': translated_names,
        'translated_descriptions': translated_descriptions,
    }
    locale_report = localize_equipment(result, fork_id, conf, paths)
    print(f"  RU: {locale_report['translated_names']} names, {locale_report['translated_descriptions']} descriptions")
