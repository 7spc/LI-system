"""The self-contained Stage 5 browser rehearsal. Never a production app."""
from html import escape
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path
import hmac
import json
import os
import secrets
import shutil
import subprocess
import sys
from urllib.parse import parse_qs

TIERS = {"gold": "الذهبية", "silver": "الفضية"}
TERMS = {"monthly": "شهري", "yearly": "سنوي"}
TOKEN = secrets.token_hex(32)
HERE = Path(__file__).resolve().parent


def sql(statement, **values):
    db_port = os.environ["STAGE5_PREVIEW_DB_PORT"]
    args = [
        shutil.which("psql") or "psql", "-XqAt", "-h", "127.0.0.1", "-p", db_port,
        "-U", "stage5_fixture_runner", "-d", "li_stage5_activation_test", "-v", "ON_ERROR_STOP=1",
    ]
    for key, value in values.items():
        args.extend(["-v", f"{key}={value}"])
    return subprocess.run(args, input=statement, text=True, capture_output=True, check=True, timeout=6).stdout.strip()


def state():
    raw = sql("""
SELECT json_build_object('tier', a.tier, 'term', a.term, 'starts', t.effective_at)
FROM stage5_fixture.approvals a
LEFT JOIN stage5_fixture.terms t ON t.approval_id = a.id
WHERE a.id = 'case-browser';""")
    return json.loads(raw) if raw else {}


def approve(tier, term):
    sql("""
INSERT INTO stage5_fixture.approvals (id, tier, revision, term, approved_at)
VALUES ('case-browser', :'tier', 1, :'term', clock_timestamp())
ON CONFLICT (id) DO NOTHING;""", tier=tier, term=term)


def activate():
    return sql("""
BEGIN;
INSERT INTO stage5_fixture.setup_evidence (approval_id, password_ready, mfa_ready)
VALUES ('case-browser', true, true) ON CONFLICT (approval_id) DO NOTHING;
SELECT stage5_fixture.activate('case-browser');
COMMIT;""")


