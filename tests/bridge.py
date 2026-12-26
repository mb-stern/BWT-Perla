"""Offline tests. Optional PHP_BIN runs the Symcon stub against a real loopback HTTP server."""
import asyncio
import os
from pathlib import Path
import struct
import subprocess
import sys
import threading
import types
import unittest
from unittest.mock import AsyncMock, patch
from urllib import request, error

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "dietpi"))
import perla

ADDRESS = "aa:bb:cc:dd:ee:ff"
STATUS = bytes.fromhex("0852000002030206bc0734001202155400000000")
PACKET = bytes.fromhex("0000000a0001000f000000000000000200090000")
DEVICE = types.SimpleNamespace(address=ADDRESS, name="BWT Casa")
ADV = types.SimpleNamespace(local_name="BWT Casa", rssi=-51)


class Scanner:
    async def discover(**kwargs):
        return {ADDRESS: (DEVICE, ADV)}

    async def find_device_by_filter(match, **kwargs):
        return DEVICE if match(DEVICE, ADV) else None


class Client:
    calls = []
    packet = PACKET

    def __init__(self, *args, **kwargs):
        self.services = self
        self.is_connected = True
        self.stopped = False

    async def __aenter__(self):
        return self

    async def __aexit__(self, *args):
        assert self.stopped
        self.is_connected = False

    def get_characteristic(self, key):
        if not key.startswith("d973"):
            return None
        return types.SimpleNamespace(service_uuid=perla.uuid(0), properties=["read", "write", "notify"])

    async def read_gatt_char(self, key):
        return STATUS

    async def start_notify(self, key, callback):
        assert key == perla.uuid(1)
        self.callback = callback

    async def stop_notify(self, key):
        self.stopped = True

    async def write_gatt_char(self, key, cmd, response):
        assert key == perla.uuid(2) and response
        self.calls.append(cmd.hex())
        _, offset, length, delay = struct.unpack("<BHHH", cmd)
        assert delay == 20
        for n in range((length+17)//18):
            if offset == 1522 and length == 18:
                self.callback(None, self.packet)
            else:
                self.callback(None, struct.pack("<H", n) + bytes(18))


sys.modules["bleak"] = types.SimpleNamespace(BleakClient=Client, BleakScanner=Scanner)


class Bridge(unittest.TestCase):
    def setUp(self):
        Client.calls.clear()
        Client.packet = PACKET

    def test_status(self):
        first = asyncio.run(perla.radio(ADDRESS))
        self.assertEqual(first["start"], 761)
        self.assertEqual(sum(first["words"]), 37)
        self.assertEqual(asyncio.run(perla.radio(ADDRESS, 770))["words"], [])
        self.assertEqual(Client.calls, ["02f20512001400"])
        self.assertEqual(len(asyncio.run(perla.radio(ADDRESS, 768))["words"]), 2)
        self.assertEqual(Client.calls[-1], "02000604001400")

    def test_bootstrap(self):
        async def run():
            depth, head = 0, None
            for i in range(7):
                batch = await perla.radio(ADDRESS, head, depth)
                head = 770
                depth += len(batch["words"]) + len(batch["older"])
                self.assertEqual(batch["first"], (head-depth) % 2880)
                self.assertEqual(depth, min(450*(i+1), 2880))
            before = len(Client.calls)
            await perla.radio(ADDRESS, head, depth)
            self.assertEqual(before, len(Client.calls))
        asyncio.run(run())

    def test_idle_and_retry(self):
        async def schedule():
            asyncio.get_running_loop().call_later(0.05, ready.set)

        ready = threading.Event()
        with perla.bluetooth_loop() as loop:
            asyncio.run_coroutine_threadsafe(schedule(), loop).result(2)
            self.assertTrue(ready.wait(2))
            mock = AsyncMock(side_effect=[BrokenPipeError(), {"devices": {}}, BrokenPipeError()])
            with patch.object(perla, "radio", mock):
                future = asyncio.run_coroutine_threadsafe(perla.execute(None, None), loop)
                self.assertEqual(future.result(3), {"devices": {}})
                with self.assertRaises(BrokenPipeError):
                    asyncio.run_coroutine_threadsafe(perla.execute(ADDRESS, 770), loop).result(2)
                self.assertEqual(mock.await_count, 3)

    def test_head_change_and_incremental(self):
        async def run():
            client = Client()
            q = asyncio.Queue()
            await client.start_notify(perla.uuid(1), lambda _, data: q.put_nowait(data))
            with self.assertRaisesRegex(ValueError, "Viertelstundenwechsel"):
                await perla.read_window(client, q, 769, 18, 768, 0)
            Client.calls.clear()
            result = await perla.read_window(client, q, 770, 18, 769, 2880)
            self.assertEqual(result["older"], [])
            self.assertEqual(Client.calls, ["02020602001400"])
            self.assertEqual(result["first"], 770)
        asyncio.run(run())

    def test_invalid(self):
        Client.packet = b"\x01" + PACKET[1:]
        with self.assertRaises(ValueError):
            asyncio.run(perla.radio(ADDRESS))

    def test_wrap(self):
        self.assertEqual(perla.window(2, 2879, True), (2879, 3, False))
        self.assertEqual(perla.window(200, 10, True), (191, 9, True))
        self.assertEqual(perla.window(2, None, False), (0, 2, True))

        async def read():
            client = Client()
            queue = asyncio.Queue()
            await client.start_notify(perla.uuid(1), lambda _, data: queue.put_nowait(data))
            await perla.quarters(client, queue, 2879, 3)
        asyncio.run(read())
        self.assertEqual(Client.calls, ["027e1602001400", "02000004001400"])

    @unittest.skipUnless(os.getenv("PHP_BIN"), "PHP_BIN not set")
    def test_http(self):
        with perla.bluetooth_loop() as loop, perla.HTTPServer(("127.0.0.1", 8765), perla.Handler) as server:
            server.auth = b"Bearer " + b"a" * 64
            server.loop = loop
            worker = threading.Thread(target=server.serve_forever, daemon=True)
            worker.start()
            try:
                with self.assertRaises(error.HTTPError) as e:
                    request.urlopen("http://127.0.0.1:8765/v1/read", data=b"", timeout=4)
                self.assertEqual(e.exception.code, 401)
                e.exception.close()
                with patch.object(perla, "proxy_radio", new=AsyncMock(side_effect=perla.radio)) as proxy:
                    subprocess.run([os.environ["PHP_BIN"], str(Path(__file__).with_name("pi.php")), "--mock-http"],
                                   check=True, timeout=15)
                    self.assertEqual(proxy.await_count, 2)
                    self.assertEqual(proxy.await_args.args, (ADDRESS, 770, 2880))
                self.assertEqual(Client.calls.count("02f20512001400"), 1)
                self.assertEqual(sum(bytes.fromhex(cmd)[3] + 256*bytes.fromhex(cmd)[4] for cmd in Client.calls), 5760)
            finally:
                server.shutdown()
                worker.join()


if __name__ == "__main__":
    unittest.main()
