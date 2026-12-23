import { Group, type Mesh } from 'three'

import type { Door } from '../model/doors'
import type { Feet } from '../model/walk'

/** Just short of square, as a door that stands open. */
const WIDE = 1.5
/** From here a door opens for who walks towards it, and here it falls shut again. */
const NEAR = 1.25
const GONE = 1.9

/** The door leaves of the house. They are shut, and open for someone who walks through the house. */
export class Leaves {
  /** The doors that stand open far enough to look through. */
  readonly open = new Set<string>()
  private readonly list: { door: Door; group: Group; goal: number; now: number; turn: number; floor: number }[] = []

  constructor(doors: Door[], floors: number[]) {
    for (const door of doors) {
      const group = new Group()
      group.position.set(door.hinge[0], 0, -door.hinge[1])
      const [vx, vy] = [door.end[0] - door.hinge[0], door.end[1] - door.hinge[1]]
      this.list.push({ door, group, goal: 0, now: 0, turn: Math.sign(vx * door.way[1] - vy * door.way[0]) * WIDE, floor: floors[door.level] ?? 0 })
    }
  }

  /** Hangs a drawn piece in its door; it was drawn where it stands in the house. */
  hang(id: string, mesh: Mesh): Group | null {
    const leaf = this.list.find((l) => l.door.id === id)
    if (leaf === undefined) return null
    mesh.position.sub(leaf.group.position)
    leaf.group.add(mesh)
    return leaf.group
  }

  /** Decides which doors open; `yaw` is the way someone looks, and `null` shuts them all. */
  meet(feet: (Feet & { yaw: number }) | null): void {
    for (const leaf of this.list) {
      if (feet === null || Math.abs(leaf.floor - feet.z) > 0.6) {
        leaf.goal = 0
        continue
      }
      const [dx, dy] = [leaf.door.middle[0] - feet.x, leaf.door.middle[1] - feet.y]
      const far = Math.hypot(dx, dy)
      const ahead = (dx * Math.cos(feet.yaw) + dy * Math.sin(feet.yaw)) / Math.max(far, 0.01)
      if (far > GONE) leaf.goal = 0
      else if (far < 0.6 || (far < NEAR && ahead > 0.55)) leaf.goal = 1
    }
  }

  /** Turns the doors on; false once they all stand still. */
  step(seconds: number, jump: boolean): boolean {
    let moving = false
    for (const leaf of this.list) {
      if (leaf.now === leaf.goal) continue
      moving = true
      const next = leaf.now + (leaf.goal - leaf.now) * (1 - Math.exp(-seconds * 5.5))
      leaf.now = jump || Math.abs(leaf.goal - next) < 0.004 ? leaf.goal : next
      leaf.group.rotation.y = leaf.turn * leaf.now
      if (leaf.now > 0.4) this.open.add(leaf.door.id)
      else this.open.delete(leaf.door.id)
    }
    return moving
  }
}
