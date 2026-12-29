"""Lokale HTTP-Brücke für IP-Symcon, Python 3.11+, BlueZ und Bleak."""
import asyncio
import hmac
import json
import os
import re
import struct
import traceback
import threading
from contextlib import contextmanager
from http.server import BaseHTTPRequestHandler, HTTPServer

SIZE = 2880
MAC = re.compile(r"(?:[0-9a-f]{2}:){5}[0-9a-f]{2}")


def uuid(n):
    return f"d973f2e{n}-b19e-11e2-9e96-0800200c9a66"


def window(head, since, wrapped):
    if not 0 <= head < SIZE:
        raise ValueError("Ungültiger Viertelstundenindex")
    count = (head - since) % SIZE if since is not None else 0
    reset = since is None or count > 96 or (not wrapped and since > head)
    if reset:
        count = min(9, SIZE if wrapped else head)
    return (head - count) % SIZE, count, reset


async def quarters(client, queue, start, count):
    rows = []
    while count:
        # Nie über das physische Ende des Ringpuffers hinaus lesen.
        size = min(90, count, SIZE - start)
        cmd = struct.pack("<BHHH", 2, start * 2, size * 2, 20)
        await client.write_gatt_char(uuid(2), cmd, response=True)
        for seq in range((size + 8) // 9):
            packet = await asyncio.wait_for(queue.get(), 6)
            if len(packet) != 20 or int.from_bytes(packet[:2], "little") != seq:
                raise ValueError("Ungültige E1-Paketfolge")
            for word in struct.unpack(">9H", packet[2:])[:size - seq * 9]:
                if word & 0x8000:
                    raise ValueError("Unvollständiger E1-Datensatz")
                rows.append(word)
        start = (start + size) % SIZE
        count -= size
    return rows


async def read_window(client, queue, head, flags, since, depth):
    # Ältere Werte vor dem bereits gespeicherten Ausschnitt getrennt übertragen.
    # Für das alte Modul bleiben Format und Umfang der Antwort unverändert.
    start, count, reset = window(head, since, flags & 2)
    rows = await quarters(client, queue, start, count)
    data = {"start": start, "reset": reset, "words": rows}
    if depth is not None:
        available = SIZE if flags & 2 else head
        have = min(available, count + (0 if reset else depth))
        extra = min(450 - count, available - have)
        first = (head - have - extra) % SIZE
        earlier = await quarters(client, queue, first, extra)
        if extra:
            check = await client.read_gatt_char(uuid(3))
            if struct.unpack_from("<H", check, 4)[0] != head:
                raise ValueError("Viertelstundenwechsel beim Einlesen. Bitte erneut abrufen.")
        data.update(older=earlier, first=first, available=available)
    return data


async def radio(address=None, since=None, depth=None):
    from bleak import BleakClient, BleakScanner

    if address is None:
        found = await BleakScanner.discover(timeout=5, return_adv=True)
        devices = {}
        for device, adv in found.values():
            name = adv.local_name or device.name or ""
            if re.search("bwt|perla", name, re.I) or uuid(0) in adv.service_uuids:
                devices[device.address.lower()] = {"local_name": name or "BWT", "rssi": adv.rssi}
        return {"devices": devices}

    signal = 0

    def match(device, adv):
        nonlocal signal
        if device.address.lower() == address:
            signal = adv.rssi
            return True
        return False

    result = await BleakScanner.find_device_by_filter(match, timeout=8)
    if result is None:
        raise ValueError("Perla nicht gefunden. Reichweite und BWT-App prüfen.")
    async with BleakClient(result, timeout=10) as client:
        return await read_perla(client, address, signal, since, depth)


async def read_perla(client, address, signal, since, depth):
    for n, prop in [(1, "notify"), (2, "write"), (3, "read"), (4, "read")]:
        ch = client.services.get_characteristic(uuid(n))
        if not ch or ch.service_uuid.lower() != uuid(0) or prop not in ch.properties:
            raise ValueError("BWT-GATT-Merkmale fehlen")
    queue = asyncio.Queue(32)
    await client.start_notify(uuid(1), lambda _, data: queue.put_nowait(bytes(data)))
    try:
        await client.read_gatt_char(uuid(4))
        status = await client.read_gatt_char(uuid(3))
        raw, head, _, _, capacity, flags, major, minor = struct.unpack_from("<IHHHHBBB", status)
        if (major, minor, capacity) != (2, 21, 52) or raw > 210000:
            raise ValueError("E2 nur für die geprüfte Perla 2.21 mit 52 kg freigegeben")
        data = await read_window(client, queue, head, flags, since, depth)
        info = {}
        for key in ("0201", "0401", "0402"):
            feature = "2724" + key + "-677e-44da-8438-233d35c42735"
            if client.services.get_characteristic(feature):
                info[key] = json.loads(await client.read_gatt_char(feature))
        return dict(data, address=address, status=status.hex(), rssi=signal, info=info)
    finally:
        if client.is_connected:
            await client.stop_notify(uuid(1))


class ProxyGatt:
    """Minimaler Adapter für den gemeinsamen Perla-Lesepfad."""
    def __init__(self, api, address):
        self.api = api
        self.address = address
        self.is_connected = False
        self.services = self
        self.handles = {}
        self.stop = None

    def state(self, connected, mtu, error):
        self.is_connected = connected

    async def discover(self):
        from types import SimpleNamespace
        result = await self.api.bluetooth_gatt_get_services(self.address)
        for service in result.services:
            for ch in service.characteristics:
                names = [label for bit, label in ((2, "read"), (8, "write"), (16, "notify"))
                         if ch.properties & bit]
                self.handles[ch.uuid.lower()] = SimpleNamespace(
                    handle=ch.handle, service_uuid=service.uuid.lower(), properties=names)

    def get_characteristic(self, key):
        return self.handles.get(key)

    async def read_gatt_char(self, key):
        return await self.api.bluetooth_gatt_read(self.address, self.handles[key].handle)

    async def write_gatt_char(self, key, cmd, response):
        if key != uuid(2) or len(cmd) != 7 or cmd[0] != 2:
            raise ValueError("Nur READ_BUFFER erlaubt")
        await self.api.bluetooth_gatt_write(self.address, self.handles[key].handle, cmd, response)

    async def start_notify(self, key, callback):
        self.stop, _ = await self.api.bluetooth_gatt_start_notify(
            self.address, self.handles[key].handle, callback)

    async def stop_notify(self, key):
        await self.stop()


async def proxy_radio(address=None, since=None, depth=None):
    host = os.getenv("BWT_ESP_HOST")
    key = os.getenv("BWT_ESP_KEY")
    if not host or not key:
        raise ValueError("ESPHome-Proxy im BWT-Dienst einrichten")
    from aioesphomeapi import APIClient
    from aioesphomeapi.model import BluetoothProxyFeature
    api = APIClient(host, 6053, noise_psk=key)
    await api.connect(login=True)
    try:
        flags = (await api.device_info()).bluetooth_proxy_feature_flags
        required = BluetoothProxyFeature.ACTIVE_CONNECTIONS | BluetoothProxyFeature.REMOTE_CACHING
        if flags & required != required:
            raise ValueError("Aktuellen ESPHome Bluetooth Proxy mit active: true verwenden")
        found = {}
        match = asyncio.Event()
        target = None

        def observe(adv):
            nonlocal target
            mac = adv.address.to_bytes(6, "big").hex(":")
            name = adv.name or ""
            if re.search("bwt|perla", name, re.I) or uuid(0) in adv.service_uuids:
                found[mac] = {"local_name": name or "BWT", "rssi": adv.rssi}
            if mac == address:
                target = adv
                match.set()

        unsubscribe = api.subscribe_bluetooth_le_advertisements(observe)
        try:
            if address is None:
                await asyncio.sleep(5)
                return {"devices": found}
            await asyncio.wait_for(match.wait(), 8)
            client = ProxyGatt(api, target.address)
            remove = await api.bluetooth_device_connect(
                target.address, client.state, timeout=9, disconnect_timeout=2,
                feature_flags=flags, address_type=target.address_type)
            try:
                if not client.is_connected:
                    raise ValueError("ESP32 konnte die Perla nicht verbinden")
                await client.discover()
                return await read_perla(client, address, target.rssi, since, depth)
            finally:
                try:
                    if client.is_connected:
                        await api.bluetooth_device_disconnect(target.address, timeout=2)
                finally:
                    remove()
        finally:
            unsubscribe()
    finally:
        await api.disconnect()


@contextmanager
def bluetooth_loop():
    # Bleak benötigt auch zwischen HTTP-Anfragen einen laufenden Event-Loop.
    with asyncio.Runner() as runner:
        loop = runner.get_loop()
        worker = threading.Thread(target=loop.run_forever, name="bluez", daemon=True)
        worker.start()
        try:
            yield loop
        finally:
            loop.call_soon_threadsafe(loop.stop)
            worker.join()


async def execute(address, since, depth=None):
    try:
        return await asyncio.wait_for(radio(address, since, depth), 24)
    except BrokenPipeError:
        if address is not None:
            raise
        # Nur die Suche einmal wiederholen, keine E2-Anfrage wiederholen.
        await asyncio.sleep(0.5)
        return await asyncio.wait_for(radio(), 7)


class Handler(BaseHTTPRequestHandler):
    def setup(self):
        self.request.settimeout(5)
        super().setup()

    def respond(self, code, data):
        body = json.dumps(data).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Cache-Control", "no-store")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def do_POST(self):
        auth = self.headers.get("Authorization", "")
        if not hmac.compare_digest(auth.encode(), self.server.auth):
            return self.respond(401, {"error": "Pi-Zugangsschlüssel prüfen"})
        proxy = self.path in ("/v1/esp32/scan", "/v1/esp32/read")
        if not proxy and self.path not in ("/v1/scan", "/v1/read"):
            return self.respond(404, {"error": "Unbekannte Funktion"})
        try:
            size = int(self.headers.get("Content-Length", "0"))
            if not 0 < size <= 512:
                raise ValueError
            args = json.loads(self.rfile.read(size))
            if not isinstance(args, dict):
                raise ValueError
            addr, since = args.get("address"), args.get("since")
            depth = args.get("depth")
            if depth is not None and (type(depth) is not int or not 0 <= depth <= SIZE):
                raise ValueError
            if self.path.endswith("/read"):
                if not isinstance(addr, str) or not MAC.fullmatch(addr):
                    raise ValueError
                if since is not None and (type(since) is not int or not 0 <= since < SIZE):
                    raise ValueError
            elif args:
                raise ValueError
        except ValueError:
            return self.respond(400, {"error": "Ungültige Abfrage"})
        try:
            operation = (asyncio.wait_for(proxy_radio(addr, since, depth), 24)
                         if proxy else execute(addr, since, depth))
            task = asyncio.run_coroutine_threadsafe(operation, self.server.loop)
            data = task.result()
        except TimeoutError:
            return self.respond(504, {"error": "Bluetooth-Zeitüberschreitung"})
        except BrokenPipeError:
            traceback.print_exc()
            return self.respond(502, {"error": "Bluetooth-Verbindung zu BlueZ abgebrochen. Dienstprotokoll prüfen."})
        except Exception as exc:
            traceback.print_exc()
            message = str(exc) if not proxy or isinstance(exc, ValueError) else "ESPHome · " + type(exc).__name__
            return self.respond(502, {"error": message or type(exc).__name__})
        self.respond(200, data)


def serve(token, host="0.0.0.0", port=8765):
    if not re.fullmatch("[0-9a-f]{64}", token):
        raise SystemExit("BWT_TOKEN fehlt oder ungültig")
    # Der Server bearbeitet nur einen Bluetooth-Auftrag gleichzeitig.
    with bluetooth_loop() as loop, HTTPServer((host, port), Handler) as server:
        server.loop = loop
        server.auth = ("Bearer " + token).encode()
        server.serve_forever()


if __name__ == "__main__":
    serve(os.environ.get("BWT_TOKEN", ""))
