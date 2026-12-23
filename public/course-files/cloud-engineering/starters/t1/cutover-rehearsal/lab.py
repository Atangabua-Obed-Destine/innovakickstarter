"""lab.py: a small cutover simulator for the Nkwen Migration Weekend rehearsal (IKS Cloud Engineering, T1).

Nothing here touches a real server, a cloud account or the internet. Two SQLite files play the two databases:
    state/bamenda.db   the old side (server nkt-shop01 in Bamenda)
    state/aws.db       the new side (database nkt-prod-mysql in AWS)
and state/dns.json plays the DNS record of api.nkwen.example. Python 3.9 or newer, standard library only.

    python lab.py reset            start again: Saturday evening, 15 minutes before the freeze
    python lab.py status           what customers see, and what each database holds
    python lab.py freeze           close ordering (both sides refuse new orders)
    python lab.py sync             the normal sync job: copies NEW orders from Bamenda to AWS
    python lab.py compare          runs YOUR functions in compare.py on the two databases
    python lab.py sync-full        copies every order again, including the ones that changed
    python lab.py switch aws       point api.nkwen.example at AWS   (or: switch bamenda)
    python lab.py smoke            five smoke tests on the side the name points to
    python lab.py unfreeze         open ordering again
    python lab.py customers 25     25 customers try to order
    python lab.py sync-back        copies orders that exist only in AWS back to Bamenda (for a rollback)
    python lab.py timeline         shows the time of every command (UTC and WAT)

FICTIONAL data. Every command is written to state/timeline.csv with its time.
"""
import configparser
import csv
import json
import os
import random
import sqlite3
import sys
from datetime import datetime, timedelta, timezone

HERE = os.path.dirname(os.path.abspath(__file__))
STATE = os.path.join(HERE, 'state')
SETTINGS = os.path.join(HERE, 'aws-settings.ini')
SIDES = {'bamenda': 'nkt-shop01 (192.0.2.71)', 'aws': 'nkt-prod-alb (AWS load balancer)'}
BRANCHES = ['NKW', 'ML4', 'CAV', 'BAF', 'app']
METHODS = ['cash', 'mtn_momo', 'orange_money', 'bank_transfer']
COLUMNS = 'id, channel, created_at, payment_method, status, total_fcfa'


# ---------------------------------------------------------------- storage
def path(name):
    return os.path.join(STATE, name)


def connect(side):
    if not os.path.exists(path(side + '.db')):
        sys.exit('No rehearsal data yet. Run first:  python lab.py reset')
    db = sqlite3.connect(path(side + '.db'))
    db.row_factory = sqlite3.Row
    return db


def read_orders(side):
    """All orders of one side: {id: {'status': ..., 'total_fcfa': ..., ...}}"""
    db = connect(side)
    try:
        return {r['id']: dict(r) for r in db.execute(f'SELECT {COLUMNS} FROM orders')}
    finally:
        db.close()


def write_orders(side, rows, replace=False):
    db = connect(side)
    verb = 'INSERT OR REPLACE' if replace else 'INSERT'
    db.executemany(f'{verb} INTO orders ({COLUMNS}) VALUES (:id, :channel, :created_at, :payment_method, :status, :total_fcfa)', rows)
    db.commit()
    db.close()


def load_flags():
    if not os.path.exists(path('dns.json')):
        sys.exit('No rehearsal data yet. Run first:  python lab.py reset')
    with open(path('dns.json'), encoding='utf-8') as f:
        return json.load(f)


def save_flags(flags):
    with open(path('dns.json'), 'w', encoding='utf-8') as f:
        json.dump(flags, f, indent=1)


def log(command, result):
    new = not os.path.exists(path('timeline.csv'))
    now = datetime.now(timezone.utc)
    with open(path('timeline.csv'), 'a', newline='', encoding='utf-8') as f:
        w = csv.writer(f)
        if new:
            w.writerow(['utc', 'wat', 'command', 'result'])
        w.writerow([now.strftime('%Y-%m-%dT%H:%M:%SZ'), (now + timedelta(hours=1)).strftime('%H:%M:%S'), command, result])


def fcfa(n):
    return f'{n:,} FCFA'


def make_order(rng, oid, when):
    return {'id': oid, 'channel': rng.choice(BRANCHES), 'created_at': when.strftime('%Y-%m-%d %H:%M:%S'),
            'payment_method': rng.choice(METHODS), 'status': rng.choice(['paid', 'paid', 'paid', 'pending']),
            'total_fcfa': rng.randrange(20, 1800) * 100}


