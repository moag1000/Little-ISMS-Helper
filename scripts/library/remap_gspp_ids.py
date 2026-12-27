#!/usr/bin/env python3
"""Carry hand-kept Grundschutz++ references over a BSI renumbering, by the stable UUID.

Usage: python3 scripts/library/remap_gspp_ids.py [<git-ref of the old catalogue>]   (default: HEAD)

The BSI renumbers Grundschutz++ requirements between publications (readable IDs such as `DET.3.1.2`
move, an ID can later mean another requirement); the `alt-identifier` UUID stays. Reviews and
policy rows are kept by readable ID, so after `build_bsi_grundschutz_plusplus.py` they must follow
the UUID. The script reads the catalogue as committed at <git-ref> (old) and the working-tree
catalogue (new), and rewrites the Grundschutz++ side of:

  - fixtures/library/mappings/derived_review_v1.json                (pairs[].target)
  - fixtures/library/mappings/panel_verdicts/bsi-it-grundschutz_to_bsi-gspp_review_v1.json  (targets[].target)
  - config/policy_norm_map.yaml                                      (keys of the `gspp:` blocks)

Substitution is simultaneous (an ID can swap places with another). A UUID missing from the new
catalogue stops the run: a withdrawn requirement needs a decision, not a silent drop.
Afterwards rerun derive_gspp_pivot_mappings.py, derive_itgs_gspp_review.py build and build_gspp_reuse_map.py.
"""

from __future__ import annotations

import json
import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
CATALOGUE = 'fixtures/library/catalogues/bsi-grundschutz-plusplus/catalogue.json'
REVIEW = ROOT / 'fixtures/library/mappings/derived_review_v1.json'
PANEL = ROOT / 'fixtures/library/mappings/panel_verdicts/bsi-it-grundschutz_to_bsi-gspp_review_v1.json'
POLICY_MAP = ROOT / 'config/policy_norm_map.yaml'


def rename_table(ref: str) -> dict[str, str]:
    old = json.loads(subprocess.check_output(['git', '-C', str(ROOT), 'show', f'{ref}:{CATALOGUE}']))
    new = json.loads((ROOT / CATALOGUE).read_text(encoding='utf-8'))
    new_by_uuid = {r['uuid']: r['id'] for r in new['requirements']}
    table: dict[str, str] = {}
    for r in old['requirements']:
        if r['uuid'] not in new_by_uuid:
            raise SystemExit(f'{r["id"]} ({r["uuid"]}) is gone from the new catalogue: decide by hand')
        if new_by_uuid[r['uuid']] != r['id']:
            table[r['id']] = new_by_uuid[r['uuid']]
    return table


def write_json(path: Path, doc: object) -> None:
    path.write_text(json.dumps(doc, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')


def main() -> None:
    table = rename_table(sys.argv[1] if len(sys.argv) > 1 else 'HEAD')

    review = json.loads(REVIEW.read_text(encoding='utf-8'))
    n_review = 0
    for pair in review['pairs']:
        if pair['target'] in table:
            pair['target'] = table[pair['target']]
            n_review += 1
    write_json(REVIEW, review)

    panel = json.loads(PANEL.read_text(encoding='utf-8'))
    n_panel = 0
    for verdicts in panel['requirements'].values():
        for verdict in verdicts:
            for t in verdict['targets']:
                if t['target'] in table:
                    t['target'] = table[t['target']]
                    n_panel += 1
    write_json(PANEL, panel)

    lines = POLICY_MAP.read_text(encoding='utf-8').split('\n')
    n_policy = 0
    in_gspp = False
    key = re.compile(r"^(\s+)'([A-Z]+(?:\.\d+)+)':(.*)$")
    for i, line in enumerate(lines):
        stripped = line.strip()
        if stripped.endswith(':') and not stripped.startswith("'"):
            in_gspp = stripped == 'gspp:'
            continue
        m = key.match(line)
        if in_gspp and m and m.group(2) in table:
            lines[i] = f"{m.group(1)}'{table[m.group(2)]}':{m.group(3)}"
            n_policy += 1
    POLICY_MAP.write_text('\n'.join(lines), encoding='utf-8')

    print(f'{len(table)} renumbered; rewritten: review pairs {n_review}, panel targets {n_panel}, policy rows {n_policy}')


if __name__ == '__main__':
    main()
