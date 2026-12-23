"""Tests for the configuration. Run from the project folder: python -m unittest -v"""
import os
import tempfile
import unittest

from orders_api import config


class ConfigTests(unittest.TestCase):
    def test_reads_settings_from_the_environment(self):
        cfg = config.load({"DB_HOST": "db", "DB_PASSWORD": "from-env", "APP_ENV": "staging", "APP_PORT": "8000"})
        self.assertEqual(cfg["db_host"], "db")
        self.assertEqual(cfg["db_password"], "from-env")
        self.assertEqual(cfg["app_env"], "staging")

    def test_defaults_when_not_set(self):
        cfg = config.load({"DB_PASSWORD": "x"})
        self.assertEqual(cfg["db_port"], 3306)
        self.assertEqual(cfg["app_port"], 8000)
        self.assertEqual(cfg["app_env"], "development")

    def test_missing_password_is_a_config_error(self):
        with self.assertRaises(config.ConfigError):
            config.load({"DB_HOST": "db"})

    def test_password_can_come_from_a_file(self):
        with tempfile.TemporaryDirectory() as d:
            path = os.path.join(d, "db_password.txt")
            with open(path, "w", encoding="utf-8") as f:
                f.write("from-file\n")
            self.assertEqual(config.load({"DB_PASSWORD_FILE": path})["db_password"], "from-file")

    def test_bad_port_is_a_config_error(self):
        with self.assertRaises(config.ConfigError):
            config.load({"DB_PASSWORD": "x", "APP_PORT": "eighty"})

    def test_safe_view_hides_the_password(self):
        cfg = config.load({"DB_PASSWORD": "do-not-print"})
        self.assertNotIn("do-not-print", str(config.safe_view(cfg)))

    def test_no_secret_or_server_address_written_in_the_code(self):
        here = os.path.dirname(os.path.abspath(config.__file__))
        with open(os.path.join(here, "config.py"), encoding="utf-8") as f:
            source = f.read()
        self.assertNotIn("10.20.10.11", source, "the old server address is still written in config.py")
        self.assertNotIn("Bamenda2026", source, "a password is still written in config.py")


if __name__ == "__main__":
    unittest.main()
