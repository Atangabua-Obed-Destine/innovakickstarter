"""Repository hygiene: secrets stay out of Git and out of the image. Run: python -m unittest -v"""
import os
import unittest

HERE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))


def lines(name):
    path = os.path.join(HERE, name)
    if not os.path.exists(path):
        return set()
    with open(path, encoding="utf-8") as f:
        return {line.strip() for line in f if line.strip() and not line.startswith("#")}


class HygieneTests(unittest.TestCase):
    def test_gitignore_keeps_env_files_out_of_git(self):
        self.assertIn(".env", lines(".gitignore"), "add .env to .gitignore so real settings are never committed")

    def test_dockerignore_keeps_env_files_out_of_the_image(self):
        self.assertIn(".env", lines(".dockerignore"), "add .env to .dockerignore so it is never copied into an image")

    def test_example_file_has_no_real_password(self):
        example = {l.split("=", 1)[0]: l.split("=", 1)[1] for l in lines(".env.example") if "=" in l}
        self.assertIn("DB_PASSWORD", example, ".env.example should list DB_PASSWORD (with a fake value)")
        self.assertIn(example["DB_PASSWORD"], ("", "change-me"), "keep only a fake value in .env.example")


if __name__ == "__main__":
    unittest.main()
