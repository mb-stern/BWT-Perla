"""Local ESPHome peer using the reference protobuf descriptors and an independent Noise implementation."""
import base64
import os
import socket
import struct
import subprocess
from pathlib import Path
from uuid import UUID

from aioesphomeapi.core import MESSAGE_TYPE_TO_PROTO as messages
from aioesphomeapi import api_pb2 as pb
from noise.connection import NoiseConnection

MAC = 0xAABBCCDDEEFF
KEY = os.urandom(32)


def uuid_words(value):
    number = UUID(value).int
    return [number >> 64, number & ((1 << 64) - 1)]


def session(conn, mode):
    def take(n):
        data = bytearray()
        while len(data) < n:
            part = conn.recv(n - len(data))
            if not part:
                raise EOFError()
            data.extend(part)
        return bytes(data)

    def frame():
        marker, size = struct.unpack(">BH", take(3))
        assert marker == 1
        return take(size)

    def write(data):
        conn.sendall(struct.pack(">BH", 1, len(data)) + data)

    proto = NoiseConnection.from_name(b"Noise_NNpsk0_25519_ChaChaPoly_SHA256")
    proto.set_as_responder()
    proto.set_psks(KEY)
    proto.set_prologue(b"NoiseAPIInit\0\0")
    proto.start_handshake()
    assert frame() == b''
    data = frame()
    assert data[0] == 0
    proto.read_message(data[1:])
    write(b"\x01bwt-proxy\x00")
    handshake = bytes(proto.write_message())
    if mode == 'bad-tag':
        write(b'\0' + handshake[:-1] + bytes([handshake[-1] ^ 1]))
        return
    write(b'\0' + handshake)

    def send(kind, **values):
        body = messages[kind](**values).SerializeToString()
        write(proto.encrypt(struct.pack('>HH', kind, len(body)) + body))

    def recv():
        body = proto.decrypt(frame())
        kind, size = struct.unpack('>HH', body[:4])
        assert size == len(body)-4
        return kind, messages[kind].FromString(body[4:])

    assert recv()[0] == 1
    send(2, api_version_major=1, api_version_minor=12)
    assert recv()[0] == 3
    assert recv()[0] == 9
    raw = mode in ('scan', 1, 9)
    send(10, bluetooth_proxy_feature_flags=1 if mode == 'passive' else (39 if raw else 7))
    if mode == 'passive':
        return
    kind, request = recv()
    assert kind == 66 and request.flags == int(raw)
    send(7)
    if raw:
        name = b'BWT Casa 22L test'
        data = bytes([2,1,6,len(name)+1,9]) + name
        send(93, advertisements=[
            pb.BluetoothLERawAdvertisement(address=100, data=b'\x06\x09Other', rssi=-45),
            pb.BluetoothLERawAdvertisement(address=MAC, data=data, address_type=1, rssi=-51)])
    else:
        send(67, address=100, name=b'Other', rssi=-45)
        send(67, address=MAC, name=b'BWT Casa 22L test', address_type=1, rssi=-51)
    assert recv()[0] == 8
    if mode == 'scan':
        assert conn.recv(1) == b''
        return
    kind, req = recv()
    assert kind == 68 and req.request_type == 5 and req.address == MAC and req.address_type == 1
    send(69, address=MAC, connected=True, mtu=23)
    assert recv()[0] == 70
    uuids = [uuid_words(f'd973f2e{i}-b19e-11e2-9e96-0800200c9a66') for i in range(5)]
    chars = [pb.BluetoothGATTCharacteristic(uuid=uuids[i], handle=10+i, properties=flag)
             for i, flag in enumerate([16, 8, 2, 2], 1)]
    chars.append(pb.BluetoothGATTCharacteristic(
        uuid=uuid_words('27240201-677e-44da-8438-233d35c42735'), handle=17, properties=2))
    send(71, address=MAC, services=[pb.BluetoothGATTService(uuid=uuids[0], characteristics=chars)])
    send(72, address=MAC)
    head = 770 if isinstance(mode, int) and mode < 9 else 771 if mode == 9 else 772
    status = struct.pack('<IHHHHBBB5x', 21000, head, 1538, 1980, 52, 18, 2, 20 if mode == 'wrong-fw' else 21)
    stopped = False
    requested = 0
    while True:
        kind, req = recv()
        assert req.address == MAC
        if kind == 68:
            assert req.request_type == 1 and stopped
            send(69, address=MAC, connected=False)
            break
        if kind == 78:
            assert req.handle == 11
            stopped = not req.enable
            if req.enable:
                send(84, address=MAC, handle=11)
        elif kind == 73:
            if mode == 'gatt-error':
                send(82, address=MAC, handle=req.handle, error=5)
            else:
                send(74, address=MAC, handle=req.handle,
                     data={13:status,14:b'test',17:b'{"fwRev":"1.03"}'}[req.handle])
        else:
            assert kind == 75 and req.handle == 12 and req.response
            op, offset, length, delay = struct.unpack('<BHHH', req.data)
            assert op == 2 and delay == 20 and length <= 180 and offset + length <= 5760
            assert mode not in ('wrong-fw','gatt-error',8)
            requested += length//2
            if mode == 9:
                assert (offset,length) == (1540,2)
            for i in range((length+17)//18):
                words = [0]*9
                if (offset,length) == (1522,18):
                    words = [10,1,15,0,0,0,2,9,0]
                if mode == 9:
                    words[0] = 0x805
                packet = struct.pack('<H', 3 if mode == 'bad-seq' else i) + struct.pack('>9H',*words)
                send(79, address=MAC, handle=11, data=packet)
                if i == 0:  # A notification may arrive before the write acknowledgement.
                    send(83, address=MAC, handle=12)
    if isinstance(mode, int):
        assert requested == ([450]*6+[180,0,1])[mode-1]


if __name__ == '__main__':
    with socket.socket() as server:
        server.bind(('127.0.0.1', 6053))
        server.listen()
        server.settimeout(10)
        args = [os.getenv('PHP_BIN','php')]
        if os.getenv('PHP_EXT'):
            args += ['-d','extension_dir='+os.environ['PHP_EXT'],'-d','extension=sodium']
        with subprocess.Popen(args+[str(Path(__file__).with_suffix('.php'))],
                              env=dict(os.environ,TEST_KEY=base64.b64encode(KEY).decode())) as php:
            try:
                for mode in ['scan', *range(1,10), 'bad-seq','wrong-fw','gatt-error','bad-tag','passive']:
                    with server.accept()[0] as conn:
                        conn.settimeout(8)
                        conn.setsockopt(socket.IPPROTO_TCP,socket.TCP_NODELAY,1)
                        session(conn,mode)
                assert php.wait(timeout=5) == 0
            finally:
                if php.poll() is None:
                    php.kill()
