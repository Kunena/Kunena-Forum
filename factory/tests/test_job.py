"""Tests of factory/bin/job. Run: python3 -X utf8 -m unittest discover -s factory/tests

Every command the script would run (gh, git) goes through a stub of `run`, which
raises on a command a test did not expect: no test touches GitHub, git or the
real factory/jobs/.
"""

import contextlib
import importlib.machinery
import importlib.util
import io
import json
import subprocess
import sys
import tempfile
import threading
import unittest
from pathlib import Path

PATH = Path(__file__).resolve().parents[1] / "bin" / "job"


def load_job():
    loader = importlib.machinery.SourceFileLoader("job", str(PATH))
    module = importlib.util.module_from_spec(importlib.util.spec_from_loader("job", loader))
    loader.exec_module(module)
    return module


job = load_job()

BRANCH = "factory/185-factory-pass-comments-of"


def pr(number, state="MERGED", fork=False, branch=BRANCH):
    return {"number": number, "url": f"https://github.com/o/r/pull/{number}", "state": state,
            "headRefName": branch, "isCrossRepository": fork}


def new_job(stage="needs-human", pr_number=None):
    return {
        "id": "185-factory-pass-comments-of", "issue": 10491, "title": "t", "issue_url": "u",
        "pr": pr_number, "pr_url": None, "branch": BRANCH,
        "worktree": "/nonexistent/.worktrees/185-factory-pass-comments-of",
        "stage": stage, "round": 1, "round_limit": 3,
        "intake": None, "agents": None, "gate": None, "reviews": {},
        "cost_usd": 0.0, "started": "2026-11-01T00:00:00Z", "ended": "2026-11-01T01:00:00Z",
    }


class CostTest(unittest.TestCase):
    def cost(self, *entries):
        """The cost of a job with one transcript of these entries."""
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp) / "session" / "subagents"
            folder.mkdir(parents=True)
            (folder / "agent-1.jsonl").write_text(
                "".join(json.dumps(e) + "\n" for e in entries), encoding="utf-8")
            saved = job.transcripts_dir
            job.transcripts_dir = lambda: Path(tmp)
            try:
                return job.cost_usd(new_job())
            finally:
                job.transcripts_dir = saved

    def setUp(self):
        folder = job.job_dir(new_job()["id"]).as_posix()
        self.prompt = {"type": "user", "message": {"content": f"Job folder: {folder}/. Issue: #1."}}
        model, price = next(iter(job.CONFIG["prices_usd_per_mtok"].items()))
        self.answer = {"type": "assistant", "message": {
            "id": "m1", "model": model, "usage": {"output_tokens": 1_000_000}}}
        self.price = price["output"]

    def test_prompt_on_the_first_line(self):
        self.assertEqual(self.price, self.cost(self.prompt, self.answer))

    def test_attachment_before_the_prompt(self):
        self.assertEqual(self.price, self.cost({"type": "attachment", "attachment": {}}, self.prompt, self.answer))

    def test_transcript_of_another_prompt_costs_nothing(self):
        other = {"type": "user", "message": {"content": "Something else"}}
        self.assertEqual(0.0, self.cost({"type": "attachment"}, other, self.prompt, self.answer))

    def test_transcript_without_a_prompt_costs_nothing(self):
        self.assertEqual(0.0, self.cost({"type": "attachment"}))
        self.assertEqual(0.0, self.cost())


class Stub:
    """Stands in for `run`: answers the commands of `answers`, a list of (prefix, stdout or
    exception), in any order, and raises on any other command."""

    def __init__(self, answers):
        self.answers = answers
        self.calls = []

    def __call__(self, cmd, cwd=None, check=True):
        self.calls.append(cmd)
        for prefix, answer in self.answers:
            if cmd[:len(prefix)] == prefix:
                if isinstance(answer, Exception):
                    raise answer
                out = answer if isinstance(answer, str) else json.dumps(answer)
                return subprocess.CompletedProcess(cmd, 0, out, "")
        raise AssertionError(f"unexpected command: {cmd}")