def render(model):
    starts = model.get("starts")
    label = "نشط (محاكاة)" if starts else "مقبول بانتظار التفعيل" if model else "بانتظار المراجعة"
    token = f'<input type="hidden" name="token" value="{TOKEN}">'
    if model:
        action = f"""<form method="post" action="/activate">{token}
<fieldset><legend>محاكاة إعداد حساب المدير</legend>
<label class="check"><input name="password" type="checkbox" value="yes" required> اكتمل إعداد كلمة المرور</label>
<label class="check"><input name="mfa" type="checkbox" value="yes" required> اكتمل التحقق بخطوتين</label>
</fieldset><button class="primary">{"إعادة محاولة التفعيل" if starts else "محاكاة التفعيل"}</button></form>"""
    else:
        action = f"""<form method="post" action="/approve">{token}
<fieldset><legend>١. مراجعة الأهلية</legend>
<label class="check"><input name="licence" type="checkbox" value="yes" required> تم التحقق من إجازة المختبر</label>
<label class="check"><input name="authority" type="checkbox" value="yes" required> تم التحقق من صفة مقدّم الطلب</label>
</fieldset><fieldset><legend>٢. الباقة والمدة</legend>
<label for="tier">الباقة المقترحة</label>
<select id="tier" name="tier" required><option value="">اختر الباقة</option>
<option value="silver">الفضية (تجريبية)</option><option value="gold">الذهبية (تجريبية)</option></select>
<div class="segments"><label><input type="radio" name="term" value="monthly" required> شهري</label>
<label><input type="radio" name="term" value="yearly" required> سنوي</label></div></fieldset>
<button class="primary">حفظ الموافقة التجريبية</button></form>"""
    return f"""<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>LI-System | معاينة الاشتراك المحفوظ</title>
<link rel="stylesheet" href="/preview.css"></head><body><a class="skip" href="#main">تخطّ للمحتوى</a>
<header class="top"><div class="wrap bar"><strong dir="ltr">LI-System</strong><span class="badge">تجربة معزولة</span></div></header>
<main id="main" class="wrap"><header class="intro"><p class="eyebrow">طلبات التسجيل / الموافقات</p>
<h1>اختيار اشتراك المختبر</h1><p class="muted">بيانات اصطناعية محفوظة في قاعدة الاختبار فقط. لا دفع ولا حسابات حقيقية.</p></header>
<div class="layout"><section class="panel"><header class="card-head"><div>
<h2>مختبر جلولاء التجريبي</h2><p class="muted">ديالى / جلولاء / السعدية</p></div><bdi class="ref">DEMO-002</bdi></header>{action}</section>
<aside class="panel summary"><h2>ملخّص القرار</h2><p class="state" id="state">{label}</p>
<dl><div><dt>الباقة</dt><dd id="tier-value">{escape(TIERS.get(model.get("tier"), "ما مختارة"))}</dd></div>
<div><dt>المدة</dt><dd id="term-value">{escape(TERMS.get(model.get("term"), "ما مختارة"))}</dd></div>
<div><dt>بداية الاشتراك (UTC)</dt><dd id="starts"><bdi>{escape(starts or "ما بدأ")}</bdi></dd></div></dl>
<p class="note">الموافقة ما تبدأ مدة الاشتراك. البداية تثبت بس عند نجاح محاكاة التفعيل بعد إعداد كلمة المرور والتحقق بخطوتين.</p></aside>
</div></main></body></html>"""


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *_):
        # Do not record form data, tokens or database output.
        pass

    def guarded(self):
        return self.client_address[0] == "127.0.0.1" and self.headers.get("Host") == self.server.host

    def send(self, code, body="", kind="text/plain; charset=utf-8", location=None):
        data = body.encode()
        self.send_response(code)
        self.send_header("Content-Type", kind)
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.send_header("X-Content-Type-Options", "nosniff")
        self.send_header("Referrer-Policy", "same-origin")
        self.send_header("Content-Security-Policy", "default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'")
        if location:
            self.send_header("Location", location)
        self.end_headers()
        if data:
            self.wfile.write(data)

    def do_GET(self):
        if not self.guarded():
            return self.send(403)
        if self.path == "/preview.css":
            return self.send(200, (HERE / "preview.css").read_text(), "text/css; charset=utf-8")
        if self.path != "/":
            return self.send(404)
        try:
            return self.send(200, render(state()), "text/html; charset=utf-8")
        except (subprocess.SubprocessError, OSError):
            return self.send(503, "المعاينة غير متاحة.")

    def do_POST(self):
        if not self.guarded() or self.headers.get("Origin") != "http://" + self.server.host:
            return self.send(403)
        if self.path not in ("/approve", "/activate"):
            return self.send(404)
        try:
            size = int(self.headers.get("Content-Length", "0"))
            if not 0 < size <= 2048 or self.headers.get_content_type() != "application/x-www-form-urlencoded":
                return self.send(422)
            self.connection.settimeout(3)
            fields = parse_qs(self.rfile.read(size).decode("ascii"), strict_parsing=True, max_num_fields=8)
            if any(len(v) != 1 for v in fields.values()):
                return self.send(422)
            form = {k: v[0] for k, v in fields.items()}
        except (TimeoutError, ValueError):
            return self.send(422)
        supplied_token = form.pop("token", "")
        if not supplied_token.isascii() or not hmac.compare_digest(supplied_token, TOKEN):
            return self.send(403)

        try:
            if self.path == "/approve":
                if set(form) != {"tier", "term", "licence", "authority"} or form["tier"] not in TIERS \
                    or form["term"] not in TERMS or form["licence"] != "yes" or form["authority"] != "yes":
                    return self.send(422, "كمّل التحقق واختر الباقة والمدة.")
                approve(form["tier"], form["term"])
            else:
                if form != {"password": "yes", "mfa": "yes"} or not state():
                    return self.send(422, "التفعيل يحتاج موافقة وإعداد كلمة المرور والتحقق بخطوتين.")
                if not activate():
                    return self.send(503, "التفعيل التجريبي غير متاح.")
            return self.send(303, location="/")
        except (subprocess.SubprocessError, OSError):
            return self.send(503, "المعاينة غير متاحة.")


if __name__ == "__main__":
    db_port = int(os.environ["STAGE5_PREVIEW_DB_PORT"])
    port = int(sys.argv[1])
    if not (49152 <= db_port <= 65535 and 49152 <= port <= 65535 and db_port != port):
        raise SystemExit("Expected isolated loopback ports")
    if sql("""SELECT current_database() || ':' || current_user || ':' ||
        current_setting('application_name') || ':' || host(inet_server_addr());""") \
        != "li_stage5_activation_test:stage5_fixture_runner:li-stage5-synthetic:127.0.0.1":
        raise SystemExit("Expected dedicated synthetic fixture")
    http = HTTPServer(("127.0.0.1", port), Handler)
    http.host = f"127.0.0.1:{port}"
    http.serve_forever()
