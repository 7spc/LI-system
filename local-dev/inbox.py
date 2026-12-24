"""Local operator inbox for the synthetic fixtures; never part of Laravel."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import json
import re
from pathlib import Path
from secrets import compare_digest
from threading import Lock

INBOX = 'http://127.0.0.1:8091'
HOST = '127.0.0.1:8091'
ASSETS = Path(__file__).resolve().parent
STATIC = {'/': ('inbox.html','text/html; charset=utf-8'),
          '/inbox.js': ('inbox.js','text/javascript; charset=utf-8'),
          '/inbox.css': ('inbox.css','text/css; charset=utf-8')}


def build_server(address, key, gate, account, code, collect, setup, team=None, recovery=None):
    # Credentials are not served by Laravel; only this explicit synthetic owner tool receives them.
    actions = {'/api/account': account, '/api/code': code, '/api/collect': collect}
    if team is not None:
        actions['/api/team'] = team
    if recovery is not None:
        actions['/api/recovery'] = recovery
    setup_lock = Lock()

    class InboxHandler(BaseHTTPRequestHandler):
        def log_message(self, fmt, *args):
            # Do not record links, operator tokens, codes or any fixture payload.
            pass

        def send_data(self, status, mime, data):
            self.send_response(status)
            if self.path == '/api/account' and status == 200:
                self.send_header('Set-Cookie', 'li_local_gate=' + gate + '; Path=/; HttpOnly; SameSite=Strict')
            self.send_header('Content-Type', mime)
            self.send_header('Content-Length', str(len(data)))
            self.send_header('Cache-Control', 'no-store')
            self.send_header('Referrer-Policy', 'no-referrer')
            self.send_header('X-Content-Type-Options', 'nosniff')
            self.send_header('X-Frame-Options', 'DENY')
            self.send_header('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'none'")
            self.send_header('Cross-Origin-Resource-Policy', 'same-origin')
            self.end_headers()
            self.wfile.write(data)

        def send_json(self, status, obj):
            self.send_data(status, 'application/json; charset=utf-8', json.dumps(obj, ensure_ascii=False).encode())

        def blocked(self):
            return self.headers.get('Host') != HOST

        def do_GET(self):
            if self.blocked():
                return self.send_json(403, {'error':'هذا الصندوق يعمل على localhost فقط.'})
            target = STATIC.get(self.path)
            if target is None:
                return self.send_json(404, {'error':'المسار غير موجود.'})
            file, mime = target
            return self.send_data(200, mime, (ASSETS / file).read_bytes())

        def do_POST(self):
            token = self.headers.get('X-LI-Local-Owner', '')
            if (self.blocked() or self.headers.get('Origin') != INBOX
                    or not token.isascii() or len(token) != len(key) or not compare_digest(token, key)
                    or self.headers.get('Sec-Fetch-Site', 'same-origin') != 'same-origin'):
                return self.send_json(403, {'error':'افتح الصندوق من OPEN-INBOX.cmd على جهازك.'})
            if self.headers.get('Content-Length', '0') != '0' or self.headers.get('Transfer-Encoding'):
                return self.send_json(400, {'error':'الطلب غير مدعوم.'})
            match = re.fullmatch(r'/api/setup/([0-7][0-9A-HJKMNP-TV-Z]{25})', self.path)
            if match:
                with setup_lock:
                    return self.send_json(*setup(match[1]))
            action = actions.get(self.path)
            if action is None:
                return self.send_json(404, {'error':'المسار غير موجود.'})
            if self.path in ('/api/collect', '/api/team', '/api/recovery'):
                with setup_lock:
                    result = action()
            else:
                result = action()
            return self.send_json(*result)

    return ThreadingHTTPServer(address, InboxHandler)