def BLOCKED_BY(*nodes):
    return (["gh", "issue", "view", "10491", "--json", "blockedBy"], {"blockedBy": blocked_by(*nodes)})


def blocked_by(*nodes):
    return {"nodes": [{"number": n, "state": state} for n, state in nodes], "totalCount": len(nodes)}


GIT_FETCH = (["git", "fetch", "origin", job.BASE], "")
GIT_MERGE = (["git", "merge", "--ff-only", f"origin/{job.BASE}"], "")
NO_ARTIFACTS = ((["gh", "issue", "artifact", "list"], []), (["gh", "issue", "artifact", "create"], ""))
PR_LIST = ["gh", "pr", "list", "--head", BRANCH]


class TestCase(unittest.TestCase):
    def setUp(self):
        self.saved = {name: getattr(job, name) for name in ("run", "JOBS", "cost_usd")}
        self.tmp = tempfile.TemporaryDirectory()
        job.JOBS = Path(self.tmp.name)
        job.cost_usd = lambda j: 0.0
        self.addCleanup(self.restore)

    def restore(self):
        for f in job._locks.values():
            f.close()
        job._locks.clear()
        getattr(job, "_busy", set()).clear()
        for name, value in self.saved.items():
            setattr(job, name, value)
        self.tmp.cleanup()

    def stub(self, *answers):
        job.run = Stub(list(answers))
        return job.run


class FindPrTest(TestCase):
    def test_one_merged_pr_is_recorded(self):  # (a)
        stub = self.stub((PR_LIST, [pr(10492)]))
        j = job.find_pr(new_job())
        self.assertEqual((j["pr"], j["pr_url"]), (10492, "https://github.com/o/r/pull/10492"))
        self.assertEqual(stub.calls, [["gh", "pr", "list", "--head", BRANCH, "--state", "all", "--limit", "100",
                                       "--json", "number,url,state,headRefName,isCrossRepository"]])

    def assert_unchanged(self, prs):
        self.stub((PR_LIST, prs))
        before = new_job()
        self.assertEqual(job.find_pr(new_job()), before)

    def test_no_pr(self):  # (b)
        self.assert_unchanged([])

    def test_two_prs(self):  # (c)
        self.assert_unchanged([pr(10492), pr(10493, "OPEN")])

    def test_fork_pr_only(self):  # (d)
        self.assert_unchanged([pr(10492, fork=True)])

    def test_closed_pr_only(self):  # (e)
        self.assert_unchanged([pr(10492, "CLOSED")])

    def test_other_branch_only(self):
        self.assert_unchanged([pr(10492, branch=BRANCH + "-2")])

    def test_pr_already_set(self):  # (f)
        stub = self.stub()
        j = job.find_pr(new_job(pr_number=10400))
        self.assertEqual(j["pr"], 10400)
        self.assertEqual(stub.calls, [])

    def test_no_lookup_before_a_branch_or_after_the_end(self):  # (g)
        stub = self.stub()
        for stage in ("intake", "needs-info", "spec", "merged", "rejected", "done"):
            self.assertEqual(job.find_pr(new_job(stage)), new_job(stage))
        self.assertEqual(stub.calls, [])

    def test_failure_propagates(self):
        self.stub((PR_LIST, job.Refused("gh failed")))
        with self.assertRaises(job.Refused):
            job.find_pr(new_job())


