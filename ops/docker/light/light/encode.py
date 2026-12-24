"""Cleans the computed maps and puts them in the room file: encode.py <job folder>.

A map holds many charts, each the light on one surface. Every chart is cleaned by itself, so nothing leaks from its
neighbour in the map, and what lies hidden under something else is filled from what is seen around it.
"""
import ctypes
import importlib.util
import io
import json
import pathlib
import sys

import numpy as np
from PIL import Image

from roomfile import pack, unpack

# The denoiser brings the library it needs along under another file name, so it has to be loaded first.
ctypes.CDLL(next(pathlib.Path(importlib.util.find_spec('oidn').origin).parent.glob('lib.linux.x64/libtbb.so.*')), ctypes.RTLD_GLOBAL)
import oidn  # noqa: E402

LUMINANCE = np.array([.2126, .7152, .0722], 'f4')
device = oidn.NewDevice()
oidn.CommitDevice(device)


def denoise(a):
    a = np.ascontiguousarray(a.astype('f4'))
    out = np.zeros_like(a)
    f = oidn.NewFilter(device, 'RTLightmap')
    oidn.SetSharedFilterImage(f, 'color', a, oidn.FORMAT_FLOAT3, a.shape[1], a.shape[0])
    oidn.SetSharedFilterImage(f, 'output', out, oidn.FORMAT_FLOAT3, a.shape[1], a.shape[0])
    oidn.CommitFilter(f)
    oidn.ExecuteFilter(f)
    oidn.ReleaseFilter(f)
    error = oidn.GetDeviceError(device)
    if error:
        raise RuntimeError(f'denoise: {error}')
    return np.maximum(out, 0)


def half(a, w):
    h, k = a.shape[:2]

    def add(x):
        return x.reshape(h // 2, 2, k // 2, 2, -1).sum((1, 3))

    weight = add(w[..., None])
    return add(a * w[..., None]) / np.maximum(weight, 1e-9), (weight[..., 0] > 0).astype('f4')


def fill(a, w):
    if w.min() > 0 or w.max() <= 0:
        return a
    if min(a.shape[:2]) < 2:
        return np.broadcast_to((a * w[..., None]).sum((0, 1)) / w.sum(), a.shape).copy()
    h, k = a.shape[:2]
    more = ((0, h % 2), (0, k % 2))
    b, seen = half(np.pad(a, (*more, (0, 0)), 'edge'), np.pad(w, more))
    b = fill(b, seen).repeat(2, 0).repeat(2, 1)[:h, :k]
    return np.where(w[..., None] > 0, a, b)


def smooth(a, s):
    """Too small to denoise: a plain blur that stays inside the chart, wider along a long side."""
    long = int(a.shape[1] > a.shape[0])
    for axis in (0, 1):
        width = s * 3 if axis == long and a.shape[axis] > 40 else s * .7
        r = int(3 * width) + 1
        g = np.exp(-.5 * (np.arange(-r, r + 1) / width) ** 2)
        g /= g.sum()
        p = np.pad(a, [(r, r) if i == axis else (0, 0) for i in range(3)], 'edge')
        a = sum(g[i] * np.take(p, range(i, i + a.shape[axis]), axis) for i in range(2 * r + 1))
    return a


def clean(a, seen, charts, borrow, k):
    """`k` is how many times smaller this map is than the one the charts were measured in."""
    out = np.zeros_like(a)
    pad = 2 if k == 1 else 1
    for x, y, w, h in charts:
        x0, y0, x1, y1 = x // k, y // k, (x + w + k - 1) // k, (y + h + k - 1) // k
        c = fill(a[y0:y1, x0:x1], seen[y0:y1, x0:x1])
        if min(c.shape[:2]) >= 14:
            q = np.pad(c, ((16, 16), (16, 16), (0, 0)), 'reflect' if min(c.shape[:2]) > 16 else 'edge')
            c = denoise(q)[16:-16, 16:-16]
        elif c.size > 12:
            c = smooth(c, 1.3 if k == 1 else 1.)
        left, top = max(0, x0 - pad), max(0, y0 - pad)
        q = np.pad(c, ((y0 - top, pad), (x0 - left, pad), (0, 0)), 'edge')
        s = out[top:y1 + pad, left:x1 + pad]
        q = q[:s.shape[0], :s.shape[1]]
        if k == 1:
            s[:] = q
        else:
            empty = s.sum(2) == 0
            s[empty] = q[empty]
            out[y0:y1, x0:x1] = c
    # A surface that is almost wholly hidden takes the light of the nearest open one that faces the same way.
    for row in borrow:
        x, y, w, h = charts[row[0]]
        near = row[1:].reshape(-1, 2) // k
        light = np.median(out[near[:, 1], near[:, 0]], 0)
        out[max(0, y // k - pad):(y + h) // k + pad, max(0, x // k - pad):(x + w) // k + pad] = light
    return out


def shrink(a, k):
    return a if k == 1 else a.reshape(a.shape[0] // k, k, a.shape[1] // k, k, 3).mean((1, 3))


def picture(a, scale, quality):
    v = np.cbrt(np.clip(a / scale, 0, 1)) * 255 + np.random.default_rng(0).uniform(-.5, .5, a.shape)
    out = io.BytesIO()
    Image.fromarray(np.uint8(np.clip(v + .5, 0, 255))[::-1]).save(out, 'WEBP', quality=quality, method=6)
    return out.getvalue()


def main(job: pathlib.Path) -> None:
    plan = json.loads((job / 'plan.json').read_text())
    masks = np.load(job / 'masks.npz', allow_pickle=False)
    charts = masks['charts']
    parts = {name: unpack(data) for name, data in unpack((job / 'room.kamer').read_bytes()).items()}
    manifest = json.loads(parts['shared']['manifest'])
    scales: dict[str, float] = {}
    for m in plan['maps']:
        raw = np.load(job / 'done' / f"{m['step']}.npy", allow_pickle=False).astype('f4')
        seen = masks[f"seen_{m['seen']}"].astype('f4')
        k = seen.shape[0] // raw.shape[0]
        area = np.zeros(seen.shape, 'f4')
        for x, y, w, h in charts:
            area[y:y + h, x:x + w] = 1
        if k > 1:
            seen = (seen.reshape(raw.shape[0], k, raw.shape[1], k).sum((1, 3)) >= k).astype('f4')
            area = area[::k, ::k]
        a = clean(raw, seen, charts, masks[f"borrow_{m['seen']}"], k)
        counted = (area * seen if m['masked'] else area) > 0
        if m.get('scale_of'):
            scale = scales[m['scale_of']]
        else:
            scale = max(1e-4, float(np.percentile(a.max(2)[counted], m['percentile'])))
        scales[m['name']] = scale
        if m['at'] is not None:
            place = manifest
            for key in m['at']:
                place = place[key]
            place['scale'], place['mean'] = scale, float((a @ LUMINANCE)[counted].mean())
        for size, (smaller, quality) in m['sizes'].items():
            parts[size][m['name']] = picture(shrink(a, smaller), scale, quality)
    parts['shared']['manifest'] = json.dumps(manifest, separators=(',', ':'), ensure_ascii=False).encode()
    out = job / 'out'
    out.mkdir(exist_ok=True)
    for name, files in parts.items():
        (out / f'{name}.bin').write_bytes(pack(files))


if __name__ == '__main__':
    main(pathlib.Path(sys.argv[1]))
