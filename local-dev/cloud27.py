"""Optional generic FCM alerts. Tokens expire with the in-memory USB pairing."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from threading import BoundedSemaphore
import logging
import re

KEY = Path('/run/secrets/fcm')
POOL = ThreadPoolExecutor(max_workers=2)
LIMIT = BoundedSemaphore(16)


def enqueue(mobile, token, channel):
    if not KEY.is_file() or not LIMIT.acquire(False):
        return
    POOL.submit(deliver, mobile, token, channel)


def deliver(mobile, token, channel):
    try:
        from google.oauth2.service_account import Credentials
        from google.auth.transport.requests import AuthorizedSession
        credentials = Credentials.from_service_account_file(str(KEY), scopes=[
            'https://www.googleapis.com/auth/firebase.messaging'])
        project = credentials.project_id
        if not project or not re.fullmatch('[a-z0-9-]+', project):
            return
        with AuthorizedSession(credentials) as client:
            with mobile.lock:
                valid = any(d.get('push') == token and d['channel'] == channel and mobile.valid(k)
                            for k, d in mobile.devices.items())
            if not valid:
                return
            response = client.post('https://fcm.googleapis.com/v1/projects/'+project+'/messages:send',
                json={'message': {'token': token, 'data': {'event':'refresh'},
                      'android': {'ttl':'60s','priority':'high','collapse_key':'li-update'}}},
                timeout=8, allow_redirects=False)
            if not response.ok:
                logging.warning('FCM delivery returned %s', response.status_code)
    except Exception:
        logging.warning('FCM delivery unavailable')
    finally:
        LIMIT.release()