class QueueTest(TestCase):
    def write(self, j):
        job.job_dir(j["id"]).mkdir()
        job.save(j)

    def read(self, j):
        return json.loads((job.job_dir(j["id"]) / "job.json").read_text())

    def test_merged_pr_moves_the_job_to_merged(self):  # (h)
        j = new_job()
        self.write(j)
        stub = self.stub(
            (PR_LIST, [pr(10492)]),
            (["gh", "pr", "view", "10492", "--json", "state"], {"state": "MERGED"}),
            (["gh", "issue", "edit", "10491", "--remove-label"], ""),
            (["git", "push", "origin", "--delete", BRANCH], ""),
            (["gh", "issue", "close", "10491"], ""),
            (["gh", "issue", "list"], []),
        )
        job.cmd_queue()
        saved = self.read(j)
        self.assertEqual((saved["stage"], saved["pr"]), ("merged", 10492))
        self.assertIn(["gh", "issue", "edit", "10491", "--remove-label", job.LABELS["needs_human"]], stub.calls)
        self.assertIn(["gh", "issue", "close", "10491", "--reason", "completed"], stub.calls)

    def test_failed_lookup_leaves_the_job(self):  # (i)
        j = new_job()
        self.write(j)
        self.stub(
            (PR_LIST, job.Refused("gh failed")),
            (["gh", "issue", "list"], []),
        )
        job.cmd_queue()
        self.assertEqual(self.read(j), j)

    ISSUE_VIEW = ["gh", "issue", "view", "10491", "--json", "state,stateReason"]

    def queue_with_issue(self, stage, answer, listed=()):
        """The stage of a job after `job queue`, and the commands, when `gh issue view` gives `answer`."""
        j = new_job(stage)
        self.write(j)
        stub = self.stub((self.ISSUE_VIEW, answer), (PR_LIST, []),
                         (["gh", "issue", "list"], [{"number": n, "title": "t"} for n in listed]))
        job.cmd_queue()
        return self.read(j), stub.calls

    def test_question_of_an_issue_closed_as_completed_is_done(self):
        saved, calls = self.queue_with_issue("needs-info", {"state": "CLOSED", "stateReason": "COMPLETED"})
        self.assertEqual(saved["stage"], "done")
        self.assertNotEqual(saved["ended"], new_job()["ended"])
        # Nothing is written on GitHub.
        self.assertEqual(sorted(c[:3] for c in calls), [["gh", "issue", "list"], ["gh", "issue", "view"]])

    def test_question_stays_when_the_issue_was_not_completed(self):
        for number, answer in enumerate(({"state": "CLOSED", "stateReason": "NOT_PLANNED"},
                                         {"state": "OPEN", "stateReason": ""}, job.Refused("gh failed"))):
            with self.subTest(number):
                j = new_job("needs-info")
                job.job_dir(j["id"]).mkdir(exist_ok=True)
                job.save(j)
                self.stub((self.ISSUE_VIEW, answer), (["gh", "issue", "list"], []))
                job.cmd_queue()
                self.assertEqual(self.read(j), j)

    def test_job_waiting_for_a_human_stays(self):
        saved, calls = self.queue_with_issue("needs-human", {"state": "CLOSED", "stateReason": "COMPLETED"})
        self.assertEqual(saved["stage"], "needs-human")
        self.assertNotIn(self.ISSUE_VIEW, calls)

    def test_done_job_of_a_reopened_issue_does_not_run(self):
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            saved, _ = self.queue_with_issue("done", {}, listed=[10491])
        self.assertEqual(saved["stage"], "done")
        self.assertTrue(out.getvalue().startswith("skip\t10491\t"), out.getvalue())


