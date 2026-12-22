"""Tests of factory/bin/serve. Run: python3 -X utf8 -m unittest discover -s factory/tests

The server runs on a free port with a temporary folder; `run_job` is a stub, so no test
runs factory/bin/job or touches GitHub.
"""

import http.client
import importlib.machinery
import importlib.util
import json
import tempfile
import threading
import unittest
import unittest.mock
import xml.etree.ElementTree as xml_tree
from pathlib import Path

PATH = Path(__file__).resolve().parents[1] / "bin" / "serve"
loader = importlib.machinery.SourceFileLoader("serve", str(PATH))
serve = importlib.util.module_from_spec(importlib.util.spec_from_loader("serve", loader))
loader.exec_module(serve)


class ServeTest(unittest.TestCase):
    def setUp(self):
        saved = {name: getattr(serve, name) for name in ("FACTORY", "JOBS", "run_job", "show_toast", "CAN_NOTIFY", "print")
                 if hasattr(serve, name)}
        self.tmp = tempfile.TemporaryDirectory()
        serve.FACTORY = Path(self.tmp.name).resolve()
        serve.JOBS = serve.FACTORY / "jobs"
        (serve.JOBS / "12-title").mkdir(parents=True)
        (serve.JOBS / "12-title" / "job.json").write_text("{}")
        (serve.JOBS / "12-title" / "spec.md").write_text("<script>alert(1)</script>")
        (serve.FACTORY / "dashboard.html").write_text("<script>let a</script>")
        (serve.FACTORY / "checks.env").write_text("SECRET=1")
        self.ran = []
        serve.run_job = lambda *args: (self.ran.append(args), (True, "12-title: merged PR #5"))[1]
        self.shown = []
        serve.show_toast = lambda *args: self.shown.append(args)
        serve.CAN_NOTIFY = True
        serve.print = lambda *args, **kwargs: None
        self.server = serve.Server(("127.0.0.1", 0), serve.Handler)
        self.port = self.server.server_address[1]
        threading.Thread(target=self.server.serve_forever, daemon=True).start()

        def restore():
            self.server.shutdown()
            self.server.server_close()
            self.tmp.cleanup()
            del serve.print
            for name, value in saved.items():
                setattr(serve, name, value)
        self.addCleanup(restore)

    def ask(self, method, path, body=None, **headers):
        headers = {"Host": f"localhost:{self.port}", **{k.replace("_", "-"): v for k, v in headers.items()}}
        con = http.client.HTTPConnection("127.0.0.1", self.port, timeout=10)
        con.request(method, path, body, headers)
        res = con.getresponse()
        self.headers = res.headers
        text = res.read().decode()
        con.close()
        return res.status, text

    def act(self, data, **headers):
        headers = {"Origin": f"http://localhost:{self.port}", "Content_Type": "application/json", **headers}
        status, text = self.ask("POST", "/act", json.dumps(data), **headers)
        return status, json.loads(text)

    def test_serves_the_page_and_the_jobs_only(self):
        self.assertEqual(self.ask("GET", "/dashboard.html")[0], 200)
        self.assertEqual(self.ask("GET", "/")[0], 200)
        self.assertEqual(self.ask("GET", "/jobs/")[0], 200)
        self.assertEqual(self.ask("GET", "/jobs/12-title/job.json"), (200, "{}"))
        for path in ("/checks.env", "/jobs/../checks.env", "/jobs/%2e%2e/checks.env", "/bin/", "/../x"):
            self.assertEqual(self.ask("GET", path)[0], 404, path)

    def test_only_the_script_of_the_page_runs(self):
        self.ask("GET", "/dashboard.html")
        self.assertIn("script-src 'sha256-", self.headers["Content-Security-Policy"])
        self.assertIn("frame-ancestors 'none'", self.headers["Content-Security-Policy"])
        self.ask("GET", "/jobs/12-title/spec.md")
        self.assertTrue(self.headers["Content-Security-Policy"].startswith("sandbox"))

    def test_another_name_for_this_computer_is_refused(self):
        self.assertEqual(self.ask("GET", "/jobs/", Host=f"evil.example:{self.port}")[0], 403)
        self.assertEqual(self.act({"action": "merge", "job": "12-title"}, Host=f"evil.example:{self.port}")[0], 403)
        self.assertEqual(self.ran, [])

    def test_an_action_of_another_site_is_refused(self):
        for origin in ("https://evil.example", "null", "http://localhost:1"):
            self.assertEqual(self.act({"action": "merge", "job": "12-title"}, Origin=origin)[0], 403, origin)
        status, _ = self.ask("POST", "/act", json.dumps({"action": "merge", "job": "12-title"}), Content_Type="application/json")
        self.assertEqual(status, 403)
        self.assertEqual(self.act({"action": "merge", "job": "12-title"}, Content_Type="text/plain")[0], 404)
        self.assertEqual(self.ran, [])

    def test_the_actions_run_their_command(self):
        self.assertEqual(json.loads(self.ask("GET", "/act")[1]), {"actions": ["feedback", "merge", "reject"], "notify": True})
        self.assertEqual(self.act({"action": "merge", "job": "12-title"}), (200, {"ok": True, "message": "12-title: merged PR #5"}))
        self.act({"action": "feedback", "job": "12-title", "text": "Größer"})
        self.act({"action": "reject", "job": "12-title", "text": "no"})
        self.assertEqual(self.ran, [("accept", "12-title", ""), ("feedback", "12-title", "Größer"), ("reject", "12-title", "no")])

    def notify(self, data, **headers):
        headers = {"Origin": f"http://localhost:{self.port}", "Content_Type": "application/json", **headers}
        return self.ask("POST", "/notify", json.dumps(data), **headers)[0]

    def test_a_notification_of_windows(self):
        (serve.JOBS / "12-title" / "job.json").write_text(json.dumps({"title": "[K8.0] Größer <b>"}), encoding="utf-8")
        self.assertEqual(self.notify({"job": "12-title"}), 200)
        self.assertEqual(self.notify({"job": ""}), 200)
        url = f"http://localhost:{self.port}/dashboard.html"
        self.assertEqual(self.shown[0], ("Job 12 needs you", "[K8.0] Größer <b>", url + "#12/decision.md", "12"))
        self.assertEqual(self.shown[1][2:], (url, "on"))

    def test_a_notification_which_is_refused(self):
        self.assertEqual(self.notify({"job": "12-title"}, Origin="https://evil.example"), 403)
        self.assertEqual(self.notify({"job": "13-other"}), 404)
        for data in ({}, [], {"job": "../x"}, {"job": 5}, {"job": ["x"]}):
            self.assertEqual(self.notify(data), 400, data)
        serve.CAN_NOTIFY = False
        self.assertEqual(self.notify({"job": "12-title"}), 501)
        self.assertEqual(self.shown, [])

    def test_windows_shows_nothing(self):
        def fail(*args):
            raise OSError("no powershell")
        serve.show_toast = fail
        self.assertEqual(self.notify({"job": "12-title"}), 500)

    def test_a_title_stays_text_in_the_notification(self):
        xml = serve.toast_xml('a</text><action content="x"/>', "b & \x00c", 'http://localhost:1/"x')
        root = xml_tree.fromstring(xml)
        self.assertEqual([t.text for t in root.iter("text")], ['a</text><action content="x"/>', "b &  c"])
        self.assertEqual(root.get("launch"), 'http://localhost:1/"x')

    def test_the_numbers_are_counted_once_a_minute(self):
        script = serve.FACTORY / "stats"
        script.write_text("import pathlib; p = pathlib.Path(__file__).with_name('n'); p.write_text(p.read_text() + 'x' if p.exists() else 'x'); import json; print(json.dumps(dict(first=1)))")
        self.addCleanup(setattr, serve, "STATS", serve.STATS)
        self.addCleanup(serve._stats.update, at=0.0, text=None)
        serve.STATS = script
        for _ in range(2):
            status, text = self.ask("GET", "/stats")
            self.assertEqual((status, json.loads(text)), (200, {"first": 1}))
        self.assertEqual((serve.FACTORY / "n").read_text(), "x")

    def test_numbers_which_cannot_be_counted(self):
        self.addCleanup(setattr, serve, "STATS", serve.STATS)
        serve.STATS = serve.FACTORY / "missing"
        self.assertEqual(self.ask("GET", "/stats")[0], 500)

    def test_wrong_requests_run_nothing(self):
        for data in ({"action": "create", "job": "12-title"}, {"action": "merge", "job": "../x"}, {"action": "merge", "job": "--help"},
                     {"action": "merge"}, {"action": ["merge"], "job": "12-title"}, [], {"action": "feedback", "job": "12-title", "text": " \n"},
                     {"action": "feedback", "job": "12-title", "text": 5}):
            self.assertEqual(self.act(data)[0], 400, data)
        self.assertEqual(self.act({"action": "merge", "job": "13-other"})[0], 404)
        self.assertEqual(self.act({"action": "reject", "job": "12-title", "text": "x" * 60_000})[0], 413)
        self.assertEqual(self.ran, [])

    def test_a_refusal_of_the_job_script_reaches_the_page(self):
        serve.run_job = lambda *args: (False, "job: the checks did not pass")
        self.assertEqual(self.act({"action": "merge", "job": "12-title"}), (409, {"ok": False, "message": "the checks did not pass"}))

    def test_the_switch_of_the_autostart(self):
        self.assertEqual(json.loads(self.ask("GET", "/autostart")[1])["on"], False)
        headers = {"Origin": f"http://localhost:{self.port}", "Content_Type": "application/json"}
        self.assertEqual(self.ask("POST", "/autostart", '{"on": true}', **{**headers, "Origin": "https://evil.example"})[0], 403)
        self.assertEqual(self.ask("POST", "/autostart", '{"on": "yes"}', **headers)[0], 400)
        self.assertEqual(json.loads(self.ask("GET", "/autostart")[1])["on"], False)
        self.assertEqual(self.ask("POST", "/autostart", '{"on": true}', **headers)[0], 200)
        self.assertEqual(json.loads(self.ask("GET", "/autostart")[1])["on"], True)

    def test_one_action_at_a_time(self):
        with serve._acting:
            self.assertEqual(self.act({"action": "merge", "job": "12-title"})[0], 409)
        self.assertEqual(self.ran, [])
        self.assertEqual(self.act({"action": "merge", "job": "12-title"})[0], 200)


