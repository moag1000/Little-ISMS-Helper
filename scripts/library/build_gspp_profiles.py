#!/usr/bin/env python3
"""Build fixtures/library/catalogues/bsi-grundschutz-plusplus/profiles.json.

The BSI publishes profiles of Grundschutz++ (supply chain, DIVA, WLAN, web server) in the Stand-der-Technik-Bibliothek
(CC BY-SA 4.0). Each profile is a selection of Grundschutz++ requirements; its resolved catalogue carries the same
alt-identifier UUIDs. This script stores, per profile, the current readable IDs of those requirements. They feed the
profile filter of the requirement list. Run it right after build_bsi_grundschutz_plusplus.py (same library commit),
because the readable IDs follow the BSI's renumbering.

    python3 scripts/library/build_gspp_profiles.py /tmp/sdt
"""
from __future__ import annotations

import json
import subprocess
import sys
from collections import OrderedDict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
DIR = ROOT / 'fixtures/library/catalogues/bsi-grundschutz-plusplus'
REPO_URL = 'https://github.com/BSI-Bund/Stand-der-Technik-Bibliothek'

# key -> (German title, path in the library)
PROFILES = OrderedDict([
    ('lieferkette', ('Lieferkettensicherheit', 'control_layer/Lieferkettensicherheit/Lieferkettensicherheit-resolved_catalog.json')),
    ('diva', ('DIVA – Identitäten, Zugriff und Absicherung', 'control_layer/DIVA/DIVA-resolved_catalog.json')),
    ('wlan_enterprise', ('WLAN Enterprise', 'control_layer/WLAN-Enterprise/WLAN-Enterprise-resolved_catalog.json')),
    ('wlan_personal', ('WLAN Personal und Gastnetze', 'control_layer/WLAN-Personal-und-Gastnetze/WLAN-Personal-und-Gastnetze-resolved_catalog.json')),
    ('webserver', ('Webserver', 'control_layer/Webserver/Webserver-resolved_catalog.json')),
])


def uuids(node: dict, out: list[str]) -> None:
    for ctrl in node.get('controls', []):
        out += [p['value'] for p in ctrl.get('props', []) if p.get('name') == 'alt-identifier']
        uuids(ctrl, out)
    for group in node.get('groups', []):
        uuids(group, out)


def main() -> None:
    sdt = Path(sys.argv[1] if len(sys.argv) > 1 else '/tmp/sdt')
    commit = subprocess.run(['git', '-C', str(sdt), 'rev-parse', 'HEAD'], capture_output=True, text=True, check=True).stdout.strip()
    gspp = json.loads((DIR / 'catalogue.json').read_text(encoding='utf-8'))
    if gspp['source']['commit'] != commit:
        raise SystemExit(f"catalogue.json was built from {gspp['source']['commit'][:7]}, the library is at {commit[:7]}: "
                         'run build_bsi_grundschutz_plusplus.py first')
    id_of = {r['uuid']: r['id'] for r in gspp['requirements']}

    profiles = OrderedDict()
    for key, (title, path) in PROFILES.items():
        catalog = json.loads((sdt / path).read_text(encoding='utf-8'))['catalog']
        found: list[str] = []
        uuids(catalog, found)
        unknown = [u for u in found if u not in id_of]
        if unknown:
            raise SystemExit(f'profile {key}: {len(unknown)} requirements are not in Grundschutz++ ({unknown[:3]})')
        profiles[key] = OrderedDict([
            ('title', title),
            ('version', catalog['metadata'].get('version')),
            ('path', path),
            ('requirements', sorted({id_of[u] for u in found})),
        ])

    doc = OrderedDict([
        ('source', OrderedDict([
            ('repository', REPO_URL),
            ('commit', commit),
            ('license', 'CC BY-SA 4.0'),
            ('attribution', 'Profile © Bundesamt für Sicherheit in der Informationstechnik, CC BY-SA 4.0. '
                            'Auswahl der Grundschutz++-Anforderungen je Profil, auf die Kennungen der Anforderungen aufgelöst.'),
        ])),
        ('profiles', profiles),
    ])
    (DIR / 'profiles.json').write_text(json.dumps(doc, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
    print({k: len(v['requirements']) for k, v in profiles.items()}, 'commit', commit[:7])


if __name__ == '__main__':
    main()
