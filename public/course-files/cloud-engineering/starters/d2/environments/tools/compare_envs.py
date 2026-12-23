"""Compare the MungoCash environments and list every setting that differs. Python standard library only.

Usage:  python tools/compare_envs.py            compares envs/staging with envs/prod
        python tools/compare_envs.py dev prod   compares two others

A difference is fine only if it is explained in ALLOWED (see allowed_differences.py). The program ends with
code 1 when something is not explained, so a pipeline can stop."""
import os
import re
import sys

from allowed_differences import ALLOWED

ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'envs')


def settings(env, root=ROOT):
    """{setting: value} from terraform.tfvars, plus one "module <name>" entry per module version in main.tf."""
    out = {}
    with open(os.path.join(root, env, 'terraform.tfvars'), encoding='utf-8') as f:
        for line in f:
            m = re.match(r'\s*(\w+)\s*=\s*(.+?)\s*$', line)
            if m:
                out[m.group(1)] = m.group(2).strip('"')
    with open(os.path.join(root, env, 'main.tf'), encoding='utf-8') as f:
        for name, ref in re.findall(r'module "(\w+)" \{\s*source\s*=\s*"[^"]*\?ref=([^"]+)"', f.read()):
            out[f'module {name}'] = ref
    return out


def differences(a, b):
    """[(setting, value in a, value in b)] sorted by name, only where they differ."""
    return [(k, a.get(k, '(missing)'), b.get(k, '(missing)')) for k in sorted(set(a) | set(b)) if a.get(k) != b.get(k)]


def main(one='staging', two='prod'):
    diffs = differences(settings(one), settings(two))
    unexplained = 0
    print(f'{"setting":<26}{one:<16}{two:<16}why')
    for name, x, y in diffs:
        why = ALLOWED.get(name, '')
        unexplained += not why
        print(f'{name:<26}{x:<16}{y:<16}{why or "NOT EXPLAINED"}')
    print(f'\n{len(diffs)} differences, {unexplained} not explained')
    return 1 if unexplained else 0


if __name__ == '__main__':
    sys.exit(main(*sys.argv[1:3]))
