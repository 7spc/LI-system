import io
import json
import unittest
from unittest.mock import Mock
from urllib.error import HTTPError, URLError

import preflight

TOKEN = 'mock-only-credential-00000000000'
SERVER = {'ID': preflight.SERVER_ID, 'DeliveryType': 'Sandbox'}


class PreflightTest(unittest.TestCase):
    def client(self, *results):
        client = Mock()
        client.open.side_effect = [io.BytesIO(json.dumps(x).encode())
                                   if not isinstance(x, Exception) else x for x in results]
        return client

    def test_only_fixed_get_requests_without_payload(self):
        client = self.client(SERVER, {'Webhooks': []})
        preflight.check(TOKEN, client)
        requests = [call.args[0] for call in client.open.call_args_list]
        self.assertEqual([r.full_url for r in requests], [
            'https://api.postmarkapp.com/server',
            'https://api.postmarkapp.com/webhooks?MessageStream=outbound',
        ])
        self.assertTrue(all(r.get_method() == 'GET' and r.data is None for r in requests))

    def test_missing_credential_makes_no_request(self):
        client = self.client()
        with self.assertRaisesRegex(preflight.CheckFailed, '^credential_missing_or_wrong_format$'):
            preflight.check('', client)
        client.open.assert_not_called()

    def test_live_wrong_id_and_legacy_hooks_stop_after_one_read(self):
        for payload, code in [
            ({**SERVER, 'DeliveryType': 'Live'}, 'server_not_verified_sandbox'),
            ({**SERVER, 'ID': 1}, 'server_id_mismatch'),
            ({**SERVER, 'BounceHookUrl': 'unused.example.test'}, 'legacy_outbound_webhook_configured'),
        ]:
            with self.subTest(code=code):
                client = self.client(payload)
                with self.assertRaisesRegex(preflight.CheckFailed, '^' + code + '$'):
                    preflight.check(TOKEN, client)
                client.open.assert_called_once()

    def test_outbound_hooks_and_missing_list_refused(self):
        for result, code in [
            ({'Webhooks': [{}]}, 'outbound_webhook_configured'),
            ({}, 'webhooks_invalid_response'),
        ]:
            with self.subTest(code=code):
                with self.assertRaisesRegex(preflight.CheckFailed, '^' + code + '$'):
                    preflight.check(TOKEN, self.client(SERVER, result))

    def test_exception_details_are_not_reported(self):
        for e, code in [
            (HTTPError('https://unused.example.test', 401, TOKEN, {}, io.BytesIO(TOKEN.encode())), 'server_auth_denied'),
            (HTTPError('https://unused.example.test', 302, TOKEN, {}, io.BytesIO(TOKEN.encode())), 'server_redirect_refused'),
            (URLError(TOKEN), 'server_connection_error'),
        ]:
            with self.subTest(code=code):
                client = self.client(e)
                with self.assertRaisesRegex(preflight.CheckFailed, '^' + code + '$'):
                    preflight.check(TOKEN, client)
                client.open.assert_called_once()

    def test_redirect_handler_never_constructs_another_request(self):
        self.assertIsNone(preflight.NoRedirect().redirect_request(None, None, 302, '', {}, 'https://example.test/'))
