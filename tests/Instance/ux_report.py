#!/usr/bin/env python3
"""UX night report (De-Slop finding D5, "dead stuff piles up"): numbers, never a gate.

Counts what nobody references any more — CSS classes, translation keys, routes no template links to, templates
nothing includes — and writes them to var/instance/results/ux.json. The nightly instance run
(tests/Instance/bin/report.php) shows each number with its change since the last run; tidying up is cheaper than
forbidding, so nothing here turns red. The counts are heuristics (a class built from two strings looks unused):
what matters is the trend, and the lists in ux-lists.json for whoever tidies.

  python3 tests/Instance/ux_report.py [--out var/instance/results]
"""
from __future__ import annotations

import argparse
import json
import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def read(path: Path) -> str:
    try:
        return path.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return ""


def files(base: str, *suffixes: str) -> list[Path]:
    return [p for p in (ROOT / base).rglob("*") if p.is_file() and p.suffix in suffixes]


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--out", default=str(ROOT / "var" / "instance" / "results"))
    out = Path(parser.parse_args().out)
    out.mkdir(parents=True, exist_ok=True)

    templates = files("templates", ".twig")
    php = files("src", ".php")
    js = [p for p in files("assets", ".js") if "/vendor/" not in str(p)]
    corpus_files = templates + php + js + files("config", ".yaml")
    text = {p: read(p) for p in corpus_files}
    corpus = "\n".join(text.values())
    tokens = set(re.findall(r"[A-Za-z0-9_-]+", corpus))
    strings = set(re.findall(r"""['"]([^'"\n]{1,200})['"]""", corpus))

    # CSS classes defined in our own sheets and referenced nowhere.
    defined: set[str] = set()
    for sheet in (ROOT / "assets" / "styles").glob("*.css"):
        if sheet.name.startswith("bootstrap"):
            continue
        css = re.sub(r"/\*.*?\*/", "", read(sheet), flags=re.S)
        css = re.sub(r"url\([^)]*\)", "", css)
        for selector in re.findall(r"([^{};]+)\{", css):
            defined.update(re.findall(r"\.(-?[A-Za-z_][\w-]*)", selector))
    unused_css = sorted(c for c in defined if c not in tokens and not any(c.startswith(t) for t in ("fa-icon-", "bi-")))

    # Translation keys no file names (dynamic prefixes from the registry count as used).
    prefixes = [
        line.split("\t")[0]
        for line in read(ROOT / "scripts" / "quality" / "dynamic_key_prefixes.txt").splitlines()
        if line and not line.startswith("#")
    ]
    unused_keys: list[str] = []
    total_keys = 0
    for path in sorted((ROOT / "translations").glob("*.de.yaml")):
        domain = path.name.split(".")[0]
        stack: list[tuple[int, str]] = []
        for raw in read(path).splitlines():
            if not raw.strip() or raw.lstrip().startswith("#"):
                continue
            indent = len(raw) - len(raw.lstrip())
            match = re.match(r"\s*(['\"]?)([^'\":#]+)\1\s*:(?:\s+(.*))?$", raw)
            if not match:
                continue
            while stack and stack[-1][0] >= indent:
                stack.pop()
            stack.append((indent, match.group(2)))
            if match.group(3) not in (None, "", "|", ">", "|-", ">-"):
                key = ".".join(k for _, k in stack)
                total_keys += 1
                if key not in strings and not any(key.startswith(p + ".") or key == p for p in prefixes):
                    unused_keys.append(domain + ":" + key)

    # Routes (own pages, not the API) whose name no template, class or config mentions.
    route_names: dict[str, Path] = {}
    for controller in files("src/Controller", ".php"):
        for name in re.findall(r"#\[Route\([^\]]*?name:\s*'([a-z0-9_]+)'", text.get(controller) or read(controller), flags=re.S):
            route_names[name] = controller
    unlinked = sorted(
        name
        for name, controller in route_names.items()
        if not any(name in value for path, value in text.items() if path != controller)
        and f"'{name}'" not in text.get(controller, "").replace(f"name: '{name}'", "")
    )

    # Templates nothing renders, includes or extends.
    unreferenced_templates = []
    for template in templates:
        rel = str(template.relative_to(ROOT / "templates"))
        if rel.startswith(("emails/", "pdf/", "bundles/")) or "/" not in rel and rel in {"base.html.twig"}:
            continue
        stem = rel
        if stem not in corpus and stem.removesuffix(".html.twig") not in corpus:
            unreferenced_templates.append(rel)

    numbers = {
        "unusedCssClasses": len(unused_css),
        "cssClassesDefined": len(defined),
        "unusedTranslationKeys": len(unused_keys),
        "translationKeysTotal": total_keys,
        "routesWithoutLink": len(unlinked),
        "routesTotal": len(route_names),
        "templatesWithoutReference": len(unreferenced_templates),
    }
    (out / "ux.json").write_text(json.dumps({"probe": "ux", "ok": True, "failures": [], "failureCount": 0, "numbers": numbers, "matrix": {}}, indent=2))
    (out / "ux-lists.json").write_text(
        json.dumps({"cssClasses": unused_css, "translationKeys": unused_keys, "routes": unlinked, "templates": unreferenced_templates}, indent=1)
    )
    print(json.dumps(numbers))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
