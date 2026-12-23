"""restore_drill.py: a complete backup and restore drill without Docker. Nothing to finish here: read it, then run it.

    python restore_drill.py make       create drill/orders.db, a small copy of the Bamenda orders (invented data)
    python restore_drill.py backup     copy it to drill/orders-backup.db and write its SHA-256 next to it
    python restore_drill.py damage     play the accident: somebody deletes the paid orders of one shop
    python restore_drill.py restore    restore into a NEW file, drill/orders-restored.db (never over the damaged one)
    python restore_drill.py check      compare the restored data with the numbers written at backup time

It teaches the steps and the proof. Its seconds say nothing about a real database: use the time of a real restore test for the plan.
"""
import hashlib
import json
import os
import random
import sqlite3
import sys
import time

D = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'drill')
DB, BAK, NEW, NOTE = (os.path.join(D, n) for n in ('orders.db', 'orders-backup.db', 'orders-restored.db', 'backup-note.json'))


def numbers(path):
    """The proof: how many orders per status, the total amount, and the newest order."""
    db = sqlite3.connect(path)
    try:
        by_status = dict(db.execute('SELECT status, COUNT(*) FROM orders GROUP BY status ORDER BY status'))
        total, newest = db.execute('SELECT SUM(total_fcfa), MAX(id) FROM orders').fetchone()
    finally:
        db.close()
    return {'orders': sum(by_status.values()), 'by_status': by_status, 'total_fcfa': total, 'newest_id': newest}


def sha(path):
    with open(path, 'rb') as f:
        return hashlib.sha256(f.read()).hexdigest()


def copy(source, target):
    if os.path.exists(target):
        os.remove(target)
    a, b = sqlite3.connect(source), sqlite3.connect(target)
    a.backup(b)
    a.close()
    b.close()


def main(argv):
    step, t0 = (argv[1] if len(argv) > 1 else ''), time.time()
    if step == 'make':
        os.makedirs(D, exist_ok=True)
        if os.path.exists(DB):
            os.remove(DB)
        rng, db = random.Random(2027), sqlite3.connect(DB)
        db.execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, channel TEXT, status TEXT, total_fcfa INTEGER)')
        db.executemany('INSERT INTO orders VALUES (?,?,?,?)', [
            (88000 + i, rng.choice(['NKW', 'ML4', 'CAV', 'BAF', 'app']), rng.choices(['paid', 'pending', 'cancelled'], [90, 7, 3])[0], rng.randrange(1500, 180000, 50)) for i in range(1, 5001)])
        db.commit()
        db.close()
        print(numbers(DB))
    elif step == 'backup':
        note = numbers(DB)
        copy(DB, BAK)
        note['sha256'] = sha(BAK)
        with open(NOTE, 'w', encoding='utf-8') as f:
            json.dump(note, f, indent=1)
        print('BACKUP OK', note)
    elif step == 'damage':
        db = sqlite3.connect(DB)
        gone = db.execute("DELETE FROM orders WHERE channel = 'ML4' AND status = 'paid'").rowcount
        db.commit()
        db.close()
        print(f'{gone} orders deleted. Now:', numbers(DB))
    elif step == 'restore':
        with open(NOTE, encoding='utf-8') as f:
            if json.load(f)['sha256'] != sha(BAK):
                sys.exit('STOP: the backup file is not the file that was written. Do not restore it.')
        copy(BAK, NEW)
        print('Restored into', os.path.basename(NEW))
    elif step == 'check':
        with open(NOTE, encoding='utf-8') as f:
            want = json.load(f)
        want.pop('sha256')
        got = numbers(NEW)
        print('expected', want)
        print('restored', got)
        print('RESULT:', 'the restored data is complete' if got == want else 'DIFFERENT. Do not use this copy.')
        return 0 if got == want else 1
    else:
        print(__doc__)
        return 2
    print(f'{step}: {time.time() - t0:.1f} seconds')
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
