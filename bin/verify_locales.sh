#!/usr/bin/env bash
set -euo pipefail
cd /home/smaosa/Projects/filament-chatter
python3 <<'PY'
import json, subprocess, pathlib
root = pathlib.Path('.')
en = json.loads(subprocess.check_output(['php', 'bin/export-en-json.php'], text=True))

def flat(a, p=''):
    o = {}
    for k, v in a.items():
        kk = f'{p}.{k}' if p else k
        if isinstance(v, dict):
            o.update(flat(v, kk))
        else:
            o[kk] = v
    return o

stats = []
for loc in sorted(p.name for p in (root/'resources/lang').iterdir() if p.is_dir()):
    raw = subprocess.check_output(['php', '-r', f'echo json_encode(include "resources/lang/{loc}/chatter.php");'], text=True)
    f = flat(json.loads(raw))
    same = sum(1 for k,v in en.items() if f.get(k)==v)
    stats.append((same, loc))
    for k,v in en.items():
        for ph in [':plan', ':fields', ':subject', '{{ $record->name }}']:
            if ph in v and ph not in f.get(k, ''):
                print('BAD PLACEHOLDER', loc, k, ph, f.get(k))
stats.sort(reverse=True)
print('english_identical_count locale')
for same, loc in stats:
    print(f'{same:3d} {loc}')
PY