class StatusTest(TestCase):
    """The status of the issue on GitHub (Todo, In progress, In review...) follows the stage of the job."""
    QUERY = ["gh", "api", "graphql", "-F", "owner={owner}"]
    UPDATE = ["gh", "api", "graphql", "-f", "id=I_1"]

    def statuses(self, state="OPEN", now="Backlog", names=("Backlog", "Todo", "In progress", "In review", "Done")):
        return {"data": {"repository": {
            "owner": {"planningStatuses": {"nodes": [{"id": f"IS_{n}", "name": n} for n in names]}},
            "issue": {"id": "I_1", "state": state, "status": {"name": now}}}}}

    def updates(self, stage, answer):
        stub = self.stub((self.QUERY, answer), (self.UPDATE, {}))
        with contextlib.redirect_stderr(io.StringIO()):
            job.set_status(10491, stage)
        return [c[6] for c in stub.calls if c[:5] == self.UPDATE]

    def test_status_of_each_stage(self):
        for stage, name in {"intake": "Todo", "spec": "In progress", "build": "In progress", "gate": "In progress",
                            "review": "In review", "approve": "In review", "merging": "In review",
                            "needs-human": "In review"}.items():
            with self.subTest(stage):
                self.assertEqual(self.updates(stage, self.statuses()), [f"status=IS_{name}"])
        for stage in ("needs-info", "rejected"):
            with self.subTest(stage):
                self.assertEqual(self.updates(stage, self.statuses(now="Todo")), ["status=IS_Backlog"])

    def test_closed_issue_is_not_reopened(self):
        self.assertEqual(self.updates("build", self.statuses(state="CLOSED", now="Done")), [])

    def test_nothing_to_change(self):
        self.assertEqual(self.updates("build", self.statuses(now="In progress")), [])
        self.assertEqual(self.updates("build", self.statuses(names=())), [])

    def test_failure_does_not_stop_the_job(self):
        self.assertEqual(self.updates("build", job.Refused("gh failed")), [])

    def test_finished_stages_ask_nothing(self):
        # Closing the issue makes it Done on GitHub.
        for stage in ("merged", "done"):
            stub = self.stub()
            job.set_status(10491, stage)
            self.assertEqual(stub.calls, [])

    def test_advance_sets_the_status_only_when_it_changes(self):
        seen = []
        saved, job.set_status = job.set_status, lambda number, stage: seen.append((number, stage))
        self.addCleanup(setattr, job, "set_status", saved)
        self.stub(BLOCKED_BY(), GIT_FETCH, GIT_MERGE, *NO_ARTIFACTS)
        j = new_job("spec")
        (job.job_dir(j["id"])).mkdir()
        (job.job_dir(j["id"]) / "spec.md").write_text("SPEC: t")
        job.advance(j, "build")
        self.assertEqual(seen, [])
        (job.job_dir(j["id"]) / "decision.md").write_text("APPROVE\n")
        job.advance(dict(j, stage="approve"), "merging")
        self.assertEqual(seen, [])
        job.check_reviews_done, done = lambda j: None, job.check_reviews_done
        self.addCleanup(setattr, job, "check_reviews_done", done)
        job.advance(dict(j, stage="review", reviews={"code": "CHANGES"}), "build")
        self.assertEqual(seen, [(10491, "build")])


class BlockedTest(TestCase):
    """An issue which is "blocked by" an open issue on GitHub waits for it."""

    def queue(self, issue_blocked_by, j=None):
        if j:
            job.job_dir(j["id"]).mkdir(exist_ok=True)
            job.save(j)
        self.stub((PR_LIST, []), (["gh", "issue", "list"],
                                  [{"number": 10491, "title": "t", "blockedBy": issue_blocked_by}]))
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            job.cmd_queue()
        return out.getvalue().strip().split("\t")

    def test_new_issue_waits_for_an_open_blocker_only(self):
        self.assertEqual(self.queue(blocked_by((12, "OPEN"), (13, "CLOSED"))), ["hold", "10491", "-", "-", "blocked by #12"])
        self.assertEqual(self.queue(blocked_by((13, "CLOSED")))[0], "new")
        self.assertEqual(self.queue(None)[0], "new")

    def test_create_refuses_a_blocked_issue(self):
        self.stub((["gh", "issue", "view", "10491"], {
            "number": 10491, "title": "t", "state": "OPEN", "labels": [{"name": job.LABELS["queue"]}],
            "blockedBy": blocked_by((12, "OPEN"))}))
        with contextlib.redirect_stderr(io.StringIO()) as err, self.assertRaises(SystemExit):
            job.cmd_create("10491")
        self.assertIn("blocked by #12", err.getvalue())

    def test_job_with_a_spec_waits_without_a_slot_and_goes_on_afterwards(self):
        j = new_job("spec")
        self.assertEqual(self.queue(blocked_by((12, "OPEN")), j)[0], "hold")
        saved = json.loads((job.job_dir(j["id"]) / "job.json").read_text())
        self.assertEqual(saved["blocked_by"], "#12")
        self.assertEqual(job.running([saved]), [])
        self.assertEqual(self.queue(blocked_by((12, "CLOSED")), saved)[0], "resume")

        (job.job_dir(j["id"]) / "spec.md").write_text("SPEC: t")
        self.stub(BLOCKED_BY((12, "OPEN")))
        with self.assertRaisesRegex(job.Refused, "blocked by #12"):
            job.advance(saved, "build")
        stub = self.stub(BLOCKED_BY((12, "CLOSED")), GIT_FETCH, GIT_MERGE, *NO_ARTIFACTS)
        job.advance(saved, "build")
        self.assertEqual((saved["stage"], saved["blocked_by"]), ("build", ""))
        self.assertIn(GIT_MERGE[0], stub.calls)  # the fix it waited for is in its branch

    def test_job_which_is_being_built_goes_on(self):
        self.assertEqual(self.queue(blocked_by((12, "OPEN")), new_job("build"))[0], "resume")


