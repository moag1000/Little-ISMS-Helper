#!/usr/bin/env python3
"""Split the PHPUnit suite into N balanced shards for parallel CI jobs.

Usage:
  phpunit_shard.py --shard 2 --of 4 > phpunit.shard.xml   # config for one shard
  phpunit_shard.py --check --of 4                         # every test file in exactly one shard

Every `*Test.php` under tests/
fixtures that PHPUnit does not run) lands in exactly one shard, so a new test needs no registration and
none can fall out. Balance: greedy longest-first on a weight per file — measured seconds from
scripts/ci/test_weights.json (file → seconds, optional) else a size estimate (kernel/web tests cost
far more than plain unit tests). Deterministic: the same tree gives the same shards in every job.
"""
import argparse
import json
import re
import sys
from pathlib import Path
from xml.sax.saxutils import quoteattr

ROOT = Path(__file__).resolve().parents[2]
KERNEL = re.compile(r"extends\s+(WebTestCase|KernelTestCase|ApiTestCase)|ContractTestCase|loginUser\(")


def test_files() -> list[str]:
    files = []
    for path in sorted((ROOT / "tests").rglob("*Test.php")):
        rel = path.relative_to(ROOT).as_posix()
        files.append(rel)
    return files


def weight(rel: str, measured: dict[str, float]) -> float:
    if rel in measured:
        return max(measured[rel], 0.05)
    text = (ROOT / rel).read_text(encoding="utf-8", errors="ignore")
    lines = text.count("\n") + 1
    # estimate: a kernel/web test class boots the container and builds fixtures (seconds), a plain one is ms
    return (3.0 + lines / 40.0) if KERNEL.search(text) else (0.2 + lines / 400.0)


def shards(count: int) -> list[list[str]]:
    weights_file = ROOT / "scripts/ci/test_weights.json"
    measured = json.loads(weights_file.read_text()) if weights_file.exists() else {}
    items = sorted(((weight(f, measured), f) for f in test_files()), key=lambda x: (-x[0], x[1]))
    bins: list[list[str]] = [[] for _ in range(count)]
    load = [0.0] * count
    for w, f in items:
        i = min(range(count), key=lambda k: (load[k], k))
        bins[i].append(f)
        load[i] += w
    return [sorted(b) for b in bins]


def main() -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument("--of", type=int, required=True)
    ap.add_argument("--shard", type=int)
    ap.add_argument("--check", action="store_true")
    args = ap.parse_args()
    parts = shards(args.of)
    if args.check:
        flat = [f for p in parts for f in p]
        assert len(flat) == len(set(flat)) == len(test_files()), "a test file is missing or twice in the shards"
        print("shards:", [len(p) for p in parts], "files:", len(flat))
        return 0
    if not args.shard or not 1 <= args.shard <= args.of:
        print("--shard N (1..of) required", file=sys.stderr)
        return 2
    base = (ROOT / "phpunit.dist.xml").read_text()
    entries = "\n".join(f"            <file>{f}</file>" for f in parts[args.shard - 1])
    suite = f'        <testsuite name="shard {args.shard}/{args.of}">\n{entries}\n        </testsuite>'
    out = re.sub(r"<testsuite name=\"Project Test Suite\">.*?</testsuite>", lambda _m: suite.strip(), base, flags=re.S)
    # the config sits in the repo root, so relative paths stay valid
    print(out)
    return 0


if __name__ == "__main__":
    sys.exit(main())
