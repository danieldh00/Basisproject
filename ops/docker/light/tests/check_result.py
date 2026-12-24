"""Checks what the worker made of the job of make_job.py. usage: check_result.py <folder of the room>"""
import io
import json
import pathlib
import sys

import numpy as np
from PIL import Image

sys.path.insert(0, '/opt/light')
from roomfile import unpack  # noqa: E402

[job] = pathlib.Path(sys.argv[1]).iterdir()
status = json.loads((job / 'status.json').read_text())
assert status['state'] == 'done' and status['progress'] == 1, status
parts = {name: unpack((job / 'out' / f'{name}.bin').read_bytes()) for name in ('shared', 'phone', 'desktop')}
manifest = json.loads(parts['shared']['manifest'])
assert manifest['name'] == 'Verzonnen kamer' and parts['shared']['geometry'] == b'stays' and parts['phone']['paint'] == b'stays'
assert manifest['lights'][0]['scale'] > 0 and manifest['sky']['mean'] > 0, manifest


def light(size: str, name: str) -> np.ndarray:
    return np.asarray(Image.open(io.BytesIO(parts[size][name])).convert('L')).astype(int)[::-1]


full, free = light('desktop', 'lamp'), light('desktop', 'lamp_free')
assert full.shape == (64, 64) and light('phone', 'lamp').shape == (32, 32)
# The table keeps the lamp from the floor below it, unless it is left out.
assert free[16, 16] > full[10, 10] + 20, (free[16, 16], full[10, 10])
assert full[16, 16] < free[16, 16] and full[10, 44] > full[2, 2], full[::8, ::8]
print('light: the invented room is right')
