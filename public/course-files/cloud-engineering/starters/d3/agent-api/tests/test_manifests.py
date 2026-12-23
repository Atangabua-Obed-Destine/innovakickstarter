"""Self-check for your Kubernetes files. Run:  pip install pyyaml   then   python -m unittest tests.test_manifests"""
import pathlib
import unittest

try:
    import yaml
except ImportError:
    yaml = None

K8S = pathlib.Path(__file__).resolve().parent.parent / 'k8s'


def load(kind):
    for path in sorted(K8S.glob('*.yaml')):
        for doc in yaml.safe_load_all(path.read_text(encoding='utf-8')):
            if doc and doc.get('kind') == kind:
                return doc
    raise AssertionError(f'no {kind} found in {K8S}')


@unittest.skipIf(yaml is None, 'PyYAML is missing: pip install pyyaml')
class ManifestTest(unittest.TestCase):
    def setUp(self):
        self.dep = load('Deployment')
        self.svc = load('Service')
        self.pod = self.dep['spec']['template']
        self.box = self.pod['spec']['containers'][0]

    def test_more_than_one_copy(self):
        self.assertGreaterEqual(self.dep['spec'].get('replicas', 1), 2, 'TODO 1: one copy cannot survive a failure')

    def test_selector_matches_the_pod_labels(self):
        wanted = self.dep['spec']['selector']['matchLabels']
        self.assertEqual(wanted, {k: self.pod['metadata']['labels'].get(k) for k in wanted}, 'TODO 2: labels and selector differ')

    def test_image_has_an_exact_tag(self):
        name, _, tag = self.box['image'].rpartition(':')
        self.assertTrue(name and tag and tag != 'latest', 'TODO 3: use an exact tag')

    def test_probes_ask_the_right_questions(self):
        self.assertEqual(self.box.get('readinessProbe', {}).get('httpGet', {}).get('path'), '/ready', 'TODO 4')
        self.assertEqual(self.box.get('livenessProbe', {}).get('httpGet', {}).get('path'), '/health', 'TODO 4')

    def test_requests_and_memory_limit(self):
        res = self.box.get('resources', {})
        self.assertIn('cpu', res.get('requests', {}), 'TODO 5: without a CPU request, autoscaling cannot work')
        self.assertIn('memory', res.get('requests', {}), 'TODO 5')
        self.assertIn('memory', res.get('limits', {}), 'TODO 5')

    def test_service_finds_the_pods(self):
        selector = self.svc['spec'].get('selector') or {}
        self.assertTrue(selector, 'TODO 6: a Service without a selector finds no pods')
        for key, value in selector.items():
            self.assertEqual(self.pod['metadata']['labels'].get(key), value, 'TODO 6: the Service looks for another label')

    def test_service_port_reaches_the_container(self):
        port = (self.svc['spec'].get('ports') or [{}])[0]
        names = {p.get('name') for p in self.box.get('ports', [])} | {p.get('containerPort') for p in self.box.get('ports', [])}
        self.assertEqual(port.get('port'), 80, 'TODO 7')
        self.assertIn(port.get('targetPort'), names, 'TODO 7: targetPort must be a port of the container')


if __name__ == '__main__':
    unittest.main()
