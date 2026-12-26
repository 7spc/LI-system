"""Ephemeral USB pairing and patient-specific invalidation. No health data in alerts."""
import hmac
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

    def response(self, token, channel, changed):
        with self.lock:
            if token in self.devices and channel is not None:
                self.devices[token]['channel'] = channel
                if channel == 'signed-out':
                    self.devices[token]['version'] = 0
            if changed:
                for device in self.devices.values():
                    if device['channel'] == changed:
                        device['version'] += 1
                self.lock.notify_all()

    def watch(self, token, last):
        with self.lock:
            item = self.devices.get(token)
            if not item:
                return -1
            self.lock.wait_for(lambda: str(item['version']) != last, timeout=22)
            return item['version']
