"""Makes a small job of an invented room: a box with a table, a lamp and daylight. usage: make_job.py <folder of the room>"""
import hashlib
import json
import pathlib
import sys
import zipfile

import bpy
import numpy as np

sys.path.insert(0, '/opt/light')
from roomfile import pack  # noqa: E402

SIZE = 64


def plane(name: str, corners: list, chart: tuple) -> None:
    x, y, w, h = chart
    mesh = bpy.data.meshes.new(name)
    mesh.from_pydata(corners, [], [(0, 1, 2, 3)])
    uv = mesh.uv_layers.new(name='uv1')
    for loop, (u, v) in zip(uv.data, [(x, y), (x + w, y), (x + w, y + h), (x, y + h)], strict=True):
        loop.uv = (u / SIZE, v / SIZE)
    mesh.materials.append(bpy.data.materials['paint'])
    bpy.context.scene.collection.objects.link(bpy.data.objects.new(name, mesh))


bpy.ops.wm.read_factory_settings(use_empty=True)
bpy.data.materials.new('paint').use_nodes = True
plane('floor', [(-2, -2, 0), (2, -2, 0), (2, 2, 0), (-2, 2, 0)], (0, 0, 32, 32))
plane('table', [(-.5, -.5, .8), (.5, -.5, .8), (.5, .5, .8), (-.5, .5, .8)], (34, 0, 20, 20))
lamp = bpy.data.objects.new('lamp', bpy.data.lights.new('lamp', 'POINT'))
lamp.data.energy, lamp.location = 60, (0, 0, 2.2)
bpy.context.scene.collection.objects.link(lamp)
bpy.data.worlds.new('day').use_fake_user = True

room = pathlib.Path(sys.argv[1])
work = pathlib.Path('/tmp/make')
work.mkdir()
bpy.ops.wm.save_as_mainfile(filepath=str(work / 'scene.blend'), compress=True)
everything = ['floor', 'table', 'lamp']


def step(name: str, world: str | None, passes: list) -> dict:
    return {'id': name, 'size': SIZE, 'samples': 8, 'clamp': 0, 'direct': True, 'margin': 1, 'world': world, 'uv': 'uv1', 'ghosts': [], 'passes': passes, 'seconds': 2}


def chart(name: str, at: list | None, **more: object) -> dict:
    return {'name': name, 'step': name, 'seen': 'full', 'masked': True, 'at': at, 'sizes': {'desktop': [1, 90], 'phone': [2, 90]}, **more}


(work / 'plan.json').write_text(json.dumps({'version': 1, 'steps': [
    step('lamp', None, [{'show': everything, 'bake': ['floor', 'table']}]),
    step('lamp_free', None, [{'show': ['floor', 'lamp'], 'bake': ['floor']}, {'show': everything, 'bake': ['table']}]),
    step('day', 'day', [{'show': ['floor', 'table'], 'bake': ['floor', 'table']}]),
], 'maps': [chart('lamp', ['lights', 0], percentile=99), chart('lamp_free', None, scale_of='lamp'), chart('day', ['sky'], percentile=99)]}))
seen = np.ones((SIZE, SIZE), bool)
seen[12:20, 12:20] = False
np.savez(work / 'masks.npz', charts=np.array([[0, 0, 32, 32], [34, 0, 20, 20]], 'i4'), seen_full=seen, borrow_full=np.zeros((0, 7), 'i4'))
manifest = {'name': 'Verzonnen kamer', 'lights': [{'id': 'lamp', 'scale': 0, 'mean': 0}], 'sky': {'scale': 0, 'mean': 0}}
(work / 'room.kamer').write_bytes(pack({
    'shared': pack({'manifest': json.dumps(manifest).encode(), 'geometry': b'stays'}),
    'phone': pack({'lamp': b'old', 'paint': b'stays'}),
    'desktop': pack({'lamp': b'old', 'paint': b'stays'}),
}))
whole = work / 'whole.zip'
with zipfile.ZipFile(whole, 'w') as z:
    for name in ('scene.blend', 'plan.json', 'masks.npz', 'room.kamer'):
        z.write(work / name, name)
data = whole.read_bytes()
job = room / hashlib.sha256(data).hexdigest()
job.mkdir(parents=True)
half = len(data) // 2
(job / 'part-000').write_bytes(data[:half])
(job / 'part-001').write_bytes(data[half:])
(job / 'job.json').write_text(json.dumps({'parts': 2}))
