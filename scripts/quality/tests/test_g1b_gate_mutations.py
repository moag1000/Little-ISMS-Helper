"""G1b mutation counter-check (G145-G158): the Python gates turn red on the mutations that used to stay green.

One test per mutation next to a green control, so a gate that fails on everything cannot pass.
G141-G144 (Gate 64) fall away: the gate is gone, JsonErrorSubscriber answers a JSON caller with JSON.

Run: python3 -m unittest discover -s scripts/quality/tests
"""
import contextlib
import importlib.util
import io
import sys
import tempfile
import unittest
from pathlib import Path

QUALITY = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(QUALITY))


def load(name):
    spec = importlib.util.spec_from_file_location(f"g1b_{name}", QUALITY / f"{name}.py")
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


prepare = load("check_no_prepare_execute_migrations")
ddl = load("check_ddl_transactional")
methods = load("check_entity_method_exists")
a11y = load("check_a11y_static")

MIGRATION = """<?php
final class Version1 extends AbstractMigration
{
%s
    public function up(Schema $schema): void
    {
        %s
    }
}
"""
OVERRIDE = "    public function isTransactional(): bool { return false; }"


class PrepareExecute(unittest.TestCase):
    def findings(self, sql: str) -> int:
        with tempfile.TemporaryDirectory() as tmp:
            (Path(tmp) / "Version1.php").write_text(MIGRATION % ("", sql))
            prepare.MIG_DIR = Path(tmp)
            return len(prepare.scan())

    def test_control_plain_ddl_is_fine(self):
        self.assertEqual(0, self.findings("$this->addSql('ALTER TABLE x ADD y INT');"))

    def test_g145_literal_prepare_and_execute_without_semicolon(self):
        self.assertGreater(self.findings("""$this->addSql("PREPARE s FROM 'ALTER TABLE x ADD y INT'");"""), 0)
        self.assertGreater(self.findings("""$this->addSql("EXECUTE s");"""), 0)

    def test_g146_keyword_split_over_literals(self):
        self.assertGreater(self.findings("""$this->addSql('PRE' . 'PARE s FROM @' . 'sql');"""), 0)


class DdlTransactional(unittest.TestCase):
    def verdict(self, override: str, sql: str):
        with tempfile.NamedTemporaryFile("w", suffix=".php", delete=False) as fh:
            fh.write(MIGRATION % (override, f"$this->addSql('{sql}');"))
        has_ddl, has_override, _ = ddl.scan(Path(fh.name))
        return has_ddl, has_override

    def test_control_override_present(self):
        self.assertEqual((True, True), self.verdict(OVERRIDE, "ALTER TABLE x ADD y INT"))

    def test_g147_override_only_in_a_comment_counts_for_nothing(self):
        self.assertEqual((True, False), self.verdict("    /*" + OVERRIDE + "*/", "ALTER TABLE x ADD y INT"))

    def test_g148_implicit_commit_statements_are_ddl(self):
        for sql in ("RENAME TABLE a TO b", "TRUNCATE TABLE a", "CREATE FULLTEXT INDEX i ON a (b)"):
            self.assertEqual((True, False), self.verdict("", sql), sql)


    def schema_api(self, override: str, body: str):
        with tempfile.NamedTemporaryFile("w", suffix=".php", delete=False) as fh:
            fh.write(MIGRATION % (override, body))
        has_ddl, has_override, _ = ddl.scan(Path(fh.name))
        return has_ddl, has_override

    def test_g148b_schema_api_changes_are_ddl_too(self):
        # #1694: setNotnull() on a column becomes ALTER TABLE after up() returns; no SQL text in the file.
        for body in ("$schema->getTable('t')->getColumn('c')->setNotnull(false);",
                     "$schema->createTable('t');",
                     "$schema->getTable('t')->addColumn('c', 'integer');"):
            self.assertEqual((True, False), self.schema_api("", body), body)
            self.assertEqual((True, True), self.schema_api(OVERRIDE, body), body)

    def test_g148b_control_reading_the_schema_is_no_ddl(self):
        self.assertEqual((False, True), self.schema_api("", "if ($schema->hasTable('t')) { $schema->getTable('t')->hasColumn('c'); }"))