# ---------------------------------------------------------------- commands
def cmd_reset():
    os.makedirs(STATE, exist_ok=True)
    for name in ('bamenda.db', 'aws.db', 'dns.json', 'timeline.csv'):
        if os.path.exists(path(name)):
            os.remove(path(name))
    rng = random.Random(20270116)
    start = datetime(2027, 1, 16, 7, 0, 0)
    orders = [make_order(rng, i, start + timedelta(seconds=int(i * 145 + rng.randrange(0, 90)))) for i in range(1, 413)]
    for side in SIDES:
        db = sqlite3.connect(path(side + '.db'))
        db.execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, channel TEXT, created_at TEXT, payment_method TEXT, status TEXT, total_fcfa INTEGER)')
        db.commit()
        db.close()
    write_orders('aws', orders[:-14])          # the last normal sync ran a few minutes ago
    changed = rng.sample(range(40, 390), 6)    # tills corrected these orders after they had been copied
    for n, i in enumerate(sorted(changed)):
        o = orders[i]
        if n % 3 == 2:
            o['status'] = 'cancelled' if o['status'] != 'cancelled' else 'paid'
        else:
            o['total_fcfa'] += rng.choice([-1, 1]) * rng.randrange(5, 60) * 100 if o['total_fcfa'] > 7000 else 4500
    write_orders('bamenda', orders)
    save_flags({'api.nkwen.example': 'bamenda', 'frozen': False})
    log('reset', 'rehearsal data ready')
    print('Rehearsal ready. It is Saturday evening: the tills and the app still write to Bamenda.')
    print('Next: python lab.py status')


def counts(side):
    o = read_orders(side)
    return len(o), sum(x['total_fcfa'] for x in o.values())


def cmd_status():
    f = load_flags()
    print(f"api.nkwen.example points to : {f['api.nkwen.example']}  = {SIDES[f['api.nkwen.example']]}")
    print(f"ordering                    : {'CLOSED (customers see the maintenance page)' if f['frozen'] else 'OPEN'}")
    for side in SIDES:
        n, total = counts(side)
        print(f'{side:<8} orders {n:>5}   total {fcfa(total)}')
    old, new = read_orders('bamenda'), read_orders('aws')
    only_new = [new[i] for i in new if i not in old]
    print(f"orders that exist only in AWS : {len(only_new)}  ({fcfa(sum(o['total_fcfa'] for o in only_new))})")
    log('status', f"dns={f['api.nkwen.example']} frozen={f['frozen']}")


def cmd_freeze(value):
    f = load_flags()
    f['frozen'] = value
    save_flags(f)
    log('freeze' if value else 'unfreeze', 'ordering closed' if value else 'ordering open')
    print('Ordering is now CLOSED on both sides.' if value else 'Ordering is now OPEN.')


def cmd_sync():
    old, new = read_orders('bamenda'), read_orders('aws')
    rows = [old[i] for i in sorted(old) if i not in new]
    write_orders('aws', rows)
    log('sync', f'{len(rows)} new orders copied to aws')
    print(f'Normal sync: {len(rows)} NEW orders copied from Bamenda to AWS.')
    if not load_flags()['frozen']:
        print('Warning: ordering is still open, so new orders may arrive in Bamenda after this copy.')


def cmd_sync_full():
    old = read_orders('bamenda')
    write_orders('aws', [old[i] for i in sorted(old)], replace=True)
    log('sync-full', f'{len(old)} orders copied to aws')
    print(f'Full sync: {len(old)} orders copied from Bamenda to AWS, including changed ones.')


def cmd_sync_back():
    old, new = read_orders('bamenda'), read_orders('aws')
    rows = [new[i] for i in sorted(new) if i not in old]
    write_orders('bamenda', rows)
    log('sync-back', f'{len(rows)} orders copied to bamenda')
    print(f'Sync back: {len(rows)} orders that existed only in AWS were copied to Bamenda.')


def cmd_compare():
    import compare
    old, new = read_orders('bamenda'), read_orders('aws')
    missing, changed = compare.missing_orders(old, new), compare.changed_orders(old, new)
    diff = compare.total_difference(old, new)
    if missing is None or changed is None or diff is None:
        sys.exit('compare.py is not finished yet: one of your functions returned None. Run: python -m unittest -v')
    print(f'orders in Bamenda / AWS       : {len(old)} / {len(new)}')
    print(f'missing in AWS                : {len(missing)}  {missing[:10]}')
    print(f'in both, but different        : {len(changed)}  {changed[:10]}')
    print(f'total Bamenda minus total AWS : {fcfa(diff)}')
    ok = not missing and not changed and diff == 0
    print('RESULT: the two databases agree.' if ok else 'RESULT: NOT the same. Do not switch the name yet.')
    log('compare', 'agree' if ok else f'missing={len(missing)} changed={len(changed)} diff={diff}')


