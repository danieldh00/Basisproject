"""Computes one map of light with Blender Cycles: bake.py <scene.blend> <plan.json> <step id> <out.npy> <threads>.

Everything about the room comes from the scene and the plan; this file knows no room (ADR 0104). The scene is opened
without running the scripts that a .blend file can hold.
"""
import json
import sys

import bpy
import numpy as np


def main(scene_file: str, plan_file: str, step_id: str, out: str, threads: int) -> None:
    with open(plan_file, encoding='utf-8') as f:
        step = next(s for s in json.load(f)['steps'] if s['id'] == step_id)
    bpy.ops.wm.open_mainfile(filepath=scene_file, load_ui=False, use_scripts=False)
    scene = bpy.context.scene
    size = int(step['size'])
    scene.render.engine = 'CYCLES'
    scene.render.threads_mode = 'FIXED'
    scene.render.threads = threads
    cycles = scene.cycles
    cycles.device = 'CPU'
    cycles.samples = int(step['samples'])
    cycles.sample_clamp_indirect = float(step['clamp'])
    bake = scene.render.bake
    bake.use_pass_direct = bool(step['direct'])
    bake.use_pass_indirect = True
    bake.use_pass_color = False
    bake.margin = int(step['margin'])
    bake.use_clear = False
    scene.world = bpy.data.worlds[step['world']] if step['world'] else None

    picture = bpy.data.images.new('light', size, size, alpha=False, float_buffer=True)
    picture.colorspace_settings.name = 'Non-Color'
    picture.pixels.foreach_set(np.zeros(size * size * 4, 'f4'))
    for material in bpy.data.materials:
        if material.node_tree is not None:
            node = material.node_tree.nodes.new('ShaderNodeTexImage')
            node.image = picture
            material.node_tree.nodes.active = node
    for name in step['ghosts']:
        thing = bpy.data.objects[name]
        thing.visible_shadow = thing.visible_diffuse = False

    for turn in step['passes']:
        shown, chosen = set(turn['show']), [bpy.data.objects[n] for n in turn['bake']]
        for thing in scene.objects:
            thing.hide_render = thing.name not in shown
            thing.select_set(False)
        for thing in chosen:
            thing.select_set(True)
        bpy.context.view_layer.objects.active = chosen[0]
        bpy.ops.object.bake(type='DIFFUSE', uv_layer=step['uv'])

    pixels = np.empty(size * size * 4, 'f4')
    picture.pixels.foreach_get(pixels)
    with open(out, 'wb') as f:
        np.save(f, pixels.reshape(size, size, 4)[..., :3].astype('f2'))


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4], int(sys.argv[5]))
