#!/usr/bin/env python3
"""Print the slowest test classes of a PHPUnit junit file as a Markdown table (CI job summary)."""
import collections
import sys
import xml.etree.ElementTree as ET

classes: dict[str, float] = collections.defaultdict(float)
tests: dict[str, int] = collections.defaultdict(int)
total = 0.0
for case in ET.parse(sys.argv[1]).getroot().iter("testcase"):
    key = case.get("file") or case.get("classname") or "?"
    t = float(case.get("time") or 0)
    classes[key] += t
    tests[key] += 1
    total += t
# every file with its seconds in the job log, to refresh scripts/ci/test_weights.json (one `TESTTIME s file` line each)
for key, t in sorted(classes.items(), key=lambda kv: -kv[1]):
    print(f"TESTTIME {t:.2f} {key}", file=sys.stderr)
print(f"### Slowest test classes (sum of all tests: {total:.0f} s)\n")
print("| s | tests | file |\n|---:|---:|---|")
for key, t in sorted(classes.items(), key=lambda kv: -kv[1])[:25]:
    print(f"| {t:.1f} | {tests[key]} | {key} |")
