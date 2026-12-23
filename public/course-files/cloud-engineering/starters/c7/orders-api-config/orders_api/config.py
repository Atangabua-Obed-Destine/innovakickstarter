"""Configuration for the Nkwen Orders API (training copy).

PROBLEM: this is how the old server was set up. The settings are written in the code, so:
  - the same image cannot run on a laptop, in staging and in production;
  - the database password is in Git and inside every image built from this folder.

TODO (see the lesson): rewrite load() so that EVERY value comes from an environment variable.
  - DB_PASSWORD is required. If it is missing or empty, raise ConfigError (the server then exits with code 78).
  - Bonus (tested): if DB_PASSWORD_FILE is set, read the password from that file instead.
  - Other settings have defaults: DB_HOST=localhost, DB_PORT=3306, DB_NAME=nkt_orders, DB_USER=orders_app,
    APP_PORT=8000, APP_ENV=development, LOG_LEVEL=INFO. Ports must be numbers from 1 to 65535 (else ConfigError).
  - Keep safe_view() so the password is never printed.
Then run: python -m unittest -v   (all tests must pass)
"""
import os  # noqa: F401  (you will need it)


class ConfigError(Exception):
    """A required setting is missing or wrong. The app stops with exit code 78."""


def load(env=None):
    # Hard-coded settings from the old Bamenda server: replace ALL of them.
    return {
        "db_host": "10.20.10.11",
        "db_port": 3306,
        "db_name": "nkt_orders",
        "db_user": "orders_app",
        "db_password": "Bamenda2026",
        "app_port": 8000,
        "app_env": "production",
        "log_level": "INFO",
    }


def safe_view(cfg):
    """The settings with the password hidden: safe to print in logs."""
    return {k: ("***" if k == "db_password" else v) for k, v in cfg.items()}
