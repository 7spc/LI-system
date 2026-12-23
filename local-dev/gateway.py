"""Host-loopback entry for the disposable Docker and native laboratory.
Only the private inbox can issue the per-run HttpOnly access cookie. The
upstream PHP listener is private, and clients cannot choose its destination.
"""
from http.client import HTTPConnection, HTTPException
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from secrets import compare_digest
from urllib.parse import urlsplit

HOST = '127.0.0.1:8090'
SAFE = {'accept', 'accept-language', 'content-type', 'user-agent', 'x-csrf-token',
        'x-xsrf-token', 'x-requested-with', 'origin', 'sec-fetch-site', 'sec-fetch-mode'}
HOP = {'connection', 'transfer-encoding', 'content-length', 'date', 'server', 'keep-alive'}


def build_gateway(address, port, gate):
    class LocalApp(BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass

        def setup(self):
            super().setup()
            self.connection.settimeout(15)

        def stop(self, status):
            self.send_response(status)
            self.send_header('Cache-Control', 'no-store')
            self.send_header('Content-Type', 'text/plain; charset=utf-8')
            self.end_headers()
            self.wfile.write('افتح OPEN-INBOX.cmd أولاً، ثم افتح المشروع بنفس المتصفح.'.encode())

        def forward(self):
            try:
                length = int(self.headers.get('Content-Length', '0'))
                url = urlsplit(self.path)
            except ValueError:
                return self.stop(400)
            if (not self.path.startswith('/') or url.scheme or url.netloc or '\\' in self.path
                    or len(self.path) > 4096 or len(self.headers.get_all('Content-Length', [])) > 1
                    or self.headers.get('Transfer-Encoding') or length < 0 or length > (1700000 if self.command == 'POST' and self.path == '/registration/laboratory' else 32768)):
                return self.stop(400)
            if (self.headers.get_all('Host') != [HOST]
                    or any(h.lower().startswith(('forwarded', 'x-forwarded-', 'x-real-ip')) for h in self.headers)
                    or self.headers.get('Sec-Fetch-Site') == 'cross-site'
                    or (self.command == 'POST' and self.headers.get('Origin') != 'http://' + HOST
                        and not (self.headers.get('Sec-Fetch-Site') == 'same-origin'
                                 and self.headers.get('Origin') in ('null', None)))):
                return self.stop(403)
            cookies = [c.strip() for c in self.headers.get('Cookie', '').split(';') if c.strip()]
            keys = [c for c in cookies if c.startswith('li_local_gate=')]
            if len(keys) != 1 or not keys[0].isascii() or not compare_digest(keys[0], 'li_local_gate=' + gate):
                return self.stop(403)
            headers = {k: v for k, v in self.headers.items() if k.lower() in SAFE}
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
                self.send_response(res.status)
                for k, v in res.getheaders():
                    if k.lower() not in HOP:
                        self.send_header(k, v)
                self.send_header('Content-Length', str(len(data)))
                self.end_headers()
                self.wfile.write(data)
            except (OSError, HTTPException):
                self.stop(502)
            finally:
                upstream.close()

        do_GET = do_POST = forward
    return ThreadingHTTPServer(address, LocalApp)
