#!/usr/bin/env python3
"""Hand tool (no gate): what share of the fixes was found before the merge?

A fix PR says where its bug came from in one line of its text:

    Gefunden: vorher (<Prüfung oder PR, die es angezeigt hat>)
    Gefunden: nachher (<Rundgang, Nachtlauf, Review, Produktion>)

"vorher" = a check or review in the PR process of some other change showed it before anything was merged.
The script counts those lines over the merged fix PRs of a period and prints the share, so the number
moves with the work instead of with a guess (on 2027-01-01, read from 80 diffs: 3 of 80).

Usage: python3 scripts/quality/fix_found_before_merge.py [--since 2027-01-02] [--repo owner/name]
Needs the `gh` CLI (REST only).
"""

from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys

DEFAULT_REPO = "moag1000/Little-ISMS-Helper"
FIX_TITLE = re.compile(r"^(fix|hotfix)(\(|:|!)", re.IGNORECASE)
MARK = re.compile(r"^\s*Gefunden:\s*(vorher|nachher)\b", re.IGNORECASE | re.MULTILINE)


def merged_fix_prs(repo: str, since: str) -> list[dict]:
    query = f"repo:{repo} is:pr is:merged merged:>={since} in:title fix"
    out = subprocess.run(
        ["gh", "api", "-X", "GET", "search/issues", "-f", f"q={query}", "-f", "per_page=100"],
        capture_output=True, text=True, check=True,
    ).stdout
    return [i for i in json.loads(out)["items"] if FIX_TITLE.match(i["title"])]


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--since", default="2027-01-02")
    parser.add_argument("--repo", default=DEFAULT_REPO)
    args = parser.parse_args()

    before = after = unmarked = 0
    for pr in merged_fix_prs(args.repo, args.since):
        match = MARK.search(pr.get("body") or "")
        if not match:
            unmarked += 1
        elif match.group(1).lower() == "vorher":
            before += 1
        else:
            after += 1

    marked = before + after
    print(f"Fix-PRs seit {args.since}: {marked + unmarked}, davon mit Herkunftszeile {marked}, ohne {unmarked}")
    if marked == 0:
        print("Keine Herkunftszeile gefunden: die Kennzahl ist noch nicht bestimmbar (kein Wert, nicht 0 %).")
        return 0
    print(f"vor dem Merge gefunden: {before} von {marked} ({100 * before / marked:.0f} %)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