class ArtifactTest(TestCase):
    """The spec and the decision are attached to the issue."""

    def attach(self, stage, there=(), surfaces=()):
        j = dict(new_job(stage), intake={"surfaces": list(surfaces)})
        folder = job.job_dir(j["id"])
        folder.mkdir(exist_ok=True)
        (folder / "spec.md").write_text(f"See {job.REPO.as_posix()}/src/a.php", encoding="utf-8")
        (folder / "decision.md").write_text("APPROVE", encoding="utf-8")
        bodies = []
        stub = self.stub((["gh", "issue", "artifact", "list"], list(there)), (["gh", "issue", "artifact"], ""))

        def read(cmd, *args, **kwargs):
            if "--body-file" in cmd:
                bodies.append(Path(cmd[cmd.index("--body-file") + 1]).read_text(encoding="utf-8"))
            return stub(cmd, *args, **kwargs)
        job.run = read
        job.attach_files(j, stage)
        return [c[3:5] + c[-2:] for c in stub.calls if c[3] != "list"], bodies

    def test_spec_at_the_build_and_decision_at_the_end(self):
        calls, bodies = self.attach("build")
        self.assertEqual(calls, [["create", "10491", "--name", "Factory spec"]])
        self.assertEqual(bodies, ["See ./src/a.php"])
        self.assertEqual(self.attach("merged")[0], [["create", "10491", "--name", "Factory decision"]])
        self.assertEqual(self.attach("needs-human")[0], [["create", "10491", "--name", "Factory decision"]])

    def test_existing_artifact_gets_the_new_content(self):
        calls, _ = self.attach("build", there=[{"number": 2, "name": "Factory spec"}])
        self.assertEqual([c[0] for c in calls], ["edit"])

    def test_security_spec_follows_after_the_merge(self):
        self.assertEqual(self.attach("build", surfaces=["security"])[0], [])
        self.assertEqual(self.attach("needs-human", surfaces=["security"])[0], [])
        self.assertEqual([c[-1] for c in self.attach("merged", surfaces=["security"])[0]], ["Factory spec", "Factory decision"])

    def test_failure_does_not_stop_the_job(self):
        j = new_job("build")
        job.job_dir(j["id"]).mkdir()
        (job.job_dir(j["id"]) / "spec.md").write_text("t")
        self.stub((["gh", "issue", "artifact"], job.Refused("no such command")))
        with contextlib.redirect_stderr(io.StringIO()) as err:
            job.attach_files(j, "build")
        self.assertIn("not attached", err.getvalue())

    def test_no_folder_of_this_computer(self):
        saved = job.REPO
        self.addCleanup(setattr, job, "REPO", saved)
        job.REPO = Path(saved.anchor) / "www" / "forum"
        root = job.REPO.as_posix()
        forms = [root, root.lower()]
        if job.REPO.drive:
            forms += [str(job.REPO), str(job.REPO).replace("\\", "\\\\"), "/" + root[0].lower() + root[2:]]
        for form in forms:
            with self.subTest(form):
                self.assertEqual(job.publishable(f"`{form}/src/a.php`"), "`./src/a.php`")
        self.assertEqual(job.publishable(f"{root}-old/a"), f"{root}-old/a")
        self.assertEqual(job.publishable(f"{Path.home().as_posix()}/x"), "~/x")