def cmd_switch(side):
    if side not in SIDES:
        sys.exit('Use:  python lab.py switch aws   or   python lab.py switch bamenda')
    f = load_flags()
    f['api.nkwen.example'] = side
    save_flags(f)
    log('switch ' + side, 'api.nkwen.example -> ' + SIDES[side])
    print(f'api.nkwen.example now points to {SIDES[side]}.')
    print('On the real night, resolvers may keep the old answer until the TTL ends.')


def cmd_smoke():
    side = load_flags()['api.nkwen.example']
    ini = configparser.ConfigParser()
    ini.read(SETTINGS, encoding='utf-8')
    callback = ini.get('payments', 'momo_callback_url', fallback='') if side == 'aws' else 'https://api.nkwen.example/api/payments/momo/callback'
    orders = read_orders(side)
    test = {'id': -1, 'channel': 'app', 'created_at': '2027-01-17 00:00:00', 'payment_method': 'cash', 'status': 'test', 'total_fcfa': 100}
    write_orders(side, [test], replace=True)
    written = -1 in read_orders(side)
    db = connect(side)
    db.execute('DELETE FROM orders WHERE id = -1')
    db.commit()
    db.close()
    checks = [
        ('1 the API answers and can read orders', len(orders) > 0),
        ('2 the newest order from Saturday is there', max(orders or [0]) >= 412),
        ('3 a test order can be written and read back', written),
        ('4 the test order was removed again', -1 not in read_orders(side)),
        ('5 payment confirmations come back to the name api.nkwen.example', callback.startswith('https://api.nkwen.example/')),
    ]
    print(f'Smoke tests on {side}:')
    for name, ok in checks:
        print(f"  {'PASS' if ok else 'FAIL'}  {name}")
    bad = [n for n, ok in checks if not ok]
    if bad and '5' in bad[-1][:1]:
        print(f'  test 5 found: {callback or "(nothing)"}   (setting momo_callback_url in aws-settings.ini)')
    log('smoke ' + side, 'all pass' if not bad else 'FAILED: ' + '; '.join(bad))
    print('RESULT: all smoke tests pass.' if not bad else 'RESULT: do not open ordering yet.')


def cmd_customers(n):
    f = load_flags()
    side = f['api.nkwen.example']
    if f['frozen']:
        log(f'customers {n}', 'refused: ordering closed')
        print(f'{n} customers tried to order. All {n} saw the maintenance page (HTTP 503).')
        return
    orders = read_orders(side)
    first = max(orders) + 1
    rows = [make_order(random.Random(9000 + i), i, datetime(2027, 1, 17, 1, 0, 0) + timedelta(minutes=2 * (i - first))) for i in range(first, first + n)]
    write_orders(side, rows)
    log(f'customers {n}', f'{n} orders written to {side}')
    print(f"{n} customers ordered. {n} orders, {fcfa(sum(r['total_fcfa'] for r in rows))}, written to: {side}")


def cmd_timeline():
    if not os.path.exists(path('timeline.csv')):
        sys.exit('Nothing yet. Run first:  python lab.py reset')
    with open(path('timeline.csv'), encoding='utf-8') as f:
        for row in csv.reader(f):
            print(f'{row[0]:<22}{row[1]:<10}{row[2]:<18}{row[3]}')


def main(argv):
    cmd = argv[1] if len(argv) > 1 else 'help'
    simple = {'reset': cmd_reset, 'status': cmd_status, 'sync': cmd_sync, 'sync-full': cmd_sync_full, 'sync-back': cmd_sync_back,
              'compare': cmd_compare, 'smoke': cmd_smoke, 'timeline': cmd_timeline,
              'freeze': lambda: cmd_freeze(True), 'unfreeze': lambda: cmd_freeze(False)}
    if cmd in simple:
        simple[cmd]()
    elif cmd == 'switch':
        cmd_switch(argv[2] if len(argv) > 2 else '')
    elif cmd == 'customers':
        cmd_customers(max(1, min(200, int(argv[2]))) if len(argv) > 2 and argv[2].isdigit() else 10)
    else:
        print(__doc__)


if __name__ == '__main__':
    main(sys.argv)
