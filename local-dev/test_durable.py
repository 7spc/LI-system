"""No real credentials or live volume access. Use a synthetic file layout."""
from pathlib import Path
import tempfile
import unittest
import durable


class LocalState(unittest.TestCase):
    def test_restart_lock_and_mailbox(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            with durable.locked(root) as (home, existing):
                self.assertFalse(existing)
                with self.assertRaises(RuntimeError):
                    with durable.locked(root):
                        self.fail()
                (home/'pg').mkdir()
                (home/'pg'/'PG_VERSION').write_text('17')
                durable.store(home/'instance.json', {'schema':13,'marker':'same-instance'})
                durable.store(home/'inbox.json', {'messages':{}})
                home.rename(root/'live')
            for i in range(3):
                with durable.locked(root) as (home, existing):
                    self.assertTrue(existing)
                    self.assertEqual(durable.read(home/'instance.json')['marker'],'same-instance')
                    self.assertEqual(len(durable.read(home/'inbox.json')['messages']),i)
                    durable.store(home/'inbox.json',{'messages':list(range(i+1))})
                    self.assertEqual((home/'inbox.json').stat().st_mode & 0o777,0o600)
            with tempfile.TemporaryDirectory() as temp:
                with durable.locked(Path(temp)/'scratch') as (_, exists):
                    self.assertFalse(exists)
            self.assertEqual(len(durable.read(root/'live'/'inbox.json')['messages']),3)

    def test_incomplete_state_refused(self):
        with tempfile.TemporaryDirectory() as temp:
            root=Path(temp)
            (root/'live').mkdir()
            with self.assertRaises(RuntimeError):
                with durable.locked(root):
                    self.fail()


if __name__ == '__main__':
    unittest.main()
