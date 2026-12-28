"""Ephemeral USB pairing and patient-specific invalidation. No health data in alerts."""
import hmac
from cloud27 import enqueue, KEY
import secrets
import threading
import time


def pair_code(seed, window):
    raw = hmac.digest(seed.encode(), str(window).encode(), 'sha256')
    return str(int.from_bytes(raw[:8], 'big') % 10**10).zfill(10)


class Mobile:
    def __init__(self, seed):
        self.seed = seed
        self.lock = threading.Condition()
        self.devices = {}
        self.used = set()
        self.attempts = []

    def pair(self, code):
        with self.lock:
            now = time.time()
            self.attempts = [x for x in self.attempts if x > now - 60]
            if len(self.attempts) >= 8 or not self.seed or not code.isascii():
                return None
            self.attempts.append(now)
            n = int(now // 120)
            for window in (n, n-1):
                if window not in self.used and hmac.compare_digest(code, pair_code(self.seed, window)):
                    self.used.add(window)
                    key = secrets.token_urlsafe(32)
                    self.devices = {k:v for k,v in self.devices.items() if v['expires'] > now}
                    self.devices[key] = dict(expires=now+7200, channel='', version=0)
                    return key
        return None

    def valid(self, token):
        with self.lock:
            return self.devices.get(token, {}).get('expires', 0) > time.time()

    def register(self, device, token):
        with self.lock:
            if not KEY.is_file() or not self.valid(device) or self.devices[device]['channel'] in ('','signed-out'):
                return False
            if not (20 < len(token) < 3500 and token.isascii() and token.isprintable()):
                return False
            for entry in self.devices.values():
                if entry.get('push') == token:
                    entry.pop('push', None)
            self.devices[device]['push'] = token
            return True

    def response(self, token, channel, changed):
        with self.lock:
            if token in self.devices and channel is not None:
                if self.devices[token]['channel'] != channel:
                    self.devices[token].pop('push', None)
                self.devices[token]['channel'] = channel
                if channel == 'signed-out':
                    self.devices[token]['version'] = 0
            if changed:
                for device in self.devices.values():
                    if device['channel'] == changed:
                        device['version'] += 1
                        if device.get('push') and device['expires'] > time.time():
                            enqueue(self, device['push'], changed)
                self.lock.notify_all()

    def watch(self, token, last):
        with self.lock:
            item = self.devices.get(token)
            if not item:
                return -1
            self.lock.wait_for(lambda: token not in self.devices or str(item['version']) != last, timeout=22)
            return item['version'] if self.valid(token) else -1
