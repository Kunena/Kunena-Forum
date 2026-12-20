"""Tests of how factory/bin/gate stops when the PR of its job is merged by hand.

The checks are a small script here, which starts a child: no test runs the real checks, git or gh.
"""

import importlib.machinery
import importlib.util
import tempfile
import threading
import time
import unittest
from pathlib import Path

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


if __name__ == "__main__":
    unittest.main()
