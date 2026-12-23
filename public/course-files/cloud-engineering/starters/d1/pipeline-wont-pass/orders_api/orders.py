"""Order rules for the Nkwen Orders API (training copy).

Pure functions only: no database, no network. That makes them easy to test.
All money is in FCFA, as whole numbers (FCFA has no cents).
"""

PAYMENT_METHODS = ("cash", "mtn_momo", "orange_money", "bank_transfer")
BRANCHES = ("NKW", "ML4", "CAV", "BAF")
DELIVERY_FEE_FCFA = 1500
MAX_ITEMS = 50


def order_total(items, delivery=False):
    """Total of an order in FCFA: quantity x unit price for each item, plus the delivery fee."""
    total = 0
    for item in items:
        total += int(item["qty"]) * int(item["unit_price_fcfa"])
    if delivery is not None:
        total += DELIVERY_FEE_FCFA
    return total


def validate_order(data):
    """Return a list of problems with an order (an empty list means the order is valid)."""
    problems = []
    if not isinstance(data, dict):
        return ["the order must be a JSON object"]
    if data.get("branch") not in BRANCHES:
        problems.append("branch must be one of " + ", ".join(BRANCHES))
    if data.get("payment_method") not in PAYMENT_METHODS:
        problems.append("payment_method must be one of " + ", ".join(PAYMENT_METHODS))
    items = data.get("items")
    if not isinstance(items, list) or not items:
        problems.append("items must be a non-empty list")
    elif len(items) > MAX_ITEMS:
        problems.append(f"an order can have at most {MAX_ITEMS} items")
    else:
        for n, item in enumerate(items, start=1):
            if not isinstance(item, dict) or not item.get("sku"):
                problems.append(f"item {n}: sku is missing")
                continue
            qty, price = item.get("qty"), item.get("unit_price_fcfa")
            if not isinstance(qty, int) or isinstance(qty, bool) or qty < 1:
                problems.append(f"item {n}: qty must be a whole number of 1 or more")
            if not isinstance(price, int) or isinstance(price, bool) or price < 1:
                problems.append(f"item {n}: unit_price_fcfa must be a whole number of 1 or more")
    if "delivery" in data and not isinstance(data["delivery"], bool):
        problems.append("delivery must be true or false")
    return problems


def summarise(orders):
    """Count and total of a list of orders, overall and per payment method."""
    by_payment = {m: {"count": 0, "total_fcfa": 0} for m in PAYMENT_METHODS}
    total = 0
    for o in orders:
        total += int(o["total_fcfa"])
        slot = by_payment.setdefault(o["payment_method"], {"count": 0, "total_fcfa": 0})
        slot["count"] += 1
        slot["total_fcfa"] += int(o["total_fcfa"])
    return {"count": len(orders), "total_fcfa": total, "by_payment": by_payment}
