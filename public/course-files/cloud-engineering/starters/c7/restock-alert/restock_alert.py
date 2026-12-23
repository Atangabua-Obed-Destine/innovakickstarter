"""Nkwen Traders restock alert (training copy).

Reads a stock file (CSV) and lists every product whose quantity on hand is BELOW its reorder level.
Exit codes: 0 = nothing to restock, 2 = at least one product to restock, 1 = the file cannot be read.
Monitoring tools and schedulers read the exit code, so it matters as much as the text.

  python restock_alert.py                      # all branches, file stock.csv
  python restock_alert.py --branch BAF         # one branch
  python restock_alert.py --file /data/stock.csv
"""
import argparse
import csv
import os
import sys


def load(path):
    with open(path, newline="", encoding="utf-8") as f:
        return list(csv.DictReader(f))


def low_stock(rows, branch=None):
    """Rows whose on_hand is below reorder_level, optionally for one branch, in file order."""
    out = []
    for r in rows:
        if branch and r["branch"] != branch:
            continue
        if int(r["on_hand"]) < int(r["reorder_level"]):
            out.append(r)
    return out


def main(argv=None):
    parser = argparse.ArgumentParser(description="List Nkwen products to restock.")
    parser.add_argument("--file", default=os.environ.get("STOCK_FILE", "stock.csv"), help="stock CSV file")
    parser.add_argument("--branch", help="branch code: NKW, ML4, CAV or BAF")
    args = parser.parse_args(argv)
    try:
        rows = load(args.file)
    except OSError as e:
        print(f"ERROR cannot read {args.file}: {e.strerror}", file=sys.stderr)
        return 1
    low = low_stock(rows, args.branch)
    scope = args.branch or "all branches"
    print(f"Nkwen restock alert - {scope} - {len(low)} product(s) below reorder level")
    for r in low:
        print(f"  {r['branch']}  {r['sku']:<18} on hand {int(r['on_hand']):>4}  reorder at {int(r['reorder_level']):>4}")
    return 2 if low else 0


if __name__ == "__main__":
    sys.exit(main())
