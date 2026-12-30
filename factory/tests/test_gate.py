"""Tests of how factory/bin/gate stops when the PR of its job is merged by hand, and of factory/checks.sh itself.

The checks are a small script here, which starts a child, or the real script with tools which do nothing: no test runs the
real checks, git or gh.
"""

import importlib.machinery
import importlib.util
import os
import shutil
import tempfile
import threading
import time
import unittest
from pathlib import Path
from unittest import mock

PATH = Path(__file__).resolve().parents[1] / "bin" / "gate"


def load_gate():
    loader = importlib.machinery.SourceFileLoader("gate", str(PATH))
    module = importlib.util.module_from_spec(importlib.util.spec_from_loader("gate", loader))
    loader.exec_module(module)
    return module


gate = load_gate()


class StopTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory(ignore_cleanup_errors=True)
        self.addCleanup(tmp.cleanup)
        self.tmp = Path(tmp.name)
        for name in ("CHECKS", "SHARED"):
            self.addCleanup(setattr, gate, name, getattr(gate, name))
        gate.CHECKS = self.tmp / "checks.sh"
        gate.SHARED = [self.tmp / "shared"]
        self.merged = threading.Event()

    def checks(self, script):
        gate.CHECKS.write_bytes(script.encode())
        return gate.run_checks(self.tmp, merged=self.merged)

    def test_checks_run_to_their_end(self):
        code, log, _ = self.checks("echo out; echo err >&2; sleep 3; echo last; exit 4\n")
        self.assertEqual((code, sorted(log.split())), (4, ["err", "last", "out"]))

    # A child in the background and one in a pipe, as the checks have them, which write as long as they live.
    LOOP = "(while true; do echo x >> beat; sleep 0.2; done) &\n(while true; do echo x >> beat2; sleep 0.2; done) | cat\n"

    def test_merge_stops_the_checks_and_their_children(self):
        self.merged.set()
        with self.assertRaises(gate.Stopped):
            self.checks(self.LOOP)
        time.sleep(1)
        sizes = [(self.tmp / f).stat().st_size for f in ("beat", "beat2")]
        time.sleep(1.5)
        self.assertEqual(sizes, [(self.tmp / f).stat().st_size for f in ("beat", "beat2")], "a child still runs")

    def test_no_stop_while_the_database_or_the_site_is_in_use(self):
        self.merged.set()
        gate.SHARED[0].write_text("")
        self.assertEqual(self.checks("sleep 5; echo done\n")[:2], (0, "done\n"))


class TestingTest(unittest.TestCase):
    """While checks.sh runs for a job, the file .testing in the folder of the job says so, for the dashboard."""

    TOOLS = ("composer", "npm", "node", "vendor/bin/ecs", "vendor/bin/phpunit", "vendor/bin/psalm", "vendor/bin/rector")

    def setUp(self):
        tmp = tempfile.TemporaryDirectory(ignore_cleanup_errors=True)
        self.addCleanup(tmp.cleanup)
        tmp = Path(tmp.name)
        self.factory, self.job, self.worktree = tmp / "factory", tmp / "factory/jobs/007-x", tmp / ".worktrees/007-x"
        for name in ("factory/config.json", "joomla/libraries/loader.php", ".worktrees/007-x/vendor/autoload.php",
                     "node_modules/eslint/bin/eslint.js", "node_modules/stylelint/bin/stylelint.mjs"):
            (tmp / name).parent.mkdir(parents=True, exist_ok=True)
            (tmp / name).write_text("")
        self.job.mkdir(parents=True)
        (self.job / "job.json").write_text("{}")
        shutil.copy(PATH.parents[1] / "checks.sh", self.factory)
        for name in self.TOOLS:
            self.tool(name)
        self.addCleanup(setattr, gate, "CHECKS", gate.CHECKS)
        gate.CHECKS = self.factory / "checks.sh"
        env = {"PATH": f"{tmp / 'bin'}{os.pathsep}{os.environ['PATH']}", "KUNENA_TEST_JOOMLA": (tmp / "joomla").as_posix()}
        patch = mock.patch.dict(os.environ, env)
        patch.start()
        self.addCleanup(patch.stop)

    def tool(self, name, code=0):
        """A tool which only tells whether the file is there."""
        path = self.worktree / name if "/" in name else self.factory.parent / "bin" / name
        path.parent.mkdir(parents=True, exist_ok=True)
        mark = (self.job / ".testing").as_posix()
        path.write_bytes(f'#!/usr/bin/env bash\necho "{path.name}: $(cat "{mark}" 2>/dev/null)"\nexit {code}\n'.encode())
        path.chmod(0o755)

    def left(self):
        return [p.name for p in (self.job / ".testing", self.factory / "jobs/.integration.lock") if p.exists()]

    def test_the_file_is_there_from_the_first_check_to_the_last(self):
        code, log, _ = gate.run_checks(self.worktree)
        self.assertEqual(code, 0, log)
        said = [line.split(": ") for line in log.splitlines() if line.startswith(("composer: ", "phpunit: "))]
        self.assertEqual([name for name, _ in said], ["composer", "phpunit", "phpunit"], log)
        for _, since in said:
            self.assertLess(abs(time.time() - int(since)), 60)
        self.assertEqual(self.left(), [])

    def test_a_check_which_fails_leaves_nothing_behind(self):
        for name in self.TOOLS:
            with self.subTest(name):
                self.tool(name, 3)
                self.assertNotEqual(gate.run_checks(self.worktree)[0], 0)
                self.assertEqual(self.left(), [])
                self.tool(name)

    def test_a_checkout_without_a_job_has_no_file(self):
        (self.job / "job.json").unlink()
        self.assertEqual(gate.run_checks(self.worktree)[0], 0)
        self.assertEqual(self.left(), [])


if __name__ == "__main__":
    unittest.main()
