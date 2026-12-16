"""Offline checks for the fail-closed provider rehearsal."""
import importlib.util
from pathlib import Path
import unittest

spec = importlib.util.spec_from_file_location('sandbox', Path(__file__).with_name('postmark-sandbox.py'))
sandbox = importlib.util.module_from_spec(spec)
spec.loader.exec_module(sandbox)
LINK = ('https://registration.example.test/registration/email-confirmation#case='
        + '0' * 26 + '&challenge=' + '1' * 26 + '&proof=' + 'a' * 64)
MID = '07311c54-0687-4ab9-b034-b54b5bad88ba'


class SandboxBoundary(unittest.TestCase):
    def run_round_trip(self, *, server_mode='Sandbox', server_id=42, response=None, unknown=False, link=LINK, webhooks=None):
        calls = []

        def request(route, payload=None, **kwargs):
            calls.append((route, payload))
            if route == '/server':
                return {'ID': server_id, 'DeliveryType': server_mode}
            if route == '/webhooks?MessageStream=outbound':
                return {'Webhooks': webhooks if webhooks is not None else []}
            if route == '/email':
                if unknown:
                    raise sandbox.SandboxError('no response')
                return {'ErrorCode': 0, 'MessageID': MID}
            return response if response is not None else {
                'MessageID': MID, 'Sandboxed': True, 'Recipients': [sandbox.BLACKHOLE],
                'Metadata': {'li_registration_ref': '1' * 26}, 'TextBody': LINK,
            }

        try:
            sandbox.sandbox_lookup(request, 'fixture@example.test', 42, link, attempts=1)
        except sandbox.SandboxError:
            return calls, False
        return calls, True

    def test_verified_provider_and_single_blackhole_recipient(self):
        calls, ok = self.run_round_trip()
        self.assertTrue(ok)
        self.assertEqual([x[0] for x in calls], ['/server', '/webhooks?MessageStream=outbound', '/email', f'/messages/outbound/{MID}/details'])
        self.assertEqual(calls[2][1]['To'], sandbox.BLACKHOLE)
        self.assertNotIn('Cc', calls[2][1])
        self.assertNotIn('Bcc', calls[2][1])

    def test_live_or_unrelated_server_never_sends(self):
        for variant in [{'server_mode': 'Live'}, {'server_id': 43}]:
            calls, ok = self.run_round_trip(**variant)
            self.assertFalse(ok)
            self.assertEqual(calls, [('/server', None)])

    def test_non_synthetic_link_never_connects(self):
        calls, ok = self.run_round_trip(link=LINK.replace('registration.example.test', 'example.com'))
        self.assertFalse(ok)
        self.assertEqual(calls, [])

    def test_ambiguous_acceptance_never_resends(self):
        calls, ok = self.run_round_trip(unknown=True)
        self.assertFalse(ok)
        self.assertEqual([c[0] for c in calls], ['/server', '/webhooks?MessageStream=outbound', '/email'])

    def test_outbound_webhook_blocks_the_send(self):
        calls, ok = self.run_round_trip(webhooks=[{'ID': 2}])
        self.assertFalse(ok)
        self.assertEqual([c[0] for c in calls], ['/server', '/webhooks?MessageStream=outbound'])

    def test_provider_record_must_prove_sandbox(self):
        calls, ok = self.run_round_trip(response={'MessageID': MID, 'Sandboxed': False})
        self.assertFalse(ok)
        self.assertEqual(sum(c[0] == '/email' for c in calls), 1)


if __name__ == '__main__':
    unittest.main()
