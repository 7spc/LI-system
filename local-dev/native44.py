"""Synthetic API checks for a running disposable --check-intake instance only."""
from http.client import HTTPConnection
from http.cookies import SimpleCookie
from urllib.parse import urlencode
import json
import time
import secrets
from mobile import pair_code


def check(seed):
    cookies = SimpleCookie()
    device = ''
    def call(path, form=None, headers=None, status=200):
        conn = HTTPConnection('127.0.0.1',8090,timeout=8)
        fields = {'Origin':'http://127.0.0.1:8090','Cookie':'; '.join(k+'='+v.value for k,v in cookies.items()),
                  'Content-Type':'application/x-www-form-urlencoded'}
        if device:
            fields['X-LI-Device']=device
        conn.request('GET' if form is None else 'POST',path,None if form is None else urlencode(form),fields | (headers or {}))
        r=conn.getresponse()
        for name,value in r.getheaders():
            if name.lower()=='set-cookie':
                cookies.load(value)
        raw=r.read()
        conn.close()
        if r.status!=status:
            raise RuntimeError(path+' unexpected status '+str(r.status))
        if status==200:
            return json.loads(raw)
    pair={'X-Pair':pair_code(seed,int(time.time()//120))}
    device=call('/android/pair',{},pair)['key']
    call('/android/pair',{},pair,403)
    profile=call('/patient')
    call('/patient',dict(action='signup',_token=profile['csrf'],name='Mobile Fixture',phone='07700000127',
                         birth='2001-01-01',agree='1',password=secrets.token_hex(16)),status=303)
    profile=call('/patient')
    assert profile['profile']['full_name']=='Mobile Fixture'
    call('/patient',headers={'X-LI-Device':'invalid'},status=403)
    for revision,value,expected in [(0,'first','first'),(0,'stale','first'),(1,None,None)]:
        form=dict(action='saveHealth' if value else 'clearHealth',revision=revision,_token=profile['csrf'])
        if value:
            form['contact']=value
        call('/patient',form,status=303)
        profile=call('/patient')
        assert profile['health'].get('contact')==expected
    print('PASS 11 Android HTTP pairing, replay denial, device gate, signup, health revision and clear')
