"""Loopback MQTT 3.1.1 test with real Paho and a simulated BLE packet."""
import asyncio
import sys
from types import SimpleNamespace
from unittest.mock import patch
from ruuvi_test import FRAME
import ruuvi


async def test():
    received = {}
    done = asyncio.Event()
    tag = "11:22:33:44:55:66"

    class Scanner:
        def __init__(self, callback):
            self.callback = callback

        async def __aenter__(self):
            self.callback(SimpleNamespace(address=tag),
                          SimpleNamespace(manufacturer_data={0x0499: FRAME}, rssi=-65))

        async def __aexit__(self, *args):
            pass

    async def broker(reader, writer):
        try:
            while True:
                header, length = await reader.readexactly(2)
                assert length < 128
                packet = await reader.readexactly(length)
                if header == 0x10:
                    writer.write(bytes.fromhex("20020000"))
                elif header == 0x32:
                    end = 2 + int.from_bytes(packet[:2], "big")
                    topic = packet[2:end].decode()
                    received[topic] = packet[end+2:].decode()
                    writer.write(bytes.fromhex("4002") + packet[end:end+2])
                    if len(received) == 4:
                        done.set()
                elif header == 0xE0:
                    return
                else:
                    raise AssertionError(header)
                await writer.drain()
        except asyncio.IncompleteReadError:
            pass
        finally:
            writer.close()

    server = await asyncio.start_server(broker, "127.0.0.1", 0)
    async with server, asyncio.TaskGroup() as group:
        with patch.dict(sys.modules, bleak=SimpleNamespace(BleakScanner=Scanner)):
            task = group.create_task(ruuvi.run(dict(host="127.0.0.1", tag=tag,
                                                    port=server.sockets[0].getsockname()[1])))
            try:
                await asyncio.wait_for(done.wait(), 10)
                await asyncio.sleep(0.1)
                assert received == {"ruuvi/gefrierschrank/" + k: v for k, v in
                                    dict(gueltig="1", temperatur="24.3", batterie_mv="2977", rssi="-65").items()}
            finally:
                task.cancel()
    assert received[ruuvi.TOPIC + "gueltig"] == "0"
    print("Ruuvi MQTT OK")


if __name__ == "__main__":
    asyncio.run(test())
