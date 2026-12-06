#!/usr/bin/env python3
"""Показывает возможные англоязычные комментарии, ничего не меняя."""
from pathlib import Path
import re
import tokenize

ROOT = Path(__file__).resolve().parents[1]
DIRECTORIES = ('app', 'config', 'database', 'routes', 'bootstrap', 'resources', 'public/js', 'tests', 'tools', 'docker')
ENGLISH = re.compile(r'[A-Za-z]{3,}')
RUSSIAN = re.compile(r'[А-Яа-яЁё]')
LINE = re.compile(r'^\s*(?://|/\*\*?|\*\s|#\s|<!--|\{\{--)(.*)')


def candidate(value):
    value = value.strip()
    return bool(ENGLISH.search(value) and not RUSSIAN.search(value) and not value.startswith(('@', 'SPDX-', 'Copyright', '!', 'coding:', 'http')))


def inspect(path):
    if path.suffix == '.py':
        try:
            with tokenize.open(path) as source:
                for token in tokenize.generate_tokens(source.readline):
                    if token.type == tokenize.COMMENT and candidate(token.string.lstrip('# ')):
                        yield token.start[0], token.string.strip()
        except (OSError, SyntaxError, tokenize.TokenError, UnicodeError) as error:
            print(f'Не удалось проверить {path.relative_to(ROOT)}: {error}')
        return
    for number, line in enumerate(path.read_text(encoding='utf-8', errors='replace').splitlines(), 1):
        match = LINE.match(line)
        if match and candidate(match[1]):
            yield number, line.strip()


def main():
    count = 0
    for directory in DIRECTORIES:
        for path in sorted((ROOT / directory).rglob('*')):
            if not path.is_file() or path.suffix not in {'.php', '.js', '.css', '.py', '.sh'} or '__pycache__' in path.parts:
                continue
            for number, comment in inspect(path):
                print(f'{path.relative_to(ROOT)}:{number}: {comment}')
                count += 1
    print(f'Кандидатов для ручной проверки: {count}. Это эвристика, а не доказательство полноты перевода.')


if __name__ == '__main__':
    main()
