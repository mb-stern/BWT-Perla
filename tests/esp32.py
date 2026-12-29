"""ESPHome API contract + simulated active Bluetooth proxy. No physical radio."""
import asyncio
import os
import sys
import unittest
from pathlib import Path
from types import SimpleNamespace as Obj
from unittest.mock import patch, create_autospec, AsyncMock
from aioesphomeapi import APIClient
from aioesphomeapi.model import BluetoothProxyFeature, BluetoothLEAdvertisement

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "libs" / "raspberrypi"))
import perla

ADDRESS = "aa:bb:cc:dd:ee:ff"
NUM = int(ADDRESS.replace(":", ""), 16)
E3 = bytes.fromhex("0852000002030206bc0734001202155400000000")
PACKET = bytes.fromhex("0000000a0001000f000000000000000200090000")


class Proxy(unittest.IsolatedAsyncioTestCase):
    def setUp(self):
        self.api = api = create_autospec(APIClient, instance=True)
        api.device_info.return_value = Obj(bluetooth_proxy_feature_flags=6)
        adv = BluetoothLEAdvertisement(address=NUM, address_type=1, rssi=-51, name="BWT Casa",
                                       service_uuids=[], service_data={}, manufacturer_data={})
        api.subscribe_bluetooth_le_advertisements.side_effect = lambda cb: (cb(adv), lambda: None)[1]

        async def connect(address, callback, **kwargs):
            self.assertEqual(address, NUM)
            self.assertEqual(kwargs["address_type"], 1)
            callback(True, 23, 0)
            return lambda: None

        api.bluetooth_device_connect.side_effect = connect
        chars = [Obj(handle=i, uuid=perla.uuid(i), properties=prop)
                 for i, prop in enumerate([0, 16, 8, 2, 2]) if i]
        api.bluetooth_gatt_get_services.return_value = Obj(
            services=[Obj(uuid=perla.uuid(0), characteristics=chars)])
        api.bluetooth_gatt_read.return_value = bytearray(E3)
        self.stop = AsyncMock()

        async def listen(address, handle, callback):
            self.callback = callback
            return self.stop, lambda: None

        async def send(address, handle, cmd, response):
            self.assertEqual((address, handle, cmd.hex(), response), (NUM, 2, "02f20512001400", True))
            self.callback(1, bytearray(PACKET))

        api.bluetooth_gatt_start_notify.side_effect = listen
        api.bluetooth_gatt_write.side_effect = send
        self.enterContext(patch.dict(os.environ, BWT_ESP_HOST="test", BWT_ESP_KEY="test"))
        self.enterContext(patch("aioesphomeapi.APIClient", return_value=api))

    async def test_scan(self):
        with patch("perla.asyncio.sleep", new=AsyncMock()):
            result = await perla.proxy_radio()
        self.assertEqual(result["devices"][ADDRESS]["rssi"], -51)
        self.api.bluetooth_device_connect.assert_not_called()
        self.api.disconnect.assert_awaited_once()

    async def test_read(self):
        data = await perla.proxy_radio(ADDRESS)
        self.assertEqual(sum(data["words"]), 37)
        self.assertEqual(data["status"], E3.hex())
        self.stop.assert_awaited_once()
        self.api.bluetooth_device_disconnect.assert_awaited_once()
        self.api.disconnect.assert_awaited_once()

    async def test_rejected(self):
        self.api.bluetooth_gatt_read.return_value = bytes(20)
        with self.assertRaisesRegex(ValueError, "E2"):
            await perla.proxy_radio(ADDRESS)
        self.api.bluetooth_gatt_write.assert_not_called()
        self.stop.assert_awaited_once()
        self.api.bluetooth_device_disconnect.assert_awaited_once()

    async def test_passive(self):
        self.api.device_info.return_value = Obj(bluetooth_proxy_feature_flags=BluetoothProxyFeature.PASSIVE_SCAN)
        with self.assertRaisesRegex(ValueError, "active"):
            await perla.proxy_radio(ADDRESS)
        self.api.bluetooth_device_connect.assert_not_called()
        self.api.disconnect.assert_awaited_once()


if __name__ == "__main__":
    unittest.main()
