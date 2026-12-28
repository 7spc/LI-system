"""Docker operator only. Fixed commands via an owner-only Unix socket."""
import hashlib
import json
import re
import secrets
import shutil
import socket
import socketserver
import subprocess
import sys
import threading
import time
from pathlib import Path

PATH = Path('/tmp/li-operator43.sock')


def uid():
    n = (int(time.time()*1000) << 80) | secrets.randbits(80)
    return ''.join('0123456789ABCDEFGHJKMNPQRSTVWXYZ'[(n >> i) & 31] for i in range(125,-1,-5))


def commands(gateway, inbox, php, cli, env, runtime, home):
    mobile = gateway.mobile

    def query(sql):
        return subprocess.run(cli, input=sql, env=env, capture_output=True, text=True,
                              check=True, timeout=5).stdout.strip()

    def alive(port):
        try:
            with socket.create_connection(('127.0.0.1',port),timeout=1):
                return True
        except OSError:
            return False

    def action(command):
        if command=='ping':
            return 'ok' if php.poll() is None and alive(8090) and alive(8091) and query('SELECT 1')=='1' else 'down'
        if not re.fullmatch(r'status|(?:device|session) (?:all|[a-f0-9]{16})',command):
            return 'Invalid request'
        now = int(time.time())
        handle = "left(encode(sha256(convert_to(id,'UTF8')),'hex'),16)"
        if command != 'status':
            kind, key = command.split()
            event = 'local.revoke.' + kind + ('.all' if key=='all' else '.one')
            audit = f"INSERT INTO public.audit_events(id,event) VALUES ('{uid()}','{event}');"
            if kind == 'session':
                condition = 'true' if key=='all' else f"{handle}='{key}'"
                return query(f"BEGIN; SET LOCAL lock_timeout='2s'; WITH gone AS (DELETE FROM public.sessions WHERE {condition} RETURNING 1) SELECT count(*) FROM gone; {audit} COMMIT;")
            with mobile.lock:
                keys = [k for k in mobile.devices if key=='all' or tag(k)==key]
                query(audit)
                for k in keys:
                    del mobile.devices[k]
                mobile.lock.notify_all()
                return str(len(keys))
        with mobile.lock:
            devices = {tag(k):int(v['expires']-now) for k,v in mobile.devices.items() if v['expires']>now}
        rows = query(f"SELECT {handle}, {now}-last_activity FROM public.sessions WHERE last_activity>{now-1800} ORDER BY last_activity DESC LIMIT 100")
        audit = query("""SELECT to_char(created_at,'MM-DD HH24:MI'),event FROM public.audit_events
                         WHERE event ~ '^[a-zA-Z0-9_.-]+$' ORDER BY created_at DESC,id DESC LIMIT 15""")
        guard = list(cli)
        guard[guard.index('fixture_admin')] = 'li_app'
        boundary = subprocess.run([*guard,'-f',str(Path(__file__).resolve().parents[1]/'scripts/database/lis_runtime_boundary.sql')],
                                  env=runtime, capture_output=True, timeout=6).returncode==0
        return json.dumps(dict(database=True,php=php.poll() is None,gateway=alive(8090),
                               inbox=alive(8091), isolation=boundary,freeMB=shutil.disk_usage(home).free//1048576,
                               errors=dict(gateway.errors),devices=devices,sessions=rows,audit=audit))

    def tag(key):
        return hashlib.sha256(key.encode()).hexdigest()[:16]

    return action


def start(*args):
    action = commands(*args)

    class Handler(socketserver.StreamRequestHandler):
        def handle(self):
            self.request.settimeout(3)
            try:
                result = action(self.rfile.readline(64).decode('ascii').strip())
            except Exception:
                result = 'Unavailable'
            self.wfile.write(result.encode())

    PATH.unlink(missing_ok=True)
    server = socketserver.UnixStreamServer(str(PATH),Handler)
    PATH.chmod(0o600)
    threading.Thread(target=server.serve_forever,daemon=True).start()
    return server


def request(command):
    with socket.socket(socket.AF_UNIX) as conn:
        conn.settimeout(20)
        conn.connect(str(PATH))
        conn.sendall((command+'\n').encode())
        result = conn.makefile('rb').read().decode()
        if result=='Unavailable':
            raise OSError()
        return result


def console():
    ar = '--en' not in sys.argv
    def tr(a,b):
        return a if ar else b
    while True:
        data = json.loads(request('status'))
        print('\nLI SYSTEM   /   V43     LOCAL     UTC')
        for k,a in zip(('database','php','gateway','inbox','isolation'),('قاعدة البيانات','خادم التطبيق','البوابة','البريد المحلي','قيود عزل المختبرات')):
            print(tr(a,k), 'OK' if data[k] else 'FAIL')
        print(tr('المساحة الحرة','Free space'),data['freeMB'],'MB')
        print(tr('أخطاء HTTP منذ التشغيل','HTTP errors since start'),data['errors'])
        print(tr('آخر العمليات','Recent events'), '\n'+data['audit'])
        print(tr('الجلسات الأخيرة | ثواني الخمول','Recent sessions | idle seconds'),'\n'+data['sessions'])
        print(tr('أجهزة أندرويد | ثواني متبقية','Android devices | remaining seconds'),data['devices'])
        if '--health' in sys.argv:
            return
        op=input(tr('1 تحديث   2 إنهاء جلسة   3 فصل جهاز   0 خروج > ','1 Refresh   2 End session   3 Disconnect device   0 Exit > '))
        if op=='0':
            return
        if op not in ('2','3'):
            continue
        key=input(tr('المعرف أو all للكل > ','Handle or all > ')).strip()
        if not re.fullmatch('all|[a-f0-9]{16}',key):
            continue
        if input(tr('اكتب YES للتأكيد > ','Type YES to confirm > '))=='YES':
            print(tr('عدد السجلات المنتهية','Revoked'),request(('session ' if op=='2' else 'device ')+key))


if __name__=='__main__':
    try:
        if '--ping' in sys.argv:
            sys.exit(0 if request('ping')=='ok' else 1)
        console()
    except (OSError,ValueError,EOFError):
        sys.exit('Operator or database unavailable / تعذر الاتصال بالخدمة أو قاعدة البيانات')
