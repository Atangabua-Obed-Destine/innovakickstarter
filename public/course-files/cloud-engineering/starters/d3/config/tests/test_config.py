"""Self-check for the configuration lesson. Run from the repository root:  pip install pyyaml  then  python -m unittest tests.test_config"""
import pathlib
import re
import unittest

try:
    import yaml
except ImportError:
    yaml = None

ROOT = pathlib.Path(__file__).resolve().parent.parent


def docs():
    out = []
    for p in sorted((ROOT / 'k8s').glob('*.yaml')):
        out += [d for d in yaml.safe_load_all(p.read_text(encoding='utf-8')) if d]
    return out


@unittest.skipIf(yaml is None, 'PyYAML is missing: pip install pyyaml')
class ConfigTest(unittest.TestCase):
    def box(self):
        d = next(x for x in docs() if x['kind'] == 'Deployment')
        return d['spec']['template']['spec']['containers'][0]

    def test_configmap(self):
        cm = [x for x in docs() if x['kind'] == 'ConfigMap']
        self.assertEqual(len(cm), 1, 'TODO 1: k8s/05-configmap.yaml has no ConfigMap yet')
        self.assertEqual(cm[0]['metadata'], {'name': 'agent-api-config', 'namespace': 'mungocash'}, 'TODO 1')
        for key, value in cm[0]['data'].items():
            self.assertIsInstance(value, str, f'TODO 1: {key} must be text, in quotes')
        self.assertLessEqual({'MESSAGE', 'FEE_PERCENT', 'BREAK_READY'}, set(cm[0]['data']), 'TODO 1')

    def test_deployment_reads_both(self):
        refs = self.box().get('envFrom', [])
        self.assertIn({'configMapRef': {'name': 'agent-api-config'}}, refs, 'TODO 2')
        self.assertIn({'secretRef': {'name': 'agent-api-db'}}, refs, 'TODO 3')

    def test_no_secret_in_git(self):
        self.assertFalse([x for x in docs() if x['kind'] == 'Secret'], 'a Secret file in k8s/ would put the password in Git')
        ignore = ROOT / '.gitignore'
        self.assertTrue(ignore.exists(), 'there is no .gitignore here: run this test in your mgc-agent-api folder (the .gitignore came with the last lesson)')
        self.assertTrue(re.search(r'^(\*|db)\.env$', ignore.read_text(encoding='utf-8'), re.M), 'db.env must be in .gitignore')
        self.assertNotIn('DB_PASSWORD', [e.get('name') for e in self.box().get('env', [])], 'never write the password in the Deployment')


if __name__ == '__main__':
    unittest.main()
