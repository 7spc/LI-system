"""Two synthetic requests in a fresh runner only. Never use an external URL."""
from http.client import HTTPConnection
from http.cookies import SimpleCookie
from urllib.parse import urlencode, parse_qsl, urlsplit
import json
import re


def require(condition, step):
    if not condition:
        raise RuntimeError('Intake check failed at ' + step)


def run_checks(key):
    cookies = {}
    csrf = ''

    def call(path, data=None, *, expected=200, inbox=False, as_json=False):
        port = 8091 if inbox else 8090
        headers = {'Origin': 'http://127.0.0.1:' + str(port), 'Accept': 'application/json'}
        if inbox:
            headers['X-LI-Local-Owner'] = key
        else:
            headers['Cookie'] = '; '.join(k + '=' + v for k, v in cookies.items())
            if csrf:
                headers['X-CSRF-TOKEN'] = csrf
        body = None
        if data is not None:
            body = json.dumps(data) if as_json else urlencode(data)
            headers['Content-Type'] = 'application/json' if as_json else 'application/x-www-form-urlencoded'
        conn = HTTPConnection('127.0.0.1', port, timeout=25)
        try:
            conn.request('GET' if data is None else 'POST', path, body, headers)
            response = conn.getresponse()
            raw = response.read().decode()
            require(response.status == expected, path.split('/setup/')[0] + ' HTTP ' + str(response.status))
            for name, value in response.getheaders():
                if name.lower() == 'set-cookie':
                    for item in SimpleCookie(value).values():
                        cookies[item.key] = item.value
            return json.loads(raw) if raw and 'application/json' in response.getheader('Content-Type', '') else raw
        finally:
            conn.close()

    def token():
        return call('/api/v1/auth/csrf')['csrf_token']

    def inbox(action, status=200):
        return call('/api/' + action, {}, inbox=True, expected=status)

    def revision(page):
        require('name="code"' not in page, 'unexpected second challenge')
        match = re.search(r'name="revision" value="([0-9]+)"', page)
        require(match, 'review revision')
        return match.group(1)

    operator = inbox('account')
    home = call('/')
    require('/platform/sign-in' not in home and all('tier=' + tier in home for tier in
            ('bronze', 'silver', 'gold', 'platinum', 'diamond')), 'landing')
    csrf = token()
    call('/portal/support',dict(email='tester@example.test',topic='plans',message='Test local support'),expected=201)
    path = '/registration/laboratory'
    require('name="consent"' in call(path), 'application form')
    sample = dict(owner='Sample Manager', capacity='Owner', phone='07700000000', lab_phone='07700000001',
                  english_name='Sample lab', lab_email='lab@example.test', governorate='الأنبار',
                  district='الرمادي', subdistrict='الوفاء', address='Demo street', hours='08-16', consent='yes')
    cases = []
    for tier, term in [('bronze', 'monthly'), ('gold', 'yearly')]:
        form = dict(sample, email=tier+'@example.test', laboratory_name='Sample '+tier,
                    licence='DEMO-'+tier, tier=tier, term=term, plan_revision='1')
        if not cases:
            call(path, dict(form, tier='unknown'), expected=409)
            call(path, dict(form, slots='9000'), expected=422)
            call(path, dict(form, district='الموصل'), expected=422)
        call(path, form, expected=202)
        mail = next(m for m in inbox('collect')['items'] if m['applicant'] == form['email'])
        fields = dict(parse_qsl(urlsplit(mail['confirmation']).fragment))
        require(call('/registration/email-confirmation', fields)['confirmed'], 'email confirmation')
        cases.append(mail['case'])
    print('PASS landing, two applications, validation and email confirmation', flush=True)
    call('/api/v1/platform/auth/login', dict(email=operator['email'], password=operator['password']), as_json=True)
    csrf = token()
    feed = '/api/v1/platform/dashboard'
    call(feed, expected=403)
    call('/platform/plans', expected=403)
    call('/platform/support', expected=403)
    call('/api/v1/auth/mfa/challenge', {'code': inbox('code')['code']}, expected=204, as_json=True)
    csrf = token()
    require('Test local support' in call('/platform/support'), 'authorised support read')
    require('إدارة' in call('/platform/dashboard'), 'admin dashboard')
    require('name="monthly_iqd"' in call('/platform/plans'), 'plan editor')
    publication = dict(publication='1',mark='LI',headline='تجربة التسجيل',coupon='TEST20',percent='20',until='2099-12-31')
    call('/platform/plans', publication, expected=302)
    require('تجربة التسجيل' in call('/'), 'portal publication')
    package = dict(code='gold',revision='1',ar='ذهبي',en='Gold',active='1',staff='12',deputies='2',
                   slots='900',priority='3',branches='0',monthly_iqd='50000',yearly_usd='300',discount='10')
    call('/platform/plans', package, expected=302)
    catalog = call('/registration/plans')
    require('36,000' in catalog and 'data-coupon="TEST20"' in catalog, 'coupon after plan discount')
    require('45,000' in catalog and '270.00' in catalog and 'data-slots="900"' in catalog,'published prices')
    call('/platform/plans', dict(package,slots='999'), expected=302)
    require('data-slots="900"' in call('/registration/plans'), 'stale update refused')
    call('/platform/plans', dict(package,code='new',revision='0',ar='تجريبية',en='Trial',slots='456'), expected=302)
    trial = re.search(r'value="(p_[a-f0-9]+)"',call('/registration/plans'))
    require(trial, 'custom plan creation')
    call('/platform/plans', dict(package,code=trial.group(1),ar='تجريبية',en='Trial',active='0'),expected=302)
    require(trial.group(1) not in call('/registration/plans'), 'archived plan hidden')
    call(path, form, expected=409)
    rows = {row['id']: row for row in call(feed)['rows']}
    rejected, approved = cases
    require(rows[rejected]['requestedSlots'] == 150 and rows[approved]['requestedSlots'] == 750, 'requested quotas')
    require(rows[approved]['province'] == 'الأنبار' and rows[approved]['district'] == 'الرمادي', 'declared location')
    require('email' not in rows[approved] and 'sealed_profile' not in rows[approved], 'summary privacy')
    base = '/platform/laboratory-applications/'
    refusal = base + rejected
    rev = revision(call(refusal + '/approval'))
    call(refusal + '/reject', dict(revision=rev, reason='incomplete'), expected=303)
    require('رُفض' in inbox('setup/'+rejected, 409)['error'], 'rejection blocks setup')
    print('PASS session MFA and rejection with reason', flush=True)
    target = base + approved
    page = call(target+'/approval')
    require('Sample Manager' in page and '750' in page, 'sealed profile')
    call(target+'/evidence', dict(revision=revision(page), issuer=operator['issuer'], licence='DEMO-gold',
                                authority_checked='yes', licence_checked='yes', address_checked='yes'), expected=303)
    decision = dict(revision=revision(call(target+'/approval')), tier='gold', term='yearly')
    call(target+'/approval', dict(decision, tier='diamond'), expected=409)
    call(target+'/approval', dict(decision, term='monthly'), expected=409)
    call(target+'/approval', decision)
    updated = {row['id']: row for row in call(feed)['rows']}
    require(rejected not in updated and updated[approved]['phase'] == 'approved'
            and updated[approved]['tier'] == 'gold' and updated[approved]['term'] == 'yearly', 'final decisions')
    require('/registration/manager-setup#' in inbox('setup/'+approved)['url'], 'manager invitation')
    states = {item['case']: item for item in inbox('collect')['items']}
    require('edit' in states[rejected] and 'edit' not in states[approved], 'correction eligibility')
    require('الموافقة' in states[approved]['status'], 'approval notification')
    call('/api/v1/auth/logout', {}, expected=204)
    call(feed, expected=401)
    print('PASS approval, plan integrity, invitation, logout. Checking restart next.', flush=True)
