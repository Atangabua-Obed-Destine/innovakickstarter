"""Self-check for YOUR Dockerfile and .dockerignore. These tests fail until you finish the TODOs.
They read the files as text: they do not need Docker. Run: python -m unittest -v
They check good habits, not one exact answer: many correct Dockerfiles pass."""
import json
import os
import re
import unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def instructions():
    """Dockerfile instructions as (KEYWORD, rest), ignoring comments and joining continued lines."""
    with open(os.path.join(HERE, "Dockerfile"), encoding="utf-8") as f:
        text = re.sub(r"\\\n", " ", f.read())
    out = []
    for line in text.splitlines():
        line = line.strip()
        if not line or line.startswith("#"):
            continue
        word, _, rest = line.partition(" ")
        out.append((word.upper(), rest.strip()))
    return out


class DockerfileTests(unittest.TestCase):
    def test_from_a_pinned_python_image(self):
        froms = [rest for word, rest in instructions() if word == "FROM"]
        self.assertTrue(froms, "add a FROM line")
        image = froms[-1].split()[0]
        self.assertIn(":", image, "pin a tag (for example a Python version), never rely on 'latest'")
        self.assertNotIn(":latest", image, "do not use the 'latest' tag: builds must be repeatable")
        self.assertTrue(image.startswith("python:"), "start from an official Python image")

    def test_has_a_workdir(self):
        self.assertIn("WORKDIR", [w for w, _ in instructions()], "set a WORKDIR (for example /app)")

    def test_copies_the_script(self):
        copies = [rest.split() for w, rest in instructions() if w in ("COPY", "ADD")]
        sources = [s for parts in copies for s in parts[:-1] if not s.startswith("--")]
        self.assertTrue("restock_alert.py" in sources or "." in sources,
                        "COPY restock_alert.py (and stock.csv) into the image")

    def test_runs_as_a_normal_user(self):
        users = [rest for w, rest in instructions() if w == "USER"]
        self.assertTrue(users, "add a USER line so the program does not run as root")
        self.assertNotIn(users[-1].split(":")[0], ("root", "0"), "the last USER must not be root")

    def test_start_command_in_exec_form(self):
        starts = [rest for w, rest in instructions() if w in ("ENTRYPOINT", "CMD")]
        self.assertTrue(starts, "add an ENTRYPOINT or CMD that runs restock_alert.py")
        for rest in starts:
            self.assertTrue(rest.startswith("["), "write ENTRYPOINT/CMD in exec form: [\"python\", \"restock_alert.py\"]")
            json.loads(rest)  # must be valid JSON
        self.assertIn("restock_alert.py", " ".join(starts))


class DockerignoreTests(unittest.TestCase):
    def test_keeps_junk_and_secrets_out_of_the_image(self):
        path = os.path.join(HERE, ".dockerignore")
        self.assertTrue(os.path.exists(path), "create a .dockerignore file")
        with open(path, encoding="utf-8") as f:
            entries = {line.strip().rstrip("/") for line in f if line.strip() and not line.startswith("#")}
        for must in (".git", ".env"):
            self.assertIn(must, entries, f"add {must} to .dockerignore")


if __name__ == "__main__":
    unittest.main()
