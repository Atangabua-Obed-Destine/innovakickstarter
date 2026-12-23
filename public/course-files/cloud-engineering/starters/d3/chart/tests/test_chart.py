"""Self-check for your Helm chart. It runs "helm template" and reads the result.
Run from the folder that holds chart/ and tests/:   pip install pyyaml   then   python -m unittest tests.test_chart
No cluster is needed, only the helm program."""
import os
import pathlib
import shlex
import subprocess
import unittest

try:
    import yaml
except ImportError:
    yaml = None

ROOT = pathlib.Path(__file__).resolve().parent.parent
CHART = ROOT / 'chart' / 'agent-api'
HELM = shlex.split(os.environ.get('HELM', 'helm'), posix=os.name != 'nt')


def render(*args, name='agent-api'):
    done = subprocess.run([*HELM, 'template', name, str(CHART), *args], capture_output=True, text=True)
    if done.returncode:
        raise AssertionError('helm template failed:\n' + done.stderr)
    return {d['kind']: d for d in yaml.safe_load_all(done.stdout) if d}


@unittest.skipIf(yaml is None, 'PyYAML is missing: pip install pyyaml')
class ChartTest(unittest.TestCase):
    def test_replicas_come_from_values(self):
        self.assertEqual(render('--set', 'replicaCount=4')['Deployment']['spec'].get('replicas'), 4, 'TODO 1')

    def test_no_fixed_replicas_when_autoscaling(self):
        docs = render('--set', 'autoscaling.enabled=true')
        self.assertIn('HorizontalPodAutoscaler', docs)
        self.assertNotIn('replicas', docs['Deployment']['spec'], 'TODO 1: the autoscaler and the chart would fight over the number')

    def test_image_tag_and_its_default(self):
        box = render()['Deployment']['spec']['template']['spec']['containers'][0]
        self.assertEqual(box['image'], 'mgc/agent-api:1.0.0', 'TODO 2: an empty tag means appVersion')
        box = render('--set', 'image.tag=1.1.0')['Deployment']['spec']['template']['spec']['containers'][0]
        self.assertEqual(box['image'], 'mgc/agent-api:1.1.0', 'TODO 2')

    def test_resources_come_from_values(self):
        box = render('--set', 'resources.limits.memory=256Mi')['Deployment']['spec']['template']['spec']['containers'][0]
        self.assertEqual(box['resources'].get('limits', {}).get('memory'), '256Mi', 'TODO 3')

    def test_ingress_can_be_switched_off_and_renamed(self):
        self.assertNotIn('Ingress', render('--set', 'ingress.enabled=false'), 'TODO 4')
        host = render('-f', str(CHART / 'values-dev.yaml'))['Ingress']['spec']['rules'][0]['host']
        self.assertEqual(host, 'agents-dev.mungocash.example', 'TODO 4')

    def test_production_values(self):
        hpa = render('-f', str(CHART / 'values-prod.yaml')).get('HorizontalPodAutoscaler')
        self.assertIsNotNone(hpa, 'TODO 5: production needs autoscaling')
        self.assertEqual((hpa['spec']['minReplicas'], hpa['spec']['maxReplicas']), (3, 15), 'TODO 5')

    def test_two_releases_do_not_clash(self):
        one, two = render(name='agent-api'), render(name='agent-api-test')
        self.assertNotEqual(one['Service']['metadata']['name'], two['Service']['metadata']['name'])


if __name__ == '__main__':
    unittest.main()
