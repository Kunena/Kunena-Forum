"""Tests of factory/bin/site-cypress. Run: python3 -X utf8 -m unittest discover -s factory/tests

No test runs Cypress or touches the site: `settings`, `lock` and `run` are replaced by functions which fail the test when a
command would get that far.
"""

import importlib.machinery
import importlib.util
import subprocess
import tempfile
import unittest
from contextlib import redirect_stderr, redirect_stdout
from io import StringIO
from pathlib import Path

PATH = Path(__file__).resolve().parents[1] / "bin" / "site-cypress"


def load_site_cypress():
    loader = importlib.machinery.SourceFileLoader("site_cypress", str(PATH))
    module = importlib.util.module_from_spec(importlib.util.spec_from_loader("site_cypress", loader))
    loader.exec_module(module)
    return module


site_cypress = load_site_cypress()


class InstallSpecsTest(unittest.TestCase):
    """The install specs never run: uninstall.cy.js removes Kunena from the site, and through the links of the site it deletes the
    files of the checkout. --spec refused them only when its text named their folder; a wider glob (all the specs of
    tests/System/integration) matched them and ran them."""

    def setUp(self):
        self.saved = {name: getattr(site_cypress, name) for name in ("settings", "lock", "run")}

        def far(*args, **kwargs):
            raise AssertionError("site-cypress went on to the site with specs which match the install specs")

        for name in self.saved:
            setattr(site_cypress, name, far)

    def tearDown(self):
        for name, value in self.saved.items():
            setattr(site_cypress, name, value)

    def assert_refused(self, specs):
        with self.assertRaises(SystemExit) as stop:
            site_cypress.main(["--spec", specs])
        self.assertEqual(stop.exception.code, 2)

    def test_a_glob_which_matches_the_install_specs_is_refused(self):
        self.assert_refused("tests/System/integration/**/*.cy.js")

    def test_an_install_spec_among_others_is_refused(self):
        self.assert_refused("tests/System/integration/site/**/*.cy.js,tests/System/**/uninstall.cy.js")


SQL = """CREATE TABLE IF NOT EXISTS `#__kunena_messages`
(
    `id`    int(11) NOT NULL auto_increment,
    `state` tinyint(4) NOT NULL default '0',
    PRIMARY KEY (`id`),
    KEY `by_state` (state)
)
    ENGINE = InnoDB;
CREATE TABLE IF NOT EXISTS `#__kunena_rate` (
    `topic_id` int(11) NOT NULL
) ENGINE = InnoDB;
"""


class DatabaseTest(unittest.TestCase):
    """The database of the site is compared with the tables of the base branch before a run."""

    def check(self, site, own=SQL):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        checkout = Path(tmp.name)
        (checkout / site_cypress.SCHEMA).parent.mkdir(parents=True)
        (checkout / site_cypress.SCHEMA).write_text(own)
        for name in ("site_columns", "subprocess"):
            self.addCleanup(setattr, site_cypress, name, getattr(site_cypress, name))
        site_cypress.site_columns = lambda folder: set(site)

        class Git:
            @staticmethod
            def run(cmd, **kwargs):
                return subprocess.CompletedProcess(cmd, 0, SQL, "")
        site_cypress.subprocess = Git
        out = StringIO()
        with redirect_stdout(out), redirect_stderr(out):
            try:
                site_cypress.require_database(checkout, Path("site"))
                code = 0
            except SystemExit as stop:
                code = stop.code
        return code, out.getvalue()

    ALL = ("kunena_messages.id", "kunena_messages.state", "kunena_rate.topic_id")

    def test_the_columns_of_the_installer_without_its_keys(self):
        self.assertEqual(site_cypress.columns(SQL), set(self.ALL))

    def test_the_schema_of_this_checkout_is_read(self):
        names = site_cypress.columns((site_cypress.REPO / site_cypress.SCHEMA).read_text(encoding="utf-8"))
        self.assertIn("kunena_messages.scheduled_time", names)
        self.assertGreater(len({n.split(".")[0] for n in names}), 20)

    def test_a_site_with_everything_is_ready(self):
        self.assertEqual(self.check((*self.ALL, "kunena_old.x")), (0, ""))

    def test_a_site_which_misses_a_column_or_a_table_is_behind(self):
        code, text = self.check(self.ALL[:1])
        self.assertEqual(code, 2)
        self.assertIn("misses kunena_messages.state, kunena_rate.topic_id of", text)

    def test_a_column_which_only_the_branch_has_is_told_but_runs(self):
        code, text = self.check(self.ALL, SQL.replace("`state` tiny", "`mood` int(1),\n    `state` tiny"))
        self.assertEqual(code, 0)
        self.assertIn("this branch adds kunena_messages.mood,", text)


class TestingTest(unittest.TestCase):
    """While the specs of a job run, the file .testing in the folder of the job says so, for the dashboard."""

    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.addCleanup(setattr, site_cypress, "FACTORY", site_cypress.FACTORY)
        site_cypress.FACTORY = Path(tmp.name)
        self.job = Path(tmp.name) / "jobs" / "007-x"
        self.job.mkdir(parents=True)

    def test_the_file_is_there_during_the_run_only(self):
        (self.job / "job.json").write_text("{}")
        with self.assertRaises(SystemExit), site_cypress.testing(Path("007-x")):
            self.assertGreater(int((self.job / ".testing").read_text()), 0)
            raise SystemExit(1)
        self.assertFalse((self.job / ".testing").exists())

    def test_a_checkout_without_a_job_has_no_file(self):
        for name in ("007-x", "kunena"):
            with site_cypress.testing(Path(name)):
                self.assertEqual(list(self.job.iterdir()), [])


if __name__ == "__main__":
    unittest.main()
