#!/usr/bin/env python3
"""Build fixtures/library/catalogues/bsi-risikomanagement/catalogue.json.

Source: the OSCAL catalogue "BSI Anforderungen zum Risikomanagement" of the BSI
Stand-der-Technik-Bibliothek (CC BY-SA 4.0), control_layer/Risikomanagement/.

    git clone https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek /tmp/sdt
    python3 scripts/library/build_bsi_risikomanagement.py /tmp/sdt

Same record shape as the Grundschutz++ catalogue (build_bsi_grundschutz_plusplus.py);
the stable identity of a requirement is its alt-identifier UUID, the readable ID
(RRM.1, RBU.4 ...) is the property `label`.
"""
from __future__ import annotations

import json
import re
import subprocess
import sys
from collections import OrderedDict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'fixtures/library/catalogues/bsi-risikomanagement/catalogue.json'
REPO_URL = 'https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek'
CATALOGUE_PATH = 'control_layer/Risikomanagement/BSI-Anforderungen-zum-Risikomanagement-catalog.json'


def prop(obj: dict, name: str) -> list[str]:
    return [p['value'] for p in obj.get('props', []) if p.get('name') == name]


def label(obj: dict) -> str:
    return (prop(obj, 'label') or [obj['id']])[0]


def render_prose(text: str, params: dict[str, dict]) -> str:
    def repl(m: re.Match) -> str:
        param = params.get(m.group(1))
        if param is None:
            return m.group(0)
        values = param.get('values') or []
        return values[0] if values else '[' + (param.get('label') or m.group(1)) + ']'

    return re.sub(r'\{\{\s*insert:\s*param,\s*([^}\s]+)\s*\}\}', repl, text).strip()


def walk(node: dict, group: dict, parent: str | None, out: list) -> None:
    for ctrl in node.get('controls', []):
        out.append((ctrl, group, parent))
        walk(ctrl, group, label(ctrl), out)


def main() -> None:
    sdt = Path(sys.argv[1] if len(sys.argv) > 1 else '/tmp/sdt')
    data = json.loads((sdt / CATALOGUE_PATH).read_text(encoding='utf-8'))['catalog']
    meta = data['metadata']
    commit = subprocess.run(['git', '-C', str(sdt), 'rev-parse', 'HEAD'], capture_output=True, text=True, check=True).stdout.strip()

    rows: list = []
    for group in data.get('groups', []):
        walk(group, group, None, rows)

    requirements = []
    for ctrl, group, parent in rows:
        params = {p['id']: p for p in ctrl.get('params', [])}
        parts = {p['name']: p for p in ctrl.get('parts', [])}
        stm = parts.get('statement', {})
        requirements.append(OrderedDict([
            ('id', label(ctrl)),
            ('parent', parent),
            ('topic', label(group)),
            ('title', ctrl.get('title', '')),
            ('statement', render_prose(stm.get('prose', ''), params)),
            ('guidance', render_prose(parts.get('guidance', {}).get('prose', ''), params)),
            ('modal_verb', (prop(stm, 'modal_verb') or [''])[0]),
            ('sec_level', (prop(ctrl, 'sec_level') or [''])[0]),
            ('uuid', (prop(ctrl, 'alt-identifier') or [None])[0]),
        ]))

    ids = [r['id'] for r in requirements]
    if len(ids) != len(set(ids)) or any(r['uuid'] is None or r['statement'] == '' for r in requirements):
        raise SystemExit('catalogue has duplicate IDs, missing UUIDs or empty statements')

    catalogue = OrderedDict([
        ('source', OrderedDict([
            ('title', meta.get('title')),
            ('publisher', 'Bundesamt für Sicherheit in der Informationstechnik (BSI)'),
            ('version', meta.get('version')),
            ('last_modified', meta.get('last-modified')),
            ('repository', REPO_URL),
            ('commit', commit),
            ('path', CATALOGUE_PATH),
            ('license', 'CC BY-SA 4.0'),
            ('attribution', 'BSI Anforderungen zum Risikomanagement © Bundesamt für Sicherheit in der '
                            'Informationstechnik, CC BY-SA 4.0. Inhalt unverändert übernommen; '
                            'Parameter-Platzhalter aufgelöst, Struktur für den Import vereinfacht.'),
        ])),
        ('groups', [OrderedDict([('id', label(g)), ('title', g.get('title', ''))]) for g in data.get('groups', [])]),
        ('requirements', requirements),
    ])
    OUT.write_text(json.dumps(catalogue, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    print(f'{len(requirements)} requirements -> {OUT.relative_to(ROOT)} (commit {commit[:7]})')


if __name__ == '__main__':
    main()
