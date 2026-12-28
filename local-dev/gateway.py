"""Host-loopback entry for the disposable Docker and native laboratory.
Only the private inbox can issue the per-run HttpOnly access cookie. The
upstream PHP listener is private, and clients cannot choose its destination.
"""
from http.client import HTTPConnection, HTTPException
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from secrets import compare_digest
from urllib.parse import urlsplit
import re
import hashlib
import json
from mobile import Mobile

HOST = '127.0.0.1:8090'
SAFE = {'accept', 'accept-language', 'content-type', 'user-agent', 'x-csrf-token',
        'x-xsrf-token', 'x-requested-with', 'origin', 'sec-fetch-site', 'sec-fetch-mode'}
HOP = {'connection', 'transfer-encoding', 'content-length', 'date', 'server', 'keep-alive'}


def build_gateway(address, port, gate, mobile_seed=None):
    mobile = Mobile(mobile_seed)
    class LocalApp(BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def setup(self):
            super().setup()
            self.connection.settimeout(15)

        def send_response(self, code, message=None):
            if code >= 400:
                key = str(code) if str(code) in self.server.errors else 'other'
                with mobile.lock:
                    self.server.errors[key] += 1
            super().send_response(code, message)

        def stop(self, status):
            self.send_response(status)
            self.send_header('Cache-Control', 'no-store')
            self.send_header('Content-Type', 'text/plain; charset=utf-8')
            self.end_headers()
            english = self.headers.get('Accept-Language','').lower().startswith('en')
            message = ('Open OPEN-INBOX.cmd first in the same browser.' if english else 'افتح OPEN-INBOX.cmd أولاً، ثم افتح المشروع بنفس المتصفح.') if status==403 else ('Request failed.' if english else 'تعذّر تنفيذ الطلب.')
            self.wfile.write(message.encode())

        def mobile_reply(self, data):
            raw = json.dumps(data).encode()
            self.send_response(200)
            self.send_header('Content-Type','application/json')
            self.send_header('Cache-Control','no-store')
            self.send_header('Content-Length',str(len(raw)))
            self.end_headers()
            self.wfile.write(raw)

        def forward(self):
            try:
                length = int(self.headers.get('Content-Length', '0'))
                url = urlsplit(self.path)
            except ValueError:
                return self.stop(400)
            if (not self.path.startswith('/') or url.scheme or url.netloc or '\\' in self.path
                    or len(self.path) > 4096 or len(self.headers.get_all('Content-Length', [])) > 1
                    or self.headers.get('Transfer-Encoding') or length < 0 or length > (1700000 if self.command == 'POST' and (
                        self.path == '/registration/laboratory' or
                        re.fullmatch(r'/laboratory/[0-9A-Za-z]{26}/lis-demo\?docs=1', self.path)) else 32768)):
                return self.stop(400)
            if (self.headers.get_all('Host') != [HOST]
                    or any(h.lower().startswith(('forwarded', 'x-forwarded-', 'x-real-ip')) for h in self.headers)
                    or self.headers.get('Sec-Fetch-Site') == 'cross-site'
                    or (self.command == 'POST' and self.headers.get('Origin') != 'http://' + HOST
                        and not (self.headers.get('Sec-Fetch-Site') == 'same-origin'
                                 and self.headers.get('Origin') in ('null', None)))):
                return self.stop(403)
            if self.path == '/android/pair' and self.command == 'POST' and not length:
                key = mobile.pair(self.headers.get('X-Pair',''))
                return self.mobile_reply({'key':key}) if key else self.stop(403)
            device = self.headers.get('X-LI-Device','')
            native = bool(device) and mobile.valid(device)
            if self.path == '/android/push' and self.command == 'POST' and native and not length:
                return self.mobile_reply({'enabled':mobile.register(device,self.headers.get('X-Push',''))})
            if self.path == '/android/watch' and self.command == 'GET' and native:
                return self.mobile_reply({'version':mobile.watch(device,self.headers.get('X-Version','-1'))})
            if device and (not native or self.path != '/patient'):
                return self.stop(403)
            cookies = [c.strip() for c in self.headers.get('Cookie', '').split(';') if c.strip()]
            keys = [c for c in cookies if c.startswith('li_local_gate=')]
            if not native and (len(keys) != 1 or not keys[0].isascii() or not compare_digest(keys[0], 'li_local_gate=' + gate)):
                return self.stop(403)
            headers = {k: v for k, v in self.headers.items() if k.lower() in SAFE}
            if native:
                headers['accept'] = 'application/vnd.li.android+json'
                headers['x-li-native'] = '1'
                headers['x-li-binding'] = hashlib.sha256(device.encode()).hexdigest()
            headers['Host'] = HOST
            headers['Cookie'] = '; '.join(c for c in cookies if c not in keys)
            upstream = HTTPConnection('127.0.0.1', port, timeout=20)
            try:
                body = self.rfile.read(length)
                if len(body) != length:
                    return self.stop(400)
                upstream.request(self.command, self.path, body=body, headers=headers)
                res = upstream.getresponse()
                data = res.read(4 * 1024 * 1024 + 1)
                if len(data) > 4 * 1024 * 1024:
                    return self.stop(502)
                if res.status < 400:
                    mobile.response(device,res.getheader('X-LI-Channel'),res.getheader('X-LI-Changed'))
                self.send_response(res.status)
                for k, v in res.getheaders():
                    if k.lower() == 'x-li-term-end' and v.isascii() and v.isdecimal() and len(v) <= 12:
                        self.send_header(k, v)
                    if k.lower() == 'x-li-term-soon' and v in ('0', '1'):
                        self.send_header(k, v)
                    if k.lower() not in HOP and not k.lower().startswith('x-li-'):
                        self.send_header(k, v)
                self.send_header('Content-Length', str(len(data)))
                try:
                    self.end_headers()
                    self.wfile.write(data)
                except (BrokenPipeError, ConnectionResetError):
                    # Navigation can cancel a response. Never send a second status.
                    self.close_connection = True
            except (OSError, HTTPException):
                self.stop(502)
            finally:
                upstream.close()

        do_GET = do_POST = forward
    server = ThreadingHTTPServer(address, LocalApp)
    server.mobile = mobile
    server.errors = {str(i):0 for i in (400,401,403,404,409,419,422,429,500,502,503)}
    server.errors['other'] = 0
    return server
