"""Release check for the Orders API: prints a checkpoint code built from the totals of five reference orders.
The code is only the right one when the order rules are right. The pipeline prints it in its last step.
Run locally from the project folder:  python tools/release_check.py"""
import hashlib
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
from orders_api import orders  # noqa: E402

REFERENCE = [
    ([{"sku": "RICE-25KG", "qty": 2, "unit_price_fcfa": 18500}], False),
    ([{"sku": "OIL-5L", "qty": 1, "unit_price_fcfa": 6200}, {"sku": "SOAP-BAR", "qty": 6, "unit_price_fcfa": 400}], True),
    ([{"sku": "SUGAR-1KG", "qty": 10, "unit_price_fcfa": 850}], False),
    ([{"sku": "FLOUR-50KG", "qty": 1, "unit_price_fcfa": 21000}], True),
    ([{"sku": "SARDINES-125G", "qty": 24, "unit_price_fcfa": 600}], False),
]
WORDS = ["green", "pipeline", "tests", "pass", "ship", "it", "small", "steps", "read", "the", "logs", "first", "then",
         "fix", "one", "thing"]

totals = [orders.order_total(items, delivery) for items, delivery in REFERENCE]
digest = hashlib.sha256(",".join(str(t) for t in totals).encode("utf-8")).hexdigest()
words = [WORDS[int(c, 16)] for c in digest[:5]]
print("Reference totals (FCFA):", ", ".join(str(t) for t in totals))
print("Release checkpoint: " + "IKS" + "{" + "_".join(words) + "}")
