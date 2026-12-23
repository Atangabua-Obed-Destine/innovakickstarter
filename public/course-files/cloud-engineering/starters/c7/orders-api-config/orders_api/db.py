"""MySQL access for the Nkwen Orders API (training copy).

PyMySQL is imported only when a connection is made, so the unit tests run without it.
"""
import json


def connect(cfg):
    import pymysql  # installed from requirements.txt inside the image

    return pymysql.connect(
        host=cfg["db_host"], port=cfg["db_port"], user=cfg["db_user"], password=cfg["db_password"],
        database=cfg["db_name"], connect_timeout=3, autocommit=True, cursorclass=pymysql.cursors.DictCursor,
    )


def ping(cfg):
    """True when the database answers a simple query."""
    try:
        conn = connect(cfg)
        try:
            with conn.cursor() as cur:
                cur.execute("SELECT 1 AS ok")
                return cur.fetchone()["ok"] == 1
        finally:
            conn.close()
    except Exception:  # any connection problem means "down" for the health check
        return False


def list_orders(cfg, limit=50):
    conn = connect(cfg)
    try:
        with conn.cursor() as cur:
            cur.execute(
                "SELECT id, branch, payment_method, total_fcfa, DATE_FORMAT(created_at, '%%Y-%%m-%%dT%%H:%%i:%%sZ') AS created_at "
                "FROM orders ORDER BY id DESC LIMIT %s", (int(limit),))
            return list(cur.fetchall())
    finally:
        conn.close()


def all_orders(cfg):
    conn = connect(cfg)
    try:
        with conn.cursor() as cur:
            cur.execute("SELECT payment_method, total_fcfa FROM orders")
            return list(cur.fetchall())
    finally:
        conn.close()


def insert_order(cfg, data, total):
    conn = connect(cfg)
    try:
        with conn.cursor() as cur:
            cur.execute(
                "INSERT INTO orders (branch, payment_method, items_json, delivery, total_fcfa, created_at) "
                "VALUES (%s, %s, %s, %s, %s, UTC_TIMESTAMP())",
                (data["branch"], data["payment_method"], json.dumps(data["items"]), bool(data.get("delivery", False)), total))
            return cur.lastrowid
    finally:
        conn.close()
