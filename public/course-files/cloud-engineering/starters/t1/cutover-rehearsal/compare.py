"""compare.py: the data check of the cutover. YOUR work: finish the three functions.

lab.py calls them with the two databases, read into dictionaries:
    old = the orders in Bamenda, new = the orders in AWS
    {17: {'id': 17, 'channel': 'CAV', 'status': 'paid', 'total_fcfa': 42500, ...}, 18: {...}, ...}

Run the self-check after each function:  python -m unittest -v
"""


def missing_orders(old, new):
    """Return the sorted list of order ids that are in old but not in new."""
    # TODO 1
    return None


def changed_orders(old, new):
    """Return the sorted list of ids that are in BOTH, but whose status or total_fcfa is different."""
    # TODO 2
    return None


def total_difference(old, new):
    """Return the total_fcfa of all orders in old, minus the total_fcfa of all orders in new."""
    # TODO 3
    return None
