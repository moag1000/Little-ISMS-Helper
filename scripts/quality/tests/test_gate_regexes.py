#!/usr/bin/env python3
"""Regexes of the gates: no exponential backtracking, and every end tag a browser accepts closes the element."""
from __future__ import annotations

import importlib.util
import subprocess
import sys
import unittest
from pathlib import Path

QUALITY = Path(__file__).resolve().parents[1]


def load(name: str):
    sys.path.insert(0, str(QUALITY))
    spec = importlib.util.spec_from_file_location(name, QUALITY / f"{name}.py")
    module = importlib.util.module_from_spec(spec)
    sys.modules[name] = module
    spec.loader.exec_module(module)
    return module


# gate, pattern, text that made the old pattern backtrack exponentially
HOSTILE = [
    ("check_ddl_transactional", "RE_IS_TRANSACTIONAL_FALSE",
     "'public function isTransactional(): bool {' + '//' * 200 + ' x'"),
    ("check_stimulus_wiring", "ACTION_TOKEN", "'a--' + '---' * 200 + '!'"),
    ("check_copy_slop", "KEY_SHAPED", "'#-' + '.-' * 200 + ' '"),
]


class BacktrackingTest(unittest.TestCase):
    def test_hostile_text_is_rejected_at_once(self):
        for gate, pattern, text in HOSTILE:
            with self.subTest(gate=gate):
                code = (f"import sys; sys.path.insert(0, {str(QUALITY)!r}); import {gate} as g; "
                        f"sys.exit(1 if g.{pattern}.search({text}) else 0)")
                # A subprocess, because a running regex cannot be interrupted from within.
                self.assertEqual(0, subprocess.run([sys.executable, "-c", code], timeout=10).returncode)


class AcceptedFormsTest(unittest.TestCase):
    def test_is_transactional_false(self):
        rx = load("check_ddl_transactional").RE_IS_TRANSACTIONAL_FALSE
        head = "public function isTransactional(): bool\n{\n"
        for body in ("return false;\n}", "// DDL\n // commits\n\n return false; // why\n}", "return false; }"):
            self.assertTrue(rx.search(head + body), body)
        for body in ("return true;\n}", "// return false;\n return true;\n}", "// return false;\n}"):
            self.assertFalse(rx.search(head + body), body)

    def test_action_token(self):
        rx = load("check_stimulus_wiring").ACTION_TOKEN
        match = rx.match("keydown.enter->admin--user-list#open:prevent")
        self.assertEqual(("admin--user-list", "open"), (match["id"], match["m"]))
        self.assertIsNone(rx.match("click->Foo#bar"))

    def test_key_shaped(self):
        rx = load("check_copy_slop").KEY_SHAPED
        for key in ("risk.title", "fa-bulk-bar--brand", "a/b.c/d", "#id", "x..y"):
            self.assertTrue(rx.match(key), key)
        for text in ("Gespeichert.", "two words", "a/", "a/b.", "a/.b"):
            self.assertFalse(rx.match(text), text)


class EndTagTest(unittest.TestCase):
    END_TAGS = ("</script>", "</script >", "</SCRIPT>", "</script\n x>")

    def test_script_element_ends_at_every_browser_end_tag(self):
        patterns = {
            "check_native_dialogs": "RE_SCRIPT",
            "check_page_semantics": "PRINT_ONLY",
            "check_copy_slop": "SCRIPT_STYLE",
            "check_pdf_i18n": "STYLE_SCRIPT",
            "date_display": "_SCRIPT",
        }
        for gate, name in patterns.items():
            rx = getattr(load(gate), name)
            for end in self.END_TAGS:
                with self.subTest(gate=gate, end=end):
                    self.assertEqual("ab", rx.sub("", f"a<script>x = 1{end}b"))


if __name__ == "__main__":
    unittest.main()
