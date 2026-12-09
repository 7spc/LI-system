"""Opt-in synthetic Postmark round trip; never uses an inbox or a Live server."""

import json
import os
import re
import sys
from time import sleep
from urllib.error import HTTPError, URLError
from urllib.parse import parse_qs, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener

ORIGIN = 'https://api.postmarkapp.com'
BLACKHOLE = 'test@blackhole.postmarkapp.com'
REF = r'[0-7][0-9A-HJKMNP-TV-Z]{25}'


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class SandboxError(RuntimeError):
    pass


def sandbox_lookup(request, from_address, expected_server, link, attempts=8):
    parts = urlsplit(link)
    if (parts.scheme, parts.netloc, parts.path, parts.query) != (
        'https', 'registration.example.test', '/registration/email-confirmation', '',
    ):
        raise SandboxError('Rejected non-synthetic confirmation link.')
    params = parse_qs(parts.fragment, strict_parsing=True, max_num_fields=3)
    if (set(params) != {'case', 'challenge', 'proof'} or any(len(v) != 1 for v in params.values())
            or not all(re.fullmatch(REF, params[x][0]) for x in ('case', 'challenge'))
            or not re.fullmatch(r'[a-f0-9]{64}', params['proof'][0])):
        raise SandboxError('Rejected an invalid synthetic proof.')
    server = request('/server')
    if type(server.get('ID')) is not int or server['ID'] != expected_server or server.get('DeliveryType') != 'Sandbox':
        raise SandboxError('Refused to send: server ID and Sandbox mode must both match.')
    if any(server.get(k) for k in ('DeliveryHookUrl', 'BounceHookUrl', 'OpenHookUrl')):
        raise SandboxError('Refused to send: the Sandbox has legacy outbound webhooks.')
    if request('/webhooks?MessageStream=outbound').get('Webhooks') != []:
        raise SandboxError('Refused to send: the Sandbox stream has configured or unverifiable webhooks.')
    tracking = params['challenge'][0]
    payload = {
        'From': from_address, 'To': BLACKHOLE, 'Subject': 'LI-System synthetic confirmation rehearsal',
        'TextBody': 'Synthetic fixture only.\n' + link, 'MessageStream': 'outbound',
        'TrackOpens': False, 'TrackLinks': 'None',
        'Metadata': {'li_registration_ref': tracking},
    }
    # Exactly one POST. An unknown outcome must never issue a retry.
    try:
        issued = request('/email', payload)
    except SandboxError:
        raise SandboxError('Provider acceptance not verified. No resend attempted.') from None
    msg = issued.get('MessageID')
    if issued.get('ErrorCode') != 0 or not isinstance(msg, str) or not re.fullmatch(r'[0-9a-fA-F-]{36}', msg):
        raise SandboxError('Provider acceptance not verified. No resend attempted.')
    for i in range(attempts):
        item = request('/messages/outbound/' + msg + '/details', wait_for_index=True)
        if item is not None:
            if (item.get('Sandboxed') is not True or item.get('MessageID') != msg
                    or item.get('Recipients') != [BLACKHOLE]
                    or item.get('Metadata', {}).get('li_registration_ref') != tracking
                    or link not in item.get('TextBody', '')):
                raise SandboxError('Provider record does not match the Sandbox fixture.')
            return
        if i + 1 < attempts:
            sleep(0.65)
    raise SandboxError('Accepted, but provider details not indexed yet. No resend attempted.')


def http_transport(token):
    client = build_opener(NoRedirect())

    def request(endpoint, data=None, *, wait_for_index=False):
        req = Request(ORIGIN + endpoint, None if data is None else json.dumps(data).encode('utf-8'),
                      headers={'X-Postmark-Server-Token': token, 'Accept': 'application/json',
                               'Content-Type': 'application/json'})
        try:
            with client.open(req, timeout=8) as res:
                result = json.loads(res.read(256 * 1024))
        except HTTPError as exc:
            if wait_for_index and exc.code == 404:
                return None
            raise SandboxError(f'Provider returned HTTP {exc.code}.') from None
        except (URLError, TimeoutError, ValueError):
            raise SandboxError('Provider connection or response could not be verified.') from None
        if not isinstance(result, dict):
            raise SandboxError('Provider response was not an object.')
        return result
    return request


def main():
    token = os.getenv('LI_POSTMARK_SANDBOX_SERVER_TOKEN', '')
    sender = os.getenv('LI_POSTMARK_SANDBOX_FROM', '')
    server = os.getenv('LI_POSTMARK_SANDBOX_SERVER_ID', '')
    if (not re.fullmatch(r'[A-Za-z0-9-]{24,128}', token)
            or not re.fullmatch(r'[0-9]{1,12}', server)
            or not re.fullmatch(r'[A-Za-z0-9._+%-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}', sender)):
        raise SandboxError('Inject the authorized Sandbox server token, ID and verified sender securely before running.')
    fragment = sys.stdin.read(2048).strip()
    sandbox_lookup(http_transport(token), sender, int(server),
                   'https://registration.example.test/registration/email-confirmation#' + fragment)
    print('PASS: exactly one matching Postmark Sandbox message observed; no real inbox.')


if __name__ == '__main__':
    try:
        main()
    except (SandboxError, ValueError):
        # No response bodies, provider headers, tokens, or synthetic proof URLs.
        sys.exit('Postmark Sandbox round trip was not verified; no real delivery requested.')
