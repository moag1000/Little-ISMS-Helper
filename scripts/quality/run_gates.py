#!/usr/bin/env python3
"""
run_gates.py — run the repo quality gates listed in scripts/quality/gates.yaml.

    python3 scripts/quality/run_gates.py --tier 1        # gates of tier 0 and 1 (UI change)
    python3 scripts/quality/run_gates.py --tier 3        # everything (what CI runs on a code change)
    python3 scripts/quality/run_gates.py --tier 3 --only stimulus_wiring,copy_slop
    python3 scripts/quality/run_gates.py --list

Tiers (CLAUDE.md "Pflichtprogramm"): 0 docs/texts, 1 UI without a write path, 2 code without rights or writes,
3 write paths, rights, tenants, migrations. `--tier N` runs every gate whose tier is <= N.

Every gate runs even when an earlier one failed, so one run shows all findings. The output names the gate
("Gate 71: UI copy rules"), exactly as the per-step CI log did before. Exit 1 when any gate failed, 2 on a
broken manifest.
"""
from __future__ import annotations

import argparse
import subprocess
import sys
import time
from pathlib import Path

try:
    import yaml
except ImportError:  # pragma: no cover - CI and the cloud image ship PyYAML
    print("run_gates: PyYAML is required (pip install pyyaml)", file=sys.stderr)
    sys.exit(2)

ROOT = Path(__file__).resolve().parents[2]
MANIFEST = Path(__file__).resolve().parent / "gates.yaml"
TIERS = (0, 1, 2, 3)


def load(manifest: Path = MANIFEST) -> list[dict]:
    gates = (yaml.safe_load(manifest.read_text(encoding="utf-8")) or {}).get("gates", [])
    ids = [g.get("id") for g in gates]
    if len(ids) != len(set(ids)):
        raise ValueError("duplicate gate id in " + str(manifest))
    for g in gates:
        if g.get("tier") not in TIERS or not g.get("run") or not g.get("name"):
            raise ValueError(f"gate {g.get('id')!r}: needs name, run and a tier of {TIERS}")
    return gates


def label(gate: dict) -> str:
    return (f"Gate {gate['gate']}: " if gate.get("gate") else "") + gate["name"]


def run_one(gate: dict, github: bool) -> tuple[bool, float]:
    print(f"::group::{label(gate)}" if github else f"\n=== {label(gate)} ===", flush=True)
    started = time.monotonic()
    result = subprocess.run(["bash", "-c", "set -euo pipefail\n" + gate["run"]], cwd=ROOT)
    seconds = time.monotonic() - started
    if github:
        print("::endgroup::", flush=True)
        if result.returncode != 0:
            print(f"::error title={label(gate)}::failed (exit {result.returncode}) — see the group above", flush=True)
    return result.returncode == 0, seconds


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__.split("\n\n")[0])
    parser.add_argument("--tier", type=int, choices=TIERS, default=3)
    parser.add_argument("--only", help="comma separated gate ids or numbers")
    parser.add_argument("--list", action="store_true")
    args = parser.parse_args()
    try:
        gates = load()
    except (ValueError, OSError, yaml.YAMLError) as exc:
        print(f"run_gates: {exc}", file=sys.stderr)
        return 2

    if args.list:
        for g in gates:
            print(f"tier {g['tier']}  {label(g)}  [{g['id']}]")
        print(f"{len(gates)} gates")
        return 0

    wanted = {w.strip() for w in args.only.split(",")} if args.only else None
    selected = [g for g in gates if g["tier"] <= args.tier and (wanted is None or g["id"] in wanted or g.get("gate") in wanted)]
    if wanted is not None and not selected:
        print(f"run_gates: nothing matches {args.only}", file=sys.stderr)
        return 2

    github = bool(__import__("os").environ.get("GITHUB_ACTIONS"))
    failed: list[str] = []
    total = 0.0
    for g in selected:
        ok, seconds = run_one(g, github)
        total += seconds
        if not ok:
            failed.append(label(g))
    print(f"\nrun_gates: {len(selected) - len(failed)}/{len(selected)} gates passed (tier <= {args.tier}, {total:.0f}s).")
    for name in failed:
        print(f"  FAILED  {name}")
    return 1 if failed else 0


if __name__ == "__main__":
    sys.exit(main())
