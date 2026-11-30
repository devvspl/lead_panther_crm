"""Read-only source audit. No character conversion or file rewriting."""
from pathlib import Path
import json
import re

ROOT = Path(__file__).resolve().parents[1]
extensions = {'.php', '.blade.php', '.js', '.css', '.json', '.html', '.vue', '.md', '.sql'}
result = {'files_scanned': 0, 'invalid_utf8': [], 'unexpected_bom': [], 'replacement_characters': [], 'mojibake_review': []}
pattern = re.compile(r'\u00c3[\u0080-\u00bf]|\u00e0[\u00a4-\u00af]|\u00e2\u20ac|\u00f0\u0178')
for directory in ['app', 'resources', 'routes', 'config', 'database', 'scripts', 'tests', 'project-documentation']:
    for path in (ROOT / directory).rglob('*'):
        if not path.is_file() or path.suffix not in extensions:
            continue
        result['files_scanned'] += 1
        relative = path.relative_to(ROOT).as_posix()
        try:
            text = path.read_bytes().decode('utf-8')
        except UnicodeDecodeError:
            result['invalid_utf8'].append(relative)
            continue
        if text.startswith('\ufeff'):
            result['unexpected_bom'].append(relative)
        for line, value in enumerate(text.splitlines(), 1):
            if '\ufffd' in value:
                result['replacement_characters'].append({'file': relative, 'line': line})
            if pattern.search(value):
                # Compatibility parsers and explicit regression fixtures require human classification.
                result['mojibake_review'].append({'file': relative, 'line': line})
print(json.dumps(result, indent=2))
raise SystemExit(bool(result['invalid_utf8'] or result['unexpected_bom'] or result['replacement_characters']))
