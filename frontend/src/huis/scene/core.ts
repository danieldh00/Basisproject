import { BufferAttribute, BufferGeometry, DoubleSide, Mesh, MeshBasicMaterial } from 'three'

import type { HouseModel, Level } from '../model/schema'
import { underside } from './house'

/** A wall under a slope is made of so many upright strips. */
const STRIPS = 24

/**
 * The house throws its shadow with the far side of its walls, so right beside an outer wall the sun seems to shine inside
 * that wall. A lifelike room showed that as white specks along its edge. This core stands in the middle of every closed
 * outer wall, with a cap on both ends, and throws nothing but shadow.
 */
export function wallCores(walls: Level['walls'], roof?: HouseModel['roof'], floor = 0): Float32Array<ArrayBuffer> {
  const corners: number[] = []
  const upright = (ax: number, ay: number, bx: number, by: number, low: number, high: number, other = high): void => {
    corners.push(ax, low, -ay, bx, low, -by, bx, other, -by, ax, low, -ay, bx, other, -by, ax, high, -ay)
  }
  for (const { from, to, thickness, height = 0, base, outer, openings, underRoof } of walls) {
    const long = Math.hypot(to[0] - from[0], to[1] - from[1])
    // An opening has to let the sun through.
    if (!outer || openings.length > 0 || long === 0) continue
    const half = thickness / 2
    const [dx, dy] = [((to[0] - from[0]) / long) * half, ((to[1] - from[1]) / long) * half]
    const ends = [[from[0] - dx, from[1] - dy], [to[0] + dx, to[1] + dy]] as const
    const top = (y: number): number => (underRoof && roof !== undefined ? Math.max(base, Math.min(height, underside(roof, y) - floor)) : height)
    const strips = underRoof ? STRIPS : 1
    const at = (i: number): [number, number] => [ends[0][0] + ((ends[1][0] - ends[0][0]) * i) / strips, ends[0][1] + ((ends[1][1] - ends[0][1]) * i) / strips]
    for (let i = 0; i < strips; i++) upright(...at(i), ...at(i + 1), base, top(at(i)[1]), top(at(i + 1)[1]))
    for (const [x, y] of ends) upright(x - dy, y + dx, x + dy, y - dx, base, top(y))
  }
  return new Float32Array(corners)
}

export function coreMesh({ walls, floor }: Level, roof: HouseModel['roof']): Mesh<BufferGeometry, MeshBasicMaterial> {
  const geometry = new BufferGeometry().setAttribute('position', new BufferAttribute(wallCores(walls, roof, floor), 3))
  const mesh = new Mesh(geometry, new MeshBasicMaterial({ colorWrite: false, depthWrite: false, side: DoubleSide }))
  mesh.castShadow = true
  mesh.frustumCulled = false
  return mesh
}
