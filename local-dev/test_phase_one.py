import json
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest
import durable
from snapshot import clone

ROOT = Path(__file__).resolve().parents[1]


class PhaseOne(unittest.TestCase):
    def test_inbox_boundary(self):
        import inbox
        from http.client import HTTPConnection
        from threading import Thread
        from secrets import token_urlsafe
        key = token_urlsafe(32)
        fetch = lambda: (200, {'items':[]})
        with inbox.build_server(('127.0.0.1',0),key,token_urlsafe(32),fetch,fetch,fetch,fetch,recovery=fetch) as server:
            worker = Thread(target=server.serve_forever,daemon=True)
            worker.start()
            try:
                for origin, auth, expected in [(inbox.INBOX,'',403),('https://invalid.test',key,403),(inbox.INBOX,key,200)]:
                    connection = HTTPConnection(*server.server_address,timeout=3)
                    connection.request('POST','/api/recovery',b'',{'Origin':origin,'Host':inbox.HOST,'X-LI-Local-Owner':auth})
                    response = connection.getresponse()
                    self.assertEqual(response.status,expected)
                    self.assertEqual(response.getheader('Cache-Control'),'no-store')
                    response.read()
                    connection.close()
            finally:
                server.shutdown()
                worker.join(3)

    def test_catalog(self):
        tree = json.loads((ROOT/'backend/resources/iraq.json').read_text())
        audit = json.loads((ROOT/'docs/architecture/registration-census.json').read_text())
        self.assertEqual(len(tree),19)
        self.assertEqual(len({r[0] for r in audit['rows']}),181)
        self.assertEqual(sum(r[3] for r in audit['rows']),46118793)
        self.assertEqual(len({r[2] for r in audit['parentMatches']}),130)
        labels = [name for districts in tree.values() for group in districts.values() for name in group]
        self.assertEqual(len(labels),440)
        self.assertCountEqual(labels,[r[4] for r in audit['rows']])
        self.assertIn('الوفاء',tree['الأنبار']['الرمادي'])
        self.assertNotIn('حلبجة',tree['السليمانية'])
        self.assertIn('سيروان',tree['حلبجة']['حلبجة'])
        self.assertIn('خورمال',tree['حلبجة'])
        for districts in tree.values():
            for names in districts.values():
                self.assertEqual(len(names),len(set(names)))

    def test_cold_copy_restore(self):
        with TemporaryDirectory() as folder:
            source, backup, restored = [Path(folder)/p for p in ('original','backup','restore')]
            with durable.locked(source) as (pending, exists):
                (pending/'pg').mkdir()
                (pending/'pg/PG_VERSION').write_text('17')
                durable.store(pending/'instance.json',{'schema':13})
                durable.store(pending/'inbox.json',{'messages':['test']})
                pending.rename(source/'live')
                with self.assertRaises(BlockingIOError):
                    clone(source,backup)
            clone(source,backup)
            with self.assertRaises(RuntimeError):
                clone(source,backup)
            clone(backup,restored,restore=True)
            self.assertTrue((restored/'live/restored43').exists())
            durable.store(backup/'live/inbox.json',{'messages':[]})
            with self.assertRaisesRegex(RuntimeError,'integrity mismatch'):
                clone(backup,Path(folder)/'bad',restore=True)
            self.assertFalse((Path(folder)/'bad/live').exists())
            self.assertEqual(durable.read(restored/'live/inbox.json'),{'messages':['test']})
            self.assertEqual((source/'live/pg/PG_VERSION').read_text(),'17')


if __name__ == '__main__':
    unittest.main()
