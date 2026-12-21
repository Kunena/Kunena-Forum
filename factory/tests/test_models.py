"""The models of the agents: their versions agree with the price list and the routing."""

import json
import re
import unittest
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
CONFIG = json.loads((REPO / "factory/config.json").read_text(encoding="utf-8"))
PRICES = CONFIG["prices_usd_per_mtok"]


def family(model):
    return model.split("-")[1] if model.startswith("claude-") else model


def newest(name):
    ids = [i for i in PRICES if family(i) == name]
    return max(ids, key=lambda i: tuple(map(int, re.findall(r"\d+", i))))


def agent_models():
    models = {}
    for path in (REPO / ".claude/agents").glob("*.md"):
        models[path.stem] = re.search(r"^model: (\S+)$", path.read_text(encoding="utf-8"), re.M).group(1)
    return models


class ModelsTest(unittest.TestCase):
    def test_a_full_name_is_the_newest_version_with_a_price(self):
        # The dashboard shows the newest version of the price list: an agent on an older one would be shown wrong.
        for agent, model in agent_models().items():
            with self.subTest(agent=agent):
                if model.startswith("claude-"):
                    self.assertEqual(newest(family(model)), model)
                else:
                    self.assertTrue(newest(model))

    def test_reviewers_run_on_the_family_of_the_routing(self):
        # Only haiku may differ from the frontmatter: the orchestrator passes it by its short name.
        models = agent_models()
        for table in (*CONFIG["routing"].values(), *CONFIG["surface_reviewers"].values()):
            for reviewer, name in table.items():
                with self.subTest(reviewer=reviewer, model=name):
                    self.assertIn(name, {family(models[f"reviewer-{reviewer}"]), "haiku"})


if __name__ == "__main__":
    unittest.main()
