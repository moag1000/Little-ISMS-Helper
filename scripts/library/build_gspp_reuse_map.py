#!/usr/bin/env python3
"""Build the Grundschutz++ reuse map.

Usage: python3 scripts/library/build_gspp_reuse_map.py

Inputs (all in the repo, nothing is fetched):
  - fixtures/library/catalogues/bsi-grundschutz-plusplus/catalogue.json
  - fixtures/library/mappings/iso27001-2022_to_bsi-gspp_official_v1.yaml  (amtliches BSI-Mapping)

Output:
  - fixtures/library/catalogues/bsi-grundschutz-plusplus/reuse_map.json
      practice_iso_controls: GS++ practice -> ISO Annex A control IDs, so the compliance
      wizard scores a GS++ practice from the organisation's existing SoA (App\\Service\\Bsi\\GsppReuseMap).

Which GS++ requirements a policy carries is not generated: they are rows of
config/policy_norm_map.yaml, woven into the policy text. Deterministic — rerun after the
catalogue or the mapping changes.
"""

from __future__ import annotations

import json
import re
from collections import defaultdict
from pathlib import Path

import yaml

ROOT = Path(__file__).resolve().parents[2]
GSPP_DIR = ROOT / 'fixtures/library/catalogues/bsi-grundschutz-plusplus'
MAPPINGS = ROOT / 'fixtures/library/mappings'


def natural_key(identifier: str) -> list:
    return [int(p) if p.isdigit() else p for p in re.split(r'(\d+)', identifier)]


def mapping_targets(name: str) -> dict[str, set[str]]:
    data = yaml.safe_load((MAPPINGS / name).read_text(encoding='utf-8'))
    out: dict[str, set[str]] = defaultdict(set)
    for entry in data['mappings']:
        for target in entry.get('targets') or [entry['target']]:
            out[str(entry['source'])].add(str(target))
    return out


def main() -> None:
    catalogue = {
        row['id']: row
        for row in json.loads((GSPP_DIR / 'catalogue.json').read_text(encoding='utf-8'))['requirements']
    }
    annex = mapping_targets('iso27001-2022_to_bsi-gspp_official_v1.yaml')

    practice_iso: dict[str, set[str]] = defaultdict(set)
    for control, targets in annex.items():
        for target in targets:
            practice_iso[catalogue[target]['practice']].add(control.removeprefix('A.'))

    reuse_map = {
        '_generated_by': 'scripts/library/build_gspp_reuse_map.py',
        'practice_iso_controls': {
            practice: sorted(controls, key=natural_key) for practice, controls in sorted(practice_iso.items())
        },
    }
    (GSPP_DIR / 'reuse_map.json').write_text(
        json.dumps(reuse_map, ensure_ascii=False, indent=2) + '\n', encoding='utf-8'
    )
    print(f'{len(practice_iso)} practices with ISO controls')


if __name__ == '__main__':
    main()
