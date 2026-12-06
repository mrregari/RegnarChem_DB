import importlib.util
import io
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
        with patch.object(extractor, 'get_json', return_value={'tree': [], 'truncated': True}) as get_tree:
            rows, report = extractor.fetch_fork('test', {'repo': 'example/game'})
        self.assertEqual([], rows)
        self.assertIn('incomplete source tree', report['error'])
        self.assertEqual(1, len(get_tree.call_args.args))  # no stale tree cache passed


if __name__ == '__main__':
    unittest.main()
