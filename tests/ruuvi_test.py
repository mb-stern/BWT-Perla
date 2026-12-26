import sys
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "dietpi"))
from ruuvi import decode, Monitor

# Ruuvi RAWv2 published example
FRAME = bytes.fromhex("0512FC5394C37C0004FFFC040CAC364200CDCBB8334C884F")


class TestSensor(unittest.TestCase):
    def test_frame(self):
        self.assertEqual(decode(FRAME, -71), {"rssi": -71, "temperatur": 24.3,
                                              "batterie_mv": 2977, "gueltig": 1})
        frozen = FRAME[:1] + (-3701).to_bytes(2, "big", signed=True) + FRAME[3:]
        self.assertEqual(decode(frozen, -40)["temperatur"], -18.505)
        bad = bytes.fromhex("058000" + "ff" * 21)
        self.assertEqual(decode(bad, -50), {"rssi": -50, "gueltig": 0})
        for frame in [b"", FRAME[:-1], b"X"+FRAME[1:]]:
            self.assertIsNone(decode(frame, -71))

    def test_filter_and_timeout(self):
        tag = "11:22:33:44:55:AA"
        m = Monitor(tag)
        adv = SimpleNamespace(manufacturer_data={0x0499: FRAME}, rssi=-70)
        m.observe(SimpleNamespace(address="other"), adv)
        self.assertIsNone(m.last)
        with patch("ruuvi.time.monotonic", return_value=10):
            m.observe(SimpleNamespace(address=tag.lower()), adv)
        self.assertEqual(m.pending(10)["gueltig"], 1)
        m.sent = 10
        self.assertIsNone(m.pending(39))
        self.assertEqual(m.pending(40)["temperatur"], 24.3)
        self.assertEqual(m.pending(130), {"gueltig": 0})


if __name__ == "__main__":
    unittest.main()