class EntityMethodExists(unittest.TestCase):
    ENTITY = "<?php\nnamespace App\\Entity;\nclass Asset { public function getName(): string { return ''; } }\n"

    def run_gate(self, body: str) -> int:
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            (root / "src/Entity").mkdir(parents=True)
            (root / "src/Entity/Asset.php").write_text(self.ENTITY)
            (root / "src/Service").mkdir()
            (root / "src/Service/S.php").write_text(
                "<?php\nnamespace App\\Service;\nuse App\\Entity\\Asset;\nclass S {\n"
                f"  public function f(Asset $asset, string $m): void {{ {body} }}\n}}\n")
            methods.ROOT, methods.SRC = root, root / "src"
            methods.ENTITY_DIR, methods.PHPSTAN_BASELINE = root / "src/Entity", root / "none.neon"
            with contextlib.redirect_stdout(io.StringIO()):
                return methods.main_for_tests() if hasattr(methods, "main_for_tests") else self._main()

    def _main(self) -> int:
        argv, sys.argv = sys.argv, ["x", "--quiet"]
        try:
            return methods.main()
        finally:
            sys.argv = argv

    def test_g149_control_method_exists_on_missing_method(self):
        self.assertEqual(1, self.run_gate("method_exists($asset, 'getNoSuchThing');"))

    def test_control_existing_method_called_directly_is_fine(self):
        self.assertEqual(0, self.run_gate("$asset->getName();"))

    def test_g150_is_callable(self):
        self.assertEqual(1, self.run_gate("is_callable([$asset, 'getNoSuchThing']);"))

    def test_g152_dynamic_and_split_names(self):
        self.assertEqual(1, self.run_gate("method_exists($asset, $m);"))
        self.assertEqual(1, self.run_gate("method_exists($asset, \"getNo\" . \"SuchThing\");"))

    def test_g153_reflection_has_method(self):
        self.assertEqual(1, self.run_gate("(new \\ReflectionClass($asset))->hasMethod('getNoSuch');"))

    # G151 (`method_exists($asset->getTenant(), 'x')`): the type of a call result is not in the text,
    # so the gate cannot decide; PHPStan reports the impossible check on a typed expression.


class A11yStatic(unittest.TestCase):
    def problems(self, html: str) -> list[str]:
        with tempfile.TemporaryDirectory() as tmp:
            path = Path(tmp) / "x.html.twig"
            path.write_text(html)
            return a11y.check_file(path)

    def test_g154_control_th_without_scope(self):
        self.assertTrue(self.problems("<table><tr><th>A</th></tr></table>"))
        self.assertFalse(self.problems('<table><tr><th scope="col">A</th></tr></table>'))

    def test_g155_scope_inside_another_attribute_value(self):
        self.assertTrue(self.problems('<th data-x="scope=">A</th>'))
        self.assertTrue(self.problems('<th scope="">A</th>'))

    def test_g156_icon_macro_output_is_not_a_name(self):
        self.assertTrue(self.problems('<button class="btn">{{ icon_macro("trash") }}</button>'))
        self.assertFalse(self.problems('<button class="btn">{{ label }}</button>'))

    def test_g157_stimulus_option_on_the_click_event(self):
        self.assertTrue(self.problems('<div data-action="click:once->foo#bar">x</div>'))

    def test_g158_blank_label_names_nothing(self):
        self.assertTrue(self.problems('<canvas role="img" aria-label=" "></canvas>'))
        self.assertFalse(self.problems('<canvas role="img" aria-label="Trend"></canvas>'))


if __name__ == "__main__":
    unittest.main()
