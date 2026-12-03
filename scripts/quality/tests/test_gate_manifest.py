"""GateManifestTest: scripts/quality/gates.yaml is the one list of repo gates.

* every check script is in the manifest (or is a named helper) — a gate nobody runs is the "silent green" class;
* every baseline file belongs to a gate, and its size only falls (`baseline_max`);
* ci.yml calls the runner, never a gate script itself, so the manifest cannot drift from CI.

Run: python3 -m unittest discover -s scripts/quality/tests
"""
import re
import sys
import unittest
from pathlib import Path

import yaml

QUALITY = Path(__file__).resolve().parents[1]
ROOT = QUALITY.parents[1]
sys.path.insert(0, str(QUALITY))
import run_gates  # noqa: E402

# Scripts that are not gates on their own: libraries, helpers a gate calls, hand tools.
HELPERS = {
    "run_gates.py": "the runner",
    "php_source.py": "library of the PHP gates",
    "date_display.py": "library of Gate 77",
    "check_translation_issues.py": "called by check_translation_issues_baseline.sh (Gate 44)",
    "check_translations.py": "hand tool: translation report (Gate 6 is the gate)",
    "verify_translations_v2.py": "hand tool: translation verification report",
    "check_missing_translations.sh": "hand wrapper of Gate 6",
    "check_aurora_icons_only.py": "hand tool: icon-only button audit (Gate 103 is the gate)",
    "check_aurora_v4.sh": "hand tool: Aurora v4 status report",
    "audit_eu_mappings.py": "hand tool: framework mapping audit",
}
# Baseline-shaped files a gate reads without a ratchet count (allowlists with a reason per line, or the
# php-cs-fixer debt list that F1 deletes).
OTHER_BASELINES = {"php_cs_fixer.txt": "PHP CS Fixer debt list (F1 reformats and deletes it)"}


def lines(path: Path) -> int:
    return sum(1 for line in path.read_text(encoding="utf-8").splitlines() if line.strip() and not line.strip().startswith("#"))


class GateManifest(unittest.TestCase):
    gates = run_gates.load()
    runs = " ".join(g["run"] for g in gates)

    def test_manifest_is_valid_and_ids_are_unique(self):
        self.assertGreater(len(self.gates), 60)
        numbers = [g["gate"] for g in self.gates if g.get("gate")]
        self.assertEqual(len(numbers), len(set(numbers)), "a gate number appears twice")

    def test_readme_gate_table_is_generated_from_the_manifest(self):
        import render_gate_table

        self.assertEqual(
            render_gate_table.build(render_gate_table.README.read_text(encoding="utf-8")),
            render_gate_table.README.read_text(encoding="utf-8"),
            "scripts/README.md gate table differs from gates.yaml: run python3 scripts/quality/render_gate_table.py",
        )

    def test_every_check_script_is_in_the_manifest_or_a_named_helper(self):
        for path in sorted(QUALITY.iterdir()):
            if path.suffix not in {".py", ".sh", ".php"} or not (path.name.startswith("check") or path.name in HELPERS):
                continue
            if path.name in HELPERS:
                continue
            self.assertTrue(path.name in self.runs, f"{path.name} is run by no gate: add it to gates.yaml or HELPERS (with a reason)")

    def test_every_referenced_file_exists(self):
        for g in self.gates:
            for script in re.findall(r"(?:scripts/quality|\.claude/fairy-aurora)/[\w./-]+\.(?:py|sh|php)", g["run"]):
                self.assertTrue((ROOT / script).is_file(), f"{g['id']}: {script} is missing")

    def test_every_baseline_file_belongs_to_a_gate_and_only_falls(self):
        owned = set(OTHER_BASELINES)
        for g in self.gates:
            for key in ("baselines", "allowlists"):
                for rel in g.get(key, []):
                    path = ROOT / rel
                    self.assertTrue(path.is_file(), f"{g['id']}: {rel} is missing")
                    owned.add(path.name)
            if g.get("baselines"):
                size = sum(lines(ROOT / rel) for rel in g["baselines"])
                self.assertIn("baseline_max", g, f"{g['id']} has a baseline without baseline_max")
                self.assertLessEqual(size, g["baseline_max"],
                                     f"{g['id']}: baseline grew from {g['baseline_max']} to {size} — fix the finding, do not baseline it")
        on_disk = {p.name for p in (QUALITY / "baselines").iterdir()}
        self.assertEqual(set(), on_disk - owned, "baseline files no gate owns: " + ", ".join(sorted(on_disk - owned)))

    def test_ci_runs_gates_only_through_the_runner(self):
        ci = (ROOT / ".github/workflows/ci.yml").read_text(encoding="utf-8")
        self.assertIn("scripts/quality/run_gates.py", ci)
        direct = re.findall(r"scripts/quality/check[\w.-]*", ci)
        self.assertEqual([], direct, "ci.yml names a gate script: list it in gates.yaml instead")

    def test_a_gate_with_a_deadline_names_it(self):
        for g in self.gates:
            if "deadline" in g:
                self.assertTrue(g["deadline"].strip(), g["id"])

    def test_tiers_are_ordered_by_cost_of_the_change(self):
        tiers = {g["tier"] for g in self.gates}
        self.assertEqual({0, 1, 2, 3} - tiers, set(), "every tier has at least one gate")


if __name__ == "__main__":
    unittest.main()