class AcceptTest(TestCase):
    """`job accept`: a person merges a job which waits for one."""

    def accept(self, gate="PASS", review="PASS", head="abc", state="OPEN", stage="needs-human", merge_checks=None, draft=False):
        j = new_job(stage, 10495)
        j["agents"] = {"reviewers": {"code": "haiku"}}
        rd = job.JOBS / j["id"] / "round-1"
        rd.mkdir(parents=True)
        (rd / "checks.md").write_text(f"GATE: {gate}\nCOMMIT: abc\n\nlog\n")
        if merge_checks:
            (rd / "merge-checks.md").write_text(merge_checks)
        (rd / "review-code.md").write_text(f"VERDICT: {review}\n")
        (job.JOBS / j["id"] / "job.json").write_text(json.dumps(j))
        stub = self.stub(
            (["gh", "pr", "view", "10495", "--json", "state"], {"state": state}),
            (["gh", "pr", "view", "10495", "--json", "headRefOid,isDraft"], {"headRefOid": head, "isDraft": draft}),
            (["gh", "pr", "ready", "10495"], ""), (["gh", "pr", "merge", "10495"], ""))
        # The move to `merged` has its own tests.
        saved = job.advance
        job.advance = lambda j, to: {**j, "stage": to}
        self.addCleanup(setattr, job, "advance", saved)
        with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
            try:
                job.cmd_accept(job.resolve("10491"))
            except (job.Refused, SystemExit) as e:
                self.why = str(e)
        merges = [c[4:] for c in stub.calls if c[:3] == ["gh", "pr", "merge"]]
        return merges, json.loads((job.JOBS / j["id"] / "job.json").read_text())["stage"]

    def test_merges_the_commit_which_was_checked(self):
        self.assertEqual(self.accept(), ([[f"--{job.CONFIG['merge_method']}", "--match-head-commit", "abc"]], "merged"))

    def test_a_person_merged_it_on_github(self):
        self.assertEqual(self.accept(state="MERGED", gate="FAIL"), ([], "merged"))

    def test_refuses_failed_checks(self):
        self.assertEqual(self.accept(gate="FAIL"), ([], "needs-human"))

    def test_refuses_a_review_which_asks_for_changes(self):
        self.assertEqual(self.accept(review="CHANGES"), ([], "needs-human"))

    def test_refuses_commits_which_nobody_checked(self):
        self.assertEqual(self.accept(head="def"), ([], "needs-human"))
        self.assertIn("didn't see", self.why)

    def test_refuses_failed_checks_before_the_merge(self):
        self.assertEqual(self.accept(merge_checks="GATE: FAIL\nCOMMIT: def\n\n"), ([], "needs-human"))

    def test_merges_the_commit_of_the_checks_before_the_merge(self):
        self.assertEqual(self.accept(head="def", merge_checks="GATE: PASS\nCOMMIT: def\n\n")[0][0][-1], "def")

    def test_refuses_another_stage(self):
        self.assertEqual(self.accept(stage="review"), ([], "review"))


