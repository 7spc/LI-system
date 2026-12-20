"""Read only the authorized Postmark Sandbox's identity and outbound-hook state."""

import json
import os
import re
import sys
from urllib.error import HTTPError, URLError
from urllib.request import HTTPRedirectHandler, ProxyHandler, Request, build_opener

ORIGIN = 'https://api.postmarkapp.com'
SERVER_ID = 21355188
ENDPOINTS = {'server': '/server', 'webhooks': '/webhooks?MessageStream=outbound'}
LIMIT = 128 * 1024


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class CheckFailed(Exception):
    """Only fixed codes may be used as messages."""


def read_endpoint(client, stage, token):
    request = Request(ORIGIN + ENDPOINTS[stage], method='GET',
                      headers={'Accept': 'application/json', 'X-Postmark-Server-Token': token})
    try:
        with client.open(request, timeout=8) as response:
            data = response.read(LIMIT + 1)
    except HTTPError as exc:
        code = exc.code
        exc.close()
        failure = ('auth_denied' if code in (401, 403) else
                   'redirect_refused' if 300 <= code < 400 else 'http_error')
        raise CheckFailed(f'{stage}_{failure}') from None
    except (URLError, OSError):
        raise CheckFailed(f'{stage}_connection_error') from None
    if len(data) > LIMIT:
        raise CheckFailed(f'{stage}_invalid_response')
    try:
        result = json.loads(data)
    except ValueError:
        raise CheckFailed(f'{stage}_invalid_response') from None
    if not isinstance(result, dict):
        raise CheckFailed(f'{stage}_invalid_response')
    return result


def check(token, client=None):
    if not re.fullmatch(r'[A-Za-z0-9-]{24,128}', token):
        raise CheckFailed('credential_missing_or_wrong_format')
    if client is None:
        client = build_opener(ProxyHandler({}), NoRedirect())
    server = read_endpoint(client, 'server', token)
    if type(server.get('ID')) is not int or server['ID'] != SERVER_ID:
        raise CheckFailed('server_id_mismatch')
    if server.get('DeliveryType') != 'Sandbox':
        raise CheckFailed('server_not_verified_sandbox')
    if any(server.get(key) for key in ('DeliveryHookUrl', 'BounceHookUrl', 'OpenHookUrl')):
        raise CheckFailed('legacy_outbound_webhook_configured')
    hooks = read_endpoint(client, 'webhooks', token).get('Webhooks')
    if not isinstance(hooks, list):
        raise CheckFailed('webhooks_invalid_response')
    if hooks:
        raise CheckFailed('outbound_webhook_configured')


def main():
    try:
        check(os.getenv('LI_POSTMARK_SANDBOX_SERVER_TOKEN', ''))
    except CheckFailed as failure:
        print(f'Postmark read-only preflight: {failure}', file=sys.stderr)
        return 1
    print('Postmark read-only preflight: sandbox_and_outbound_hook_boundary_verified; no mail sent.')
    return 0


if __name__ == '__main__':
    sys.exit(main())
