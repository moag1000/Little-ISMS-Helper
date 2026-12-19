# 06 — Quality Gates

Every push runs the repo gates listed in `scripts/quality/gates.yaml` (one step "Repo quality gates" of the `code-quality` job in `.github/workflows/ci.yml`; locally `python3 scripts/quality/run_gates.py --tier N`). Understanding these gates prevents
wasted CI cycles. This document explains the gate system, lists all active
gates, and shows how to add a new one.

---

## The Baseline Ratchet Pattern

Many gates work on the ratchet principle (not all; PHPStan gates use
`phpstan-gates-baseline.neon`):

1. A baseline file in `scripts/quality/baselines/` captures the **current**
   state of known violations.
2. On each CI run the gate re-scans the codebase and compares against the
   baseline.
3. If the scan finds **more** violations than the baseline records, CI fails.
4. If the scan finds **fewer** violations, CI fails on a stale entry (`--strict-shrink`) until you
   remove the resolved entries from the baseline.

This allows us to gate new violations without requiring the entire codebase to
be clean first ("brownfield ratchet").

---

## Running Gates Locally

One command, tier by the path of your change (tier table: CLAUDE.md, "Pflichtprogramm je PR"):

```bash
pip install pyyaml                                   # once; run_gates.py needs it
python3 scripts/quality/run_gates.py --list          # every gate with number, tier, baseline
python3 scripts/quality/run_gates.py --tier 1        # all gates of tier 0 and 1
python3 scripts/quality/run_gates.py --tier 3 --only stimulus_wiring,copy_slop
```

Every gate runs even if an earlier one failed, so one run shows all findings. Do not
loop over `check_*.py` by hand: scripts without a manifest entry are manual tools, and the
manifest knows each gate's baseline and arguments. The PHPStan-based gates (11, 65, 72, 85,
91-94, 97, 104-107) are not in the manifest; they run with `vendor/bin/phpstan analyse`.

---

## Gate Inventory

The numbered list of gates (number → script → what it checks) lives in
[`scripts/README.md`](../../scripts/README.md#gate-übersicht), derived from `scripts/quality/gates.yaml`
(the manifest is the authority: name, script, tier, baseline); that table and the
per-script sections below it are the explanation. Scripts in `scripts/quality/` without a CI step
(`check_translations.py`, `verify_translations_v2.py`, `check_missing_translations.sh`,
`check_aurora_icons_only.py`, `check_aurora_v4.sh`, `audit_eu_mappings.py`) are manual tools, not gates.

---

## Baselines

Current sizes: `wc -l scripts/quality/baselines/*.txt | sort -rn | head`. The manifest records each
baseline's allowed maximum (`baseline_max`); it may only fall (`GateManifestTest`). Gates with
`baseline_max: 0` have an empty baseline: a new finding is fixed, never listed
(`grep -B6 'baseline_max: 0' scripts/quality/gates.yaml`). Baselines with a `deadline:` are
cleaned up or dropped together with their gate.

---

## How to Add a New Gate

Usually: do not. The rule is in CLAUDE.md, "Keine neue Gate-Nummer ohne Beleg". A finding first
becomes a test case or fixture (`tests/PHPStan/Rule/Gate/Fixtures`, contract test with
auto-discovery), then a structural fix (one writer, rule on the entity). A new gate only when
the same mistake happened twice and no structural fix exists. Then:

1. **Write it as a PHPStan AST rule** with a fixture whose `// expect:` lines are its mutation
   table (`tests/PHPStan/Rule/Gate/`). Rules use static reflection only (no `class_exists()`,
   `is_subclass_of()`); see `scripts/README.md`, "Cloud-Threads". A Python script is only for
   things PHPStan cannot see (Twig, YAML, translations).
2. **List it in `scripts/quality/gates.yaml`** (never as a step in `ci.yml`; `GateManifestTest`
   fails otherwise): `id`, `gate` (next free number), `name`, `tier`, `run`, and `baselines` +
   `baseline_max` if it has a ratchet file. PHPStan rules need no manifest entry; they run in the
   PHPStan step, exceptions go to `phpstan-gates-baseline.neon` or a marker comment with a reason.
3. **Prove it**: break the protected property on purpose and see the gate go red, then restore
   (CLAUDE.md, "Fünf Fragen" question 4; mutation table in `scripts/README.md`).
4. **Document it** in `scripts/README.md` (row in the gate table plus a section).

---

## CI Workflow Location

All repo gates are run by one step of the `code-quality` job in `.github/workflows/ci.yml` (`run_gates.py`, manifest `scripts/quality/gates.yaml`)
(the other jobs run migrations, PHPUnit, JS tests, security and Docker builds).