class AdoptTest(TestCase):
    """`job adopt`: a job for a pull request which was made outside the factory."""

    PR = {"number": 10582, "title": "[K8.0] Assets", "body": "Body\nSTATUS", "url": "https://github.com/o/r/pull/10582",
          "state": "OPEN", "isDraft": False, "isCrossRepository": False, "baseRefName": job.BASE,
          "headRefName": "topic", "files": [{"path": "src/site/template/aurelia/a.php"}, {"path": "tests/Unit/a.php"}]}
    MERGED = (["gh", "pr", "view", "10582", "--json", "state"], {"state": "MERGED"})
    OPEN = (["gh", "pr", "view", "10582", "--json", "state"], {"state": "OPEN"})

    def adopt(self, *extra, **changes):
        stub = self.stub(*extra, (["gh", "pr", "view", "10582", "--json", "number,"], ""), (["git"], ""))
        view = {**self.PR, **changes}
        saved = job.gh_json
        job.gh_json = lambda *args: view if "number,title" in args[-1] else saved(*args)
        try:
            with contextlib.redirect_stdout(io.StringIO()), contextlib.redirect_stderr(io.StringIO()):
                job.cmd_adopt("10582")
        finally:
            job.gh_json = saved
        return job.resolve("10582"), stub

    def test_starts_in_build_with_the_files_of_the_agents_before(self):
        j, stub = self.adopt()
        self.assertEqual((j["stage"], j["round"], j["pr"], j["branch"], j["adopted"]), ("build", 1, 10582, "topic", True))
        self.assertEqual(set(j["agents"]["reviewers"]), {"code", "ux", "ui", "security"})
        self.assertEqual((j["intake"]["decision"], j["intake"]["risk"]), ("ACCEPT", "medium"))
        d = job.job_dir(j["id"])
        self.assertEqual(job.first_line(d / "build.md"), "STATUS: READY")
        self.assertIn("> Body\n> STATUS", (d / "spec.md").read_text())
        self.assertIn(["git", "worktree", "add", "-B", "topic", j["worktree"], "origin/topic"], stub.calls)

    def test_refuses_what_is_not_ready_or_not_ours(self):
        for changes in ({"state": "MERGED"}, {"isDraft": True}, {"isCrossRepository": True}, {"baseRefName": "K7.1"}):
            with self.subTest(changes), self.assertRaises(job.Refused):
                self.adopt(**changes)
        self.assertEqual(list(job.JOBS.iterdir()), [])

    def test_refuses_a_second_job(self):
        self.adopt()
        with self.assertRaises(SystemExit):
            self.adopt()

    def test_surfaces(self):
        self.assertEqual(job.adopted_surfaces(["tests/a.php", "docs/a.md", "src/admin/language/en-GB/a.ini"]), [])
        self.assertEqual(job.adopted_surfaces(["src/libraries/kunena/src/A.php"]), ["security"])
        self.assertEqual(job.adopted_surfaces(["src/site/template/agora/assets/scss/a.scss"]), ["ui"])

    def test_queue_lists_it_without_a_label_until_it_is_merged(self):
        self.adopt()
        for answer, row in ((self.OPEN, "resume\t10582"), (self.MERGED, "")):
            stub = self.stub(answer, (["gh", "issue", "list"], []), (["git"], ""))
            out = io.StringIO()
            with contextlib.redirect_stdout(out):
                job.cmd_queue()
            self.assertEqual(out.getvalue()[:len("resume\t10582")], row)
        self.assertEqual(job.resolve("10582")["stage"], "merged")
        # No issue is closed, no status set: there is none.
        self.assertEqual([c for c in stub.calls if c[:2] == ["gh", "issue"]],
                         [["gh", "issue", "list", "--label", job.LABELS["queue"], "--state", "open", "--limit", "200",
                           "--json", "number,title,blockedBy"]])

    def test_reject_keeps_the_pull_request_open(self):
        j, _ = self.adopt()
        j["stage"] = "needs-human"
        (job.job_dir(j["id"]) / "rejection.md").write_text("REJECTED\n\nno\n")
        stub = self.stub((["gh", "pr", "comment", "10582"], ""), (["gh", "pr", "edit", "10582"], ""), (["git"], ""))
        self.assertEqual(job.advance(j, "rejected")["stage"], "rejected")
        self.assertFalse([c for c in stub.calls if "close" in c or "--delete" in c])


