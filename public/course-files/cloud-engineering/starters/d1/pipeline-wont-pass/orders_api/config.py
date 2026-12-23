"""Configuration for the Nkwen Orders API (training copy).

Every setting comes from an environment variable, so the SAME image runs on a laptop,
in staging and in production. Secrets are never written in this file.
"""
import os


class ConfigError(Exception):
    """A required setting is missing or wrong. The app stops with exit code 78."""


DEFAULTS = {
    "DB_HOST": "localhost",
    "DB_PORT": "3306",
    "DB_NAME": "nkt_orders",
    "DB_USER": "orders_app",
    "APP_PORT": "8000",
    "APP_ENV": "development",
    "LOG_LEVEL": "INFO",
}


def _password(env):
    """DB_PASSWORD, or the content of the file named by DB_PASSWORD_FILE (Docker secrets style)."""
    path = env.get("DB_PASSWORD_FILE")
    if path:
        try:
            with open(path, encoding="utf-8") as f:
                value = f.read().strip()
        except OSError as e:
            raise ConfigError(f"DB_PASSWORD_FILE points to {path}, which cannot be read ({e.strerror})")
        if not value:
            raise ConfigError(f"DB_PASSWORD_FILE points to {path}, which is empty")
        return value
    value = env.get("DB_PASSWORD", "")
    if not value:
        raise ConfigError("DB_PASSWORD is not set. Pass it with -e DB_PASSWORD=..., an env file or DB_PASSWORD_FILE")
    return value


def _port(env, name):
    raw = env.get(name, DEFAULTS[name])
    if not raw.isdigit() or not 1 <= int(raw) <= 65535:
        raise ConfigError(f"{name} must be a port number from 1 to 65535, not {raw!r}")
    return int(raw)


def load(env=None):
    """Read the settings from env (default: os.environ) and return them as a dict."""
    env = os.environ if env is None else env
    cfg = {
        "db_host": env.get("DB_HOST", DEFAULTS["DB_HOST"]),
        "db_port": _port(env, "DB_PORT"),
        "db_name": env.get("DB_NAME", DEFAULTS["DB_NAME"]),
        "db_user": env.get("DB_USER", DEFAULTS["DB_USER"]),
        "db_password": _password(env),
        "app_port": _port(env, "APP_PORT"),
        "app_env": env.get("APP_ENV", DEFAULTS["APP_ENV"]),
        "log_level": env.get("LOG_LEVEL", DEFAULTS["LOG_LEVEL"]).upper(),
    }
    return cfg


def safe_view(cfg):
    """The settings with the password hidden: safe to print in logs."""
    return {k: ("***" if k == "db_password" else v) for k, v in cfg.items()}
