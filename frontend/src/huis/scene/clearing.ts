import { Spherical, Vector3 } from 'three'

import { contains } from '../model/rooms'
import type { HouseModel, Point3 } from '../model/schema'
import { blocks, type Around3D, type Aside } from './around'
import type { HouseBuilder, WallPart } from './house'
import type { Part } from './parts'
import type { Viewer } from './viewer'

const LOW_WALL = 0.28
const INNER_WALL = 1.15
/** How much of the house the houses across the street may cover before the viewer rises above them. */
const MAY_HIDE = 0.2

/** Keeps the view of the house free: which walls, floors, trees and neighbours are lifted, cut open or left out. */
export class Clearing {
  /** Where the viewer last stood without a house in between. */
  private readonly checked = new Vector3(Infinity, 0, 0)

  /** `walls`: points of the house that nothing around it may hide, close together: a narrow tree in front of it is in the way too. */
  constructor(private readonly model: HouseModel, private readonly house: HouseBuilder, private readonly around: Around3D, private readonly walls: Point3[], private readonly viewer: Viewer, private readonly calm: boolean, private readonly stands: (wall: WallPart) => boolean = () => false) {}

  /** Rises above the houses across the street when they come between the viewer and the house. They stay whole. */
  rise(): boolean {
    if (this.viewer.view.cut != null) return false
    if (this.viewer.camera.position.equals(this.checked)) return false
    const { target } = this.viewer.controls
    const at = new Spherical().setFromVector3(this.viewer.camera.position.clone().sub(target))
    // Only what lies in the direction of the viewer can come in between.
    const reach = Math.hypot(this.viewer.camera.position.x - target.x, this.viewer.camera.position.z - target.z)
    const [px, py] = [Math.sin(at.theta), -Math.cos(at.theta)]
    const houses = this.around.asides.flatMap((a) => {
      if (a.eave === null || a.attached) return []
      const walls = a.walls.filter((w, i) => {
        const spot = a.spots[i]
        if (spot === undefined) return false
        const [dx, dy] = [spot.at[0] - target.x, spot.at[1] + target.z]
        const along = dx * px + dy * py
        return along > -spot.radius && along < reach + spot.radius + 2 && Math.abs(dx * py - dy * px) < spot.radius + 12
      })
      return walls.length === 0 ? [] : [{ ...a, walls }]
    })
    const points = this.walls.filter((_, i) => i % 5 === 0)
    const eye = new Vector3()
    const start = at.phi
    const covered = (): boolean => {
      eye.setFromSpherical(at).add(target)
      const from: Point3 = [eye.x, -eye.z, eye.y]
      return houses.some((a) => this.within(a, eye) || points.filter((p) => blocks(a, from, p)).length > points.length * MAY_HIDE)
    }
    while (at.phi > this.viewer.controls.minPolarAngle + 0.02 && covered()) at.phi -= 0.02
    if (at.phi === start) {
      this.checked.copy(this.viewer.camera.position)
      return false
    }
    if (!this.calm && start - at.phi > 0.02) at.phi = start + (at.phi - start) * 0.18
    this.viewer.camera.position.setFromSpherical(at).add(target)
    return true
  }

