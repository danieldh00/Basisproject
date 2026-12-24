"""Reads and writes the container of a lifelike room (ADR 0092): a mark, the length of the list, the list, the files."""
import json
import struct

MARK = b'KAMER001'


def unpack(data: bytes) -> dict[str, bytes]:
    if data[:8] != MARK:
        raise ValueError('not a room file')
    start = 12 + struct.unpack('<I', data[8:12])[0]
    listed = json.loads(data[12:start])
    return {name: data[start + at:start + at + length] for name, (at, length) in listed.items()}


def pack(files: dict[str, bytes]) -> bytes:
    listed, at = {}, 0
    for name, content in files.items():
        listed[name] = [at, len(content)]
        at += len(content)
    head = json.dumps(listed, separators=(',', ':')).encode()
    return MARK + struct.pack('<I', len(head)) + head + b''.join(files.values())