class MovesTest(TestCase):
    def test_a_move_is_written_down_with_its_time(self):
        j = new_job("review")
        j["round_limit"], j["agents"], j["reviews"] = 3, {"reviewers": {"code": "haiku"}}, {"code": "PASS"}
        rd = job.JOBS / j["id"] / "round-1"
        rd.mkdir(parents=True)
        (rd / "review-code.md").write_text("VERDICT: PASS\n")
        saved = job.set_status
        job.set_status = lambda *args: None
        self.addCleanup(setattr, job, "set_status", saved)
        before = job.now()
        moves = job.advance(j, "approve")["moves"]
        self.assertEqual([m["stage"] for m in moves], ["approve"])
        self.assertGreaterEqual(moves[0]["at"], before)


class GateRunsTest(TestCase):
    """A job whose gate runs keeps its worktree, also when its PR was merged by hand."""

    def test_merged_job_is_cleaned_up_after_its_gate(self):
        j = new_job("gate", 10492)
        job.job_dir(j["id"]).mkdir()
        job.save(j)
        merged = (["gh", "pr", "view", "10492", "--json", "state"], {"state": "MERGED"})
        issues = (["gh", "issue", "list"], [{"number": 10491, "title": "t"}])
        held = job.gate_lock(j["id"])
        self.addCleanup(held.close)
        self.stub(merged, issues)
        out = io.StringIO()
        with contextlib.redirect_stdout(out):
            job.cmd_queue()
        self.assertTrue(out.getvalue().startswith("wait\t10491\t"), out.getvalue())
        with self.assertRaisesRegex(job.Refused, "still runs"):
            job.advance(j, "merged")

        held.close()
        self.stub(merged, issues, (["git", "push"], ""), (["gh", "issue", "close"], ""))
        with contextlib.redirect_stdout(io.StringIO()):
            job.cmd_queue()
        self.assertEqual(json.loads((job.job_dir(j["id"]) / "job.json").read_text())["stage"], "merged")


class BusyJobTest(TestCase):
    """`job merge` runs the gate (Cypress, up to an hour) in the background and holds the lock of its job all that time. `job
    queue`, `job summary` and `job create` read every job: they waited for that lock, so the factory started nothing new until
    the merge ended."""

    HOLDER = (
        "import os, sys, time\n"
        "f = open(sys.argv[1], 'w')\n"
        "if os.name == 'nt':\n"
        "    import msvcrt; msvcrt.locking(f.fileno(), msvcrt.LK_LOCK, 1)\n"
        "else:\n"
        "    import fcntl; fcntl.flock(f, fcntl.LOCK_EX)\n"
        "print('locked', flush=True)\n"
        "time.sleep(60)\n"
    )

    def test_queue_does_not_wait_for_a_job_which_another_process_holds(self):
        j = new_job()
        job.job_dir(j["id"]).mkdir()
        job.save(j)
        holder = subprocess.Popen([sys.executable, "-c", self.HOLDER, str(job.job_dir(j["id"]) / ".lock")],
                                  stdout=subprocess.PIPE, text=True)
        # Windows deletes the folder only after the process which holds the lock is gone (cleanups run last first).
        self.addCleanup(holder.communicate)
        self.addCleanup(holder.kill)
        self.assertEqual(holder.stdout.readline().strip(), "locked")
        stub = self.stub((["gh", "issue", "list"], []))

        done = threading.Event()
        threading.Thread(target=lambda: (job.cmd_queue(), done.set()), daemon=True).start()

        self.assertTrue(done.wait(5), "job queue waits for the lock of a job which another process holds")
        # The busy job is only read: no lookup of its PR, and its file stays as the other process leaves it.
        self.assertEqual(stub.calls, [["gh", "issue", "list", "--label", job.LABELS["queue"], "--state", "open",
                                       "--limit", "200", "--json", "number,title,blockedBy"]])
        self.assertEqual(json.loads((job.job_dir(j["id"]) / "job.json").read_text()), j)


if __name__ == "__main__":
    unittest.main()
