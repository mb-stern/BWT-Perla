"""Ruuvi RAWv2 to IP-Symcon MQTT. No pairing or GATT writes."""
import argparse
import asyncio
import json
import os
import re
import time
from pathlib import Path

CONFIG = Path("/etc/ruuvi-symcon.json")
TOPIC = "ruuvi/gefrierschrank/"
MAC = re.compile(r"(?:[0-9A-F]{2}:){5}[0-9A-F]{2}")


def decode(payload, rssi):
    if len(payload) != 24 or payload[0] != 5:
        return None
    raw = int.from_bytes(payload[1:3], "big", signed=True)
    power = int.from_bytes(payload[13:15], "big") >> 5
    result = {"rssi": rssi}
    if power != 2047:
        result["batterie_mv"] = power + 1600
    if raw != -32768:
        result["temperatur"] = raw / 200
    result["gueltig"] = int(raw != -32768)
    return result


def receive(device, adv):
    payload = adv.manufacturer_data.get(0x0499, b"")
    return device.address.upper(), decode(payload, adv.rssi)


class Monitor:
    def __init__(self, tag):
        self.tag = tag
        self.sample = None
        self.last = None
        self.sent = None

    def observe(self, device, adv):
        address, values = receive(device, adv)
        if address == self.tag and values:
            self.sample = values
            self.last = time.monotonic()

    def pending(self, now):
        if self.sent is not None and now - self.sent < 30:
            return None
        if self.last is None or now - self.last >= 120:
            return {"gueltig": 0}
        return self.sample


async def search():
    from bleak import BleakScanner
    found = {}

    def observe(device, adv):
        addr, values = receive(device, adv)
        if values:
            found[addr] = values

    print("Suche Ruuvi RAWv2 für 30 Sekunden …", flush=True)
    async with BleakScanner(observe):
        await asyncio.sleep(30)
    for addr, values in sorted(found.items()):
        print(addr, values)
    if not found:
        raise SystemExit("Kein RAWv2-Sensor empfangen. Reichweite und Sendeformat prüfen.")
    return found


async def setup():
    import getpass
    if CONFIG.exists():
        raise SystemExit("Konfiguration existiert bereits. Zum Ändern /etc/ruuvi-symcon.json bearbeiten.")
    found = await search()
    tag = input("Bluetooth-Adresse des Gefrierschranks: ").strip().upper()
    if not MAC.fullmatch(tag) or tag not in found:
        raise SystemExit("Adresse fehlt oder wurde nicht empfangen.")
    host = input("MQTT-Server: ").strip()
    port = int(input("MQTT-Port [1894]: ").strip() or "1894")
    if not host or not 1 <= port <= 65535:
        raise SystemExit("MQTT-Ziel ungültig.")
    user = input("MQTT-Benutzer (leer ohne Anmeldung): ").strip()
    password = getpass.getpass("MQTT-Passwort: ") if user else ""
    with os.fdopen(os.open(CONFIG, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "w") as f:
        json.dump(dict(tag=tag, host=host, port=port, user=user, password=password), f)


async def run(config):
    from bleak import BleakScanner
    import paho.mqtt.client as mqtt
    tag = config["tag"].upper()
    if not MAC.fullmatch(tag):
        raise SystemExit("Ungültige Sensoradresse")
    monitor = Monitor(tag)
    client = mqtt.Client(mqtt.CallbackAPIVersion.VERSION2, client_id="ruuvi-" + tag.replace(":", ""))
    if config.get("user"):
        client.username_pw_set(config["user"], config["password"])
    client.will_set(TOPIC + "gueltig", "0", qos=1)
    client.reconnect_delay_set(2, 60)
    client.connect_async(config["host"], config["port"], keepalive=30)
    client.loop_start()
    online = False
    started = time.monotonic()
    try:
        async with BleakScanner(monitor.observe):
            print("Ruuvi-Empfang gestartet", flush=True)
            while True:
                await asyncio.sleep(2)
                if not client.is_connected():
                    if online:
                        print("MQTT getrennt", flush=True)
                    online = False
                    continue
                if not online:
                    print("MQTT verbunden", flush=True)
                    online = True
                    monitor.sent = None
                now = time.monotonic()
                values = monitor.pending(now)
                if values and (monitor.last is not None or now - started >= 120):
                    for key, value in values.items():
                        msg = client.publish(TOPIC + key, str(value), qos=1)
                        await asyncio.to_thread(msg.wait_for_publish, 5)
                        if not msg.is_published():
                            raise ConnectionError("MQTT ohne Bestätigung")
                    if monitor.sent is None:
                        print("Erste Übertragung bestätigt", flush=True)
                    monitor.sent = now
    finally:
        if client.is_connected():
            await asyncio.to_thread(client.publish(TOPIC + "gueltig", "0", qos=1).wait_for_publish, 3)
        client.disconnect()
        client.loop_stop()


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("action", choices=["scan", "setup", "run"])
    action = parser.parse_args().action
    if action == "run":
        asyncio.run(run(json.loads(CONFIG.read_text())))
    else:
        asyncio.run(search() if action == "scan" else setup())
