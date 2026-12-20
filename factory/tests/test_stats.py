"""Tests of factory/bin/stats. Run: python3 -X utf8 -m unittest discover -s factory/tests

The jobs are made in a temporary folder; `git` is not run.
"""

import importlib.machinery
import importlib.util
import json
import os
import tempfile
import unittest
from pathlib import Path

PATH = Path(__file__).resolve().parents[1] / "bin" / "stats"
loader = importlib.machinery.SourceFileLoader("stats", str(PATH))
stats = importlib.util.module_from_spec(importlib.util.spec_from_loader("stats", loader))
loader.exec_module(stats)

START = "2026-12-20T10:00:00Z"


class StatsTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.addCleanup(setattr, stats, "JOBS", stats.JOBS)
        stats.JOBS = Path(tmp.name)

    def job(self, number, stage="merged", rounds=(), log=None, **more):
        """A job; every round is {file: first line}."""
        j = {"id": f"{number:03d}-t", "stage": stage, "round": len(rounds), "started": START, "pr": None,
             "intake": {"risk": "low"}, "cost_usd": 2.0, **more}
        folder = stats.JOBS / j["id"]
        folder.mkdir()
        (folder / "job.json").write_text(json.dumps(j))
        for n, files in enumerate(rounds, 1):
            (folder / f"round-{n}").mkdir()
            for name, line in files.items():
                (folder / f"round-{n}" / f"{name}.md").write_text(line + "\n\ntext\n")
            if log:
                (folder / f"round-{n}" / "checks.log").write_text(log)
        return j

    def lessons(self):
        return stats.lessons(stats.read_jobs())

    def test_first_round_and_who_sends_back(self):
        good = {"checks": "GATE: PASS", "review-code": "VERDICT: PASS", "review-ui": "VERDICT: PASS"}
        self.job(1, rounds=[good])
        self.job(2, rounds=[{**good, "review-ui": "VERDICT: CHANGES"}, good])
        self.job(3, rounds=[{"checks": "GATE: FAIL"}, good], log="== phpcs (on the changed files)\n== cypress (all specs)\n  1) fails\n")
        self.job(4, "rejected", intake=None)
        result = self.lessons()
        self.assertEqual(result["first"], {"built": 3, "passed": 1, "recent": 3, "recent_passed": 1})
        back = {b["who"]: (b["rounds"], b["jobs"]) for b in result["back"]}
        self.assertEqual(back, {"checks": (5, ["003-t"]), "ui": (4, ["002-t"]), "code": (4, [])})
        self.assertEqual(result["checks"], [{"step": "cypress", "jobs": ["003-t"]}])
        self.assertEqual(result["risks"], {"low": {"jobs": 3, "first": 1, "cost": 6.0}})

    def test_the_lines_which_a_diff_added(self):
        diff = ("--- a/src/x/A.php\n+++ b/src/x/A.php\n@@ -1,0 +2,2 @@\n+        // only a comment\n+        }\n"
                "@@ -9 +11,7 @@\n-        old();\n+        /**\n+         * Text\n+         */\n+        if ($a) {\n"
                "+            return 1;\n+        }\n+\n+        return 2;\n+        more();\n")
        self.assertEqual(stats.added(diff), {"file": "A.php", "lines": ["if ($a) {", "    return 1;", "}", "return 2;"]})
        self.assertIsNone(stats.added("+++ b/a.php\n@@ -1 +1 @@\n+one();\n"))

    def test_a_job_which_runs_is_not_counted(self):
        self.job(1, "review", rounds=[{"checks": "GATE: PASS"}])
        self.assertEqual(self.lessons()["first"]["built"], 0)

    def test_a_round_without_reviews_did_not_pass(self):
        self.job(1, rounds=[{"checks": "GATE: PASS"}])
        self.assertEqual(self.lessons()["first"], {"built": 1, "passed": 0, "recent": 1, "recent_passed": 0})

    def test_usual_time_from_the_moves(self):
        for n, minutes in enumerate((2, 4, 6, 8, 40), 1):
            self.job(n, moves=[{"stage": "build", "at": START}, {"stage": "gate", "at": f"2026-12-20T10:{minutes:02d}:00Z"}])
        # The last move is where the job is now: it says nothing about how long that takes.
        self.assertEqual(stats.usual(stats.read_jobs()), {"build": {"median": 6.0, "slow": 60, "n": 5}})

    def test_usual_time_from_the_files_of_an_old_job(self):
        j = self.job(1, rounds=[{"checks": "GATE: PASS"}])
        folder = stats.JOBS / j["id"]
        for name, minute in (("intake.md", 1), ("spec.md", 4), ("build.md", 14), ("round-1/checks.md", 16)):
            (folder / name).write_text("x")
            os.utime(folder / name, (stats.seconds(START) + 60 * minute,) * 2)
        self.assertEqual(stats.from_files(j), [("intake", 1), ("spec", 3), ("build", 10), ("gate", 2)])

    def test_a_few_jobs_say_nothing_about_the_usual_time(self):
        self.job(1, moves=[{"stage": "build", "at": START}, {"stage": "gate", "at": "2026-12-20T10:05:00Z"}])
        self.assertEqual(stats.usual(stats.read_jobs()), {})

    def test_no_jobs(self):
        self.assertEqual(self.lessons()["first"]["built"], 0)
        self.assertEqual(stats.cost([])["merged"], {"jobs": 0, "cost": 0, "median": 0})


if __name__ == "__main__":
    unittest.main()
