import importlib.util
import io
import json
import sys
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch


PATH = Path(__file__).resolve().parents[2] / 'tools' / 'extractors' / 'ss14_equipment_extractor.py'
SPEC = importlib.util.spec_from_file_location('equipment_extractor', PATH)
extractor = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(extractor)


class EquipmentExtractorTest(unittest.TestCase):
    def test_valid_blob_cache_does_not_use_network(self):
        raw = b'name: test\r\n'
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'blob.txt'
            path.write_bytes(raw)
            with patch.object(extractor.urllib.request, 'urlopen', side_effect=AssertionError('unexpected network')):
                self.assertEqual(raw.decode(), extractor.get_text('https://example.invalid/test', path, extractor.blob_sha(raw)))

    def test_changed_blob_cannot_be_cached_as_expected_version(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'blob.txt'
            with patch.object(extractor.urllib.request, 'urlopen', return_value=io.BytesIO(b'changed')):
                with self.assertRaisesRegex(ValueError, 'blob changed'):
                    extractor.get_text('https://example.invalid/test', path, extractor.blob_sha(b'expected'))
            self.assertFalse(path.exists())

    def test_corrupt_cache_is_replaced_only_with_verified_blob(self):
        raw = b'name: test\n'
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / 'blob.txt'
            path.write_bytes(b'old')
            with patch.object(extractor.urllib.request, 'urlopen', return_value=io.BytesIO(raw)):
                self.assertEqual(raw.decode(), extractor.get_text('https://example.invalid/test', path, extractor.blob_sha(raw)))
            self.assertEqual(raw, path.read_bytes())

    def test_truncated_github_tree_is_rejected(self):
        resources = [{'name': 'Prototypes', 'type': 'dir', 'sha': '1' * 40}]
        partial = {'tree': [], 'truncated': True}
        with patch.object(extractor, 'get_json', side_effect=[resources, partial, partial]) as get_tree:
            rows, report = extractor.fetch_fork('test', {'repo': 'example/game'})
        self.assertEqual([], rows)
        self.assertIn('неполное даже нерекурсивное дерево', report['error'])
        self.assertEqual(3, get_tree.call_count)

    def test_only_prototype_tree_is_requested_and_redirect_is_resolved(self):
        sha = '1' * 40
        resources = [{'name': 'Prototypes', 'type': 'dir', 'sha': sha,
                      'url': 'https://api.github.com/repos/new/game/contents/Resources/Prototypes?ref=dev'}]
        tree = {'tree': [{'type': 'blob', 'path': 'Entities/Objects/Tools/a.yml', 'sha': '2' * 40},
                         {'type': 'blob', 'path': 'Entities/Furniture/a.yml', 'sha': '3' * 40}], 'truncated': False}
        with patch.object(extractor, 'get_json', side_effect=[resources, tree]) as get_tree:
            blobs, actual = extractor.prototype_blobs('old/game', 'dev')
        self.assertEqual('new/game', actual)
        self.assertEqual({'Resources/Prototypes/Entities/Objects/Tools/a.yml': '2' * 40}, blobs)
        self.assertEqual(['https://api.github.com/repos/old/game/contents/Resources?ref=dev',
                          'https://api.github.com/repos/new/game/git/trees/' + sha + '?recursive=1'],
                         [call.args[0] for call in get_tree.call_args_list])

    def test_large_prototype_tree_is_split_without_using_partial_rows(self):
        root, child, blob = '1' * 40, '2' * 40, '3' * 40
        resources = [{'name': 'Prototypes', 'type': 'dir', 'sha': root}]
        partial = {'tree': [{'type': 'blob', 'path': 'Entities/Tools/partial.yml', 'sha': blob}], 'truncated': True}
        children = {'tree': [{'type': 'tree', 'path': 'Entities', 'sha': child}], 'truncated': False}
        full = {'tree': [{'type': 'blob', 'path': 'Tools/a.yml', 'sha': blob}], 'truncated': False}
        with patch.object(extractor, 'get_json', side_effect=[resources, partial, children, full]):
            blobs, actual = extractor.prototype_blobs('example/game', 'master')
        self.assertEqual({'Resources/Prototypes/Entities/Tools/a.yml': blob}, blobs)
        self.assertEqual('example/game', actual)

    def test_missing_prototype_directory_is_an_explicit_failure(self):
        with patch.object(extractor, 'get_json', return_value=[]):
            rows, report = extractor.fetch_fork('test', {'repo': 'example/game'})
        self.assertEqual([], rows)
        self.assertIn('не найден каталог Resources/Prototypes', report['error'])

    def test_api_token_is_optional_and_only_sent_to_api(self):
        with patch.dict(extractor.os.environ, {'GH_TOKEN': 'fixture-token'}), patch.object(extractor.urllib.request, 'urlopen', side_effect=[io.BytesIO(b'{}'), io.BytesIO(b'{}')]) as opener:
            extractor.get_json('https://api.github.com/repos/example/game')
            extractor.get_json('https://example.invalid/data')
        self.assertEqual('Bearer fixture-token', opener.call_args_list[0].args[0].get_header('Authorization'))
        self.assertIsNone(opener.call_args_list[1].args[0].get_header('Authorization'))

    def test_api_rate_limit_has_useful_diagnostic(self):
        error = extractor.urllib.error.HTTPError('https://api.github.com/example', 403, 'Forbidden', {'X-RateLimit-Remaining': '0'}, None)
        with patch.object(extractor.urllib.request, 'urlopen', side_effect=error):
            with self.assertRaisesRegex(RuntimeError, 'HTTP 403.*лимит API'):
                extractor.get_json('https://api.github.com/example')

    def test_legacy_blob_is_reused_and_promoted_to_shared_cache(self):
        raw = b'name: test\n'
        with tempfile.TemporaryDirectory() as directory:
            old = Path(directory) / 'old.txt'
            shared = Path(directory) / 'shared' / 'blob.txt'
            old.write_bytes(raw)
            with patch.object(extractor.urllib.request, 'urlopen', side_effect=AssertionError('unexpected network')):
                self.assertEqual(raw.decode(), extractor.get_text('https://example.invalid/test', shared, extractor.blob_sha(raw), old))
                self.assertEqual(raw, shared.read_bytes())
                old.unlink()
                self.assertEqual(raw.decode(), extractor.get_text('https://example.invalid/test', shared, extractor.blob_sha(raw)))

    def test_main_writes_one_verified_empty_fork(self):
        with tempfile.TemporaryDirectory() as directory:
            output = Path(directory) / 'one.json'
            registry = {'test': {'repo': 'example/game'}}
            report = {'fork': 'test', 'repo': 'example/game', 'branch': 'master', 'files': 2, 'items': 0, 'failed_files': 0}
            with patch.object(sys, 'argv', ['extractor', '--fork', 'test', '--output', str(output), '--workers', '1']), patch.object(extractor, 'fork_registry', return_value=registry), patch.object(extractor, 'fetch_fork', return_value=([], report)) as scan:
                self.assertEqual(0, extractor.main())
                scan.assert_called_once_with('test', registry['test'], 0, 1)
            self.assertEqual([report], json.loads(output.read_text())['reports'])

    def test_direct_all_is_rejected_before_fetching(self):
        with patch.object(sys, 'argv', ['extractor', '--fork', 'all', '--output', 'unused.json']), patch.object(extractor, 'fork_registry', side_effect=AssertionError('registry not needed')):
            with self.assertRaises(SystemExit) as result:
                extractor.main()
            self.assertEqual(2, result.exception.code)

class EquipmentSelectionTest(unittest.TestCase):
    def row(self, identity, component_types=(), path='Clothing/test.yml', **fields):
        proto = {
            'type': 'entity', 'id': identity,
            '_source_file': 'Resources/Prototypes/Entities/' + path,
            'components': [{'type': kind} if isinstance(kind, str) else kind for kind in component_types],
            **fields,
        }
        return extractor.extract_proto(proto, 'test', 'Test fork')

    def test_generic_items_and_cosmetic_clothes_are_excluded(self):
        rows = [self.row('Generic', ['Item', 'Sprite']),
                self.row('Costume', [{'type': 'Clothing', 'slots': ['HEAD']}, 'Item']),
                self.row('NamedArmorButNoEvidence', ['Item'])]
        items, excluded = extractor.select_equipment(rows)
        self.assertEqual([], items)
        self.assertEqual({'no_confirmed_equipment_role': 3}, excluded)

    def test_abstract_parent_is_not_exported_but_protective_child_is(self):
        parent = self.row('BaseFixture', ['Item', 'Armor', {'type': 'Clothing', 'slots': ['HEAD']}], abstract=True)
        child = self.row('ConcreteFixture', [], parent='BaseFixture')
        items, excluded = extractor.select_equipment([child, parent])
        self.assertEqual(['ConcreteFixture'], [row['prototype_id'] for row in items])
        self.assertEqual('armor_head', items[0]['category'])
        self.assertEqual(['HEAD'], items[0]['slots'])
        self.assertIn('Armor', items[0]['components'])
        self.assertNotIn('_abstract', items[0])
        self.assertEqual({'abstract': 1}, excluded)

    def test_removed_inherited_function_is_not_used_for_selection(self):
        parent = self.row('BaseFixture', ['Item', 'Armor', 'Clothing'], abstract=True)
        child = self.row('ChildFixture', [], parent='BaseFixture', removeComponents=['Armor'])
        items, excluded = extractor.select_equipment([parent, child])
        self.assertEqual([], items)
        self.assertEqual({'abstract': 1, 'no_confirmed_equipment_role': 1}, excluded)

    def test_functional_tools_medical_and_storage_are_kept(self):
        rows = [self.row('FixtureA', ['Item', 'Tool'], 'Tools/a.yml'),
                self.row('FixtureB', ['Item', 'Healing'], 'Medical/b.yml'),
                self.row('FixtureC', ['Item', 'Storage'], 'Storage/c.yml')]
        items, excluded = extractor.select_equipment(rows)
        self.assertEqual(['tool', 'medical', 'storage'], [row['category'] for row in items])
        self.assertEqual({}, excluded)

    def test_nonportable_and_nonitem_entities_are_excluded(self):
        rows = [self.row('Stationary', ['Storage']),
                self.row('LivingFixture', ['Item', 'Body', 'Tool']),
                self.row('EffectFixture', ['Item', 'Projectile'])]
        items, excluded = extractor.select_equipment(rows)
        self.assertEqual([], items)
        self.assertEqual({'no_portable_component': 1, 'non_item_entity': 1, 'projectile_entity': 1}, excluded)

    def test_broad_component_in_generic_path_does_not_override_tool(self):
        row = self.row('ToolFixture', ['Item', 'MeleeWeapon', 'Tool'], 'Tools/test.yml')
        items, excluded = extractor.select_equipment([row])
        self.assertEqual('tool', items[0]['category'])
        self.assertEqual({}, excluded)

    def test_scan_reports_candidate_and_exclusion_counts(self):
        content = '''- type: entity
  id: FixtureTool
  components:
  - type: Item
  - type: Tool
- type: entity
  id: FixtureGeneric
  components:
  - type: Item
'''
        path = 'Entities/Objects/Tools/test.yml'
        resources = [{'name': 'Prototypes', 'type': 'dir', 'sha': '1' * 40}]
        tree = {'tree': [{'type': 'blob', 'path': path, 'sha': '0' * 40}], 'truncated': False}
        with patch.object(extractor, 'get_json', side_effect=[resources, tree]), patch.object(extractor, 'get_text', return_value=content):
            rows, report = extractor.fetch_fork('test', {'repo': 'example/game'})
        self.assertEqual(['FixtureTool'], [row['prototype_id'] for row in rows])
        self.assertEqual(2, report['candidates'])
        self.assertEqual(1, report['items'])
        self.assertEqual({'no_confirmed_equipment_role': 1}, report['excluded'])
        self.assertEqual(0, report['failed_files'])
        self.assertEqual(0, report['unresolved_parent_count'])


class LocalizationAndCompactionTest(unittest.TestCase):
    def row(self, pid, name=None, desc=None, parents=()):
        return {'prototype_id': pid, 'name': name or pid, 'description': desc, 'parent_ids': list(parents),
                '_has_name': name is not None, '_has_desc': desc is not None, 'components': {}}

    def test_ftl_parser_reads_names_attributes_and_skips_placeables(self):
        ftl = 'ent-Helm = Шлем\n    .desc = Прочный\n    шлем.\nent-Bad = Привет { $x }\n# comment\n'
        parsed = extractor.parse_ftl(ftl)
        self.assertEqual('Шлем', parsed['ent-Helm'])
        self.assertEqual('Прочный шлем.', parsed['ent-Helm.desc'])
        self.assertNotIn('ent-Bad', parsed)

    def test_russian_has_priority_and_english_kept_in_name_en(self):
        rows = [self.row('Helm', 'security helmet', 'Standard gear.')]
        catalog = ({'ent-Helm': 'охранный шлем', 'ent-Helm.desc': 'Обычное снаряжение.'}, {'files': 1})
        with patch.object(extractor, 'fetch_locale_catalog', return_value=catalog):
            report = extractor.localize_equipment(rows, {r['prototype_id']: r for r in rows}, 'vanilla', {'repo': 'a/b'}, [])
        self.assertEqual('охранный шлем', rows[0]['name'])
        self.assertEqual('security helmet', rows[0]['name_en'])
        self.assertEqual('Обычное снаряжение.', rows[0]['description'])
        self.assertEqual('ru', rows[0]['lang'])
        self.assertEqual(1, report['translated_names'])

    def test_falls_back_to_english_and_inherits_name_from_parent(self):
        parent = self.row('Base', 'plain vest')
        child = self.row('Child', parents=['Base'])
        by_id = {'Base': parent, 'Child': child}
        with patch.object(extractor, 'fetch_locale_catalog', return_value=({}, {'files': 0})):
            extractor.localize_equipment([child], by_id, 'x', {'repo': 'a/b'}, [])
        self.assertEqual('plain vest', child['name'])
        self.assertEqual('en', child['lang'])
        self.assertIsNone(child['name_en'])

    def test_name_from_en_locale_when_yaml_has_none(self):
        rows = [self.row('Vest')]
        def fake(repo, branch, locale, paths):
            data = {'ru-RU': {}, 'en-US': {'ent-Vest': 'vest'}}[locale]
            return data, {'files': 1}
        with patch.object(extractor, 'fetch_locale_catalog', side_effect=fake):
            extractor.localize_equipment(rows, {'Vest': rows[0]}, 'x', {'repo': 'a/b'}, [])
        self.assertEqual('vest', rows[0]['name'])

    def test_compaction_keeps_only_displayed_data_and_is_idempotent(self):
        components = {
            'Item': {'size': 'Small', 'heldPrefix': 'x', 'soundPickup': {'path': '/a.ogg'}},
            'Sprite': {'sprite': 'A/b.rsi', 'state': 'icon', 'offset': '0,1', 'layers': [{'state': 'icon', 'map': ['x'], 'color': '#fff'}]},
            'Storage': {'maxItemSize': 'Small', 'whitelist': {'tags': ['A'] * 50}, 'grid': ['0,0,3,3']},
            'Appearance': {'visuals': {'big': 'yes'}},
            'Damageable': {'damageContainer': 'Biological'},
        }
        once = extractor.compact_components(components)
        self.assertEqual({'Item', 'Sprite', 'Storage'}, set(once))
        self.assertEqual({'size': 'Small', 'heldPrefix': 'x'}, once['Item'])
        self.assertEqual({'sprite': 'A/b.rsi', 'state': 'icon', 'layers': [{'state': 'icon'}]}, once['Sprite'])
        self.assertEqual({'maxItemSize': 'Small'}, once['Storage'])
        self.assertEqual(once, extractor.compact_components(once))

    def test_dead_locale_code_is_not_duplicated(self):
        source = PATH.read_text(encoding='utf-8')
        self.assertEqual(1, source.count('def localize_equipment'))
        self.assertEqual(1, source.count('def parse_ftl'))


if __name__ == '__main__':
    unittest.main()