class AutostartTest(unittest.TestCase):
    """No test asks GitHub or starts Claude Code: those functions are stubs."""

    def setUp(self):
        names = ("FACTORY", "JOBS", "issues_with_label", "startable_issues", "start_claude")
        for name in names:
            self.addCleanup(setattr, serve, name, getattr(serve, name))
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        serve.FACTORY = Path(tmp.name).resolve()
        serve.JOBS = serve.FACTORY / "jobs"
        serve.JOBS.mkdir()
        serve.print = lambda *args, **kwargs: None
        self.addCleanup(delattr, serve, "print")
        self.issues, self.blocked, self.started, self.alive = [12], set(), [], False
        serve.issues_with_label = lambda: self.issues
        serve.startable_issues = lambda: set(self.issues) - self.blocked
        test = self

        class Process:
            def poll(self):
                return None if test.alive else 0
        serve.start_claude = lambda number: (self.started.append(number), Process())[1]
        self.auto = serve.Autostart()

    def job(self, issue, stage, **more):
        folder = serve.JOBS / f"{issue}-title"
        folder.mkdir(exist_ok=True)
        (folder / "job.json").write_text(json.dumps({"id": folder.name, "issue": issue, "stage": stage, **more}))

    def test_it_is_off_until_somebody_turns_it_on(self):
        self.auto.look()
        self.assertEqual((self.started, self.auto.state()["on"]), ([], False))
        self.auto.switch(True)
        self.auto.look()
        self.assertEqual(self.started, [12])
        self.auto.switch(False)
        self.issues = [12, 13]
        self.auto.look()
        self.assertEqual(self.started, [12])

    def test_it_stays_on_after_a_restart_of_the_server(self):
        self.auto.switch(True)
        self.assertTrue(serve.Autostart().state()["on"])

    def test_an_issue_is_started_once(self):
        self.auto.switch(True)
        self.auto.look()
        self.auto.look()
        serve.Autostart().look()
        self.assertEqual(self.started, [12])
        self.assertIn("got no job", self.auto.state()["say"])
        self.issues = [12, 14]
        self.auto.look()
        self.assertEqual(self.started, [12, 14])

    def test_nothing_starts_next_to_a_job_at_work(self):
        self.auto.switch(True)
        for stage in ("intake", "spec", "build", "gate", "review", "approve", "merging"):
            self.job(9, stage)
            self.auto.look()
            self.assertEqual(self.started, [], stage)
        self.job(9, "needs-human")
        self.job(8, "spec", blocked_by="#7")
        self.auto.look()
        self.assertEqual(self.started, [12])

    def test_nothing_starts_next_to_its_own_session(self):
        self.auto.switch(True)
        self.auto.look()
        self.alive, self.issues = True, [12, 13]
        self.auto.look()
        self.assertEqual(self.started, [12])

    def test_an_issue_with_a_job_or_a_blocker_is_not_new(self):
        self.auto.switch(True)
        self.job(12, "rejected")
        self.issues, self.blocked = [12, 13], {13}
        self.auto.look()
        self.assertEqual(self.started, [])
        self.blocked = set()
        self.auto.look()
        self.assertEqual(self.started, [13])

    def test_a_failed_look_is_tried_again(self):
        self.auto.switch(True)

        def fail():
            raise OSError("no network")
        works, serve.issues_with_label = serve.issues_with_label, fail
        self.auto.look()
        self.assertIn("failed", self.auto.state()["say"])
        serve.issues_with_label = works
        self.auto.look()
        self.assertEqual(self.started, [12])

    def test_a_start_which_fails_is_tried_again(self):
        self.auto.switch(True)

        def fail(number):
            raise OSError("the command claude is not found")
        works, serve.start_claude = serve.start_claude, fail
        self.auto.look()
        self.assertIn("tries again", self.auto.state()["say"])
        self.assertEqual(self.auto.read(), {"on": True, "tried": []})
        serve.start_claude = works
        self.auto.look()
        self.assertEqual(self.started, [12])

    def test_the_session_waits_for_its_agents_and_its_gate(self):
        left = {"CLAUDECODE": "1", "CLAUDE_CONFIG_DIR": "x", "CLAUDE_CODE_PRINT_BG_WAIT_CEILING_MS": "5"}
        with unittest.mock.patch.dict(serve.os.environ, left):
            env = serve.claude_env()
        self.assertEqual({k: v for k, v in env.items() if k.startswith("CLAUDE")},
                         {"CLAUDE_CONFIG_DIR": "x", "CLAUDE_CODE_PRINT_BG_WAIT_CEILING_MS": "0"})
        self.assertIn("`timeout` of 7200000", serve.UNATTENDED)

    def test_the_session_never_skips_the_permissions(self):
        self.addCleanup(setattr, serve.shutil, "which", serve.shutil.which)
        serve.shutil.which = lambda name: name
        command = serve.claude_command(12)
        self.assertEqual(command[command.index("--permission-mode") + 1], "auto")
        self.assertFalse([part for part in command if "skip-permissions" in part or "bypass" in part])


if __name__ == "__main__":
    unittest.main()