  /**
   * Decides per part how it stands in this view: lifted, cut open or whole; false once everything stands still.
   * `last`: when the frame before this one was drawn. `drawn`: the curtains and blinds are drawn open.
   */
  aim(jump: boolean, last: number, drawn: boolean): boolean {
    const { parts, result } = this.house
    const { level } = this.viewer.view
    const gone = level !== null
    const eye = this.viewer.camera.position
    const facing = (w: WallPart): boolean => {
      if (w.out === null) return false
      return (eye.x - w.middle[0]) * w.out[0] + (-eye.z - w.middle[1]) * w.out[1] > 0
    }
    const stands = (w: WallPart): Partial<Part> => {
      if (level === null || w.level < level) return {}
      if (w.level > level) return { fade: 0, lift: 2.2 }
      if (w.out === null && this.stands(w)) return {}
      if (w.out === null) return { cut: Math.min(w.top, w.floor + INNER_WALL) }
      return facing(w) ? { cut: Math.min(w.top, w.floor + LOW_WALL) } : {}
    }
    for (const w of result.walls) parts.aim(w.part, stands(w), w.top)
    for (const s of result.shades) parts.aim(s.part, { ...stands(s.wall), ...(s.open === drawn ? {} : { fade: 0 }) }, s.wall.top)
    result.levels.forEach((part, i) => {
      parts.aim(part, level !== null && i > level ? { fade: 0, lift: 2.2 } : {}, 0)
    })
    for (const c of result.covers) parts.aim(c.part, level !== null && c.level > level ? { fade: 0, lift: 3 } : {}, 0)
    parts.aim(result.neighbours, gone ? { fade: 0 } : {}, 0)
    const tall = this.viewer.level
    for (const item of result.tall) parts.aim(item.part, tall === undefined || item.top < tall.floor + 1.5 ? {} : { cut: tall.floor + LOW_WALL }, item.top)
    for (const f of result.fences) parts.aim(f.part, level === 0 && facing(f) ? { cut: 0.3 } : {}, f.top)
    for (const a of this.around.asides) {
      if (this.viewer.view.cut != null) {
        // What is built against the open side would lie in front of the rooms.
        if (a.attached && a.walls.some((w) => w.ring.every(([x]) => (x - this.house.parts.cut.uCut.value.y) * (this.viewer.view.cut ?? 1) > -0.3))) {
          parts.aim(a.part, { fade: 0 }, a.eave ?? 0)
          continue
        }
        parts.aim(a.part, a.eave === null && this.within(a) ? { fade: 0, shade: true } : a.eave !== null && !a.attached && this.within(a) ? { cut: LOW_WALL } : {}, a.eave ?? 0)
        continue
      }
      if (a.eave === null) {
        const away = a.keep && !gone ? this.within(a) : this.hides(a)
        parts.aim(a.part, { fade: away ? 0 : 1, shade: true }, 0)
        continue
      }
      // Houses always stay whole: the viewer rises above them. Only next door is cut open, at the height of the open floor.
      const open = a.attached && (tall !== undefined || this.within(a))
      parts.aim(a.part, open ? { cut: Math.min(a.eave, (tall?.floor ?? 0) + LOW_WALL) } : {}, a.eave)
    }
    return parts.step(jump ? 1 : Math.min(0.05, (performance.now() - last) / 1000), jump || this.calm)
  }

  /** Whether the viewer is in or right next to something around the plot. */
  private within(aside: Aside, eye = this.viewer.camera.position): boolean {
    if (aside.walls.length > 0) return eye.y < aside.top + 1.5 && aside.walls.some((w) => contains(w.near, [eye.x, -eye.z]))
    return aside.spots.some(({ at, radius }) => Math.hypot(eye.x - at[0], -eye.z - at[1]) < radius + 2 && eye.y < aside.top + 1.5)
  }

  /** Whether a tree stands between the viewer and the house, or around the viewer. */
  private hides(aside: Aside): boolean {
    const eye = this.viewer.camera.position
    const [ex, ey] = [eye.x, -eye.z]
    if (this.within(aside)) return true
    return aside.spots.some(({ at, radius }) =>
      this.walls.some(([x, y, z]) => {
        const [dx, dy] = [x - ex, y - ey]
        const t = ((at[0] - ex) * dx + (at[1] - ey) * dy) / Math.max(0.01, dx * dx + dy * dy)
        // Looking down, a line that passes over the middle of a crown can still go through its far side.
        const far = Math.min(1, t + (radius * 0.8) / Math.max(0.1, Math.hypot(dx, dy)))
        return t > 0 && t < 0.96 && Math.hypot(ex + dx * t - at[0], ey + dy * t - at[1]) < radius * 0.92 && eye.y + (z - eye.y) * far < aside.top
      }),
    )
  }
}
