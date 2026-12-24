import { Group, Mesh, MeshBasicMaterial, PlaneGeometry, RingGeometry, SphereGeometry, type PerspectiveCamera } from 'three'

import type { Foot } from '../model/furniture'
import type { Point3 } from '../model/schema'

/** A grip of a power stream: a corner, a new corner halfway two others, or the loose end of "Niet gemeten". */
export interface Handle { kind: 'corner' | 'between' | 'end'; index: number; at: Point3 }

/** What can be held in the edit mode (ADR 0081): a ring around the chosen device and dots on the chosen stream. */
export class Handles {
  readonly group = new Group()
  list: Handle[] = []
  private readonly ball = new SphereGeometry(1, 16, 10)
  private readonly strong = new MeshBasicMaterial({ color: '#c2410c', depthTest: false, transparent: true })
  private readonly soft = new MeshBasicMaterial({ color: '#c2410c', depthTest: false, transparent: true, opacity: 0.45 })
  private readonly ring = new Mesh(new RingGeometry(0.3, 0.35, 48), this.strong)
  private readonly balls: Mesh[] = []
  /** Four strips on the floor around a piece of furniture. */
  private readonly strip = new PlaneGeometry(1, 1)
  private readonly wrong = new MeshBasicMaterial({ color: '#b42318', depthTest: false, transparent: true })
  private readonly frame = new Group()
  private readonly strips: Mesh[] = []

  constructor() {
    this.ring.rotation.x = -Math.PI / 2
    this.ring.renderOrder = 30
    this.ring.visible = false
    this.group.add(this.ring, this.frame)
    for (let i = 0; i < 4; i++) {
      const strip = new Mesh(this.strip, this.strong)
      strip.rotation.x = -Math.PI / 2
      strip.renderOrder = 30
      this.strips.push(strip)
      this.frame.add(strip)
    }
    this.frame.visible = false
  }

  /** `foot`: what a piece of furniture takes of the floor; `wrong`: it cannot stand there. */
  around(foot: Foot | null, floor: number, wrong: boolean): void {
    this.frame.visible = foot !== null
    if (foot === null) return
    this.frame.position.set(foot.at[0], floor + 0.02, -foot.at[1])
    this.frame.rotation.y = (foot.turn * Math.PI) / 180
    const [w, d, line] = [foot.w + 0.08, foot.d + 0.08, 0.035]
    this.strips.forEach((strip, i) => {
      const side = i % 2 === 0 ? -1 : 1
      strip.position.set(i < 2 ? 0 : (side * w) / 2, 0, i < 2 ? (side * d) / 2 : 0)
      strip.scale.set(i < 2 ? w + line : line, i < 2 ? line : d + line, 1)
      strip.material = wrong ? this.wrong : this.strong
    })
  }

  /** `around`: the spot on the floor under the chosen device. */
  show(around: Point3 | null, list: Handle[]): void {
    this.list = list
    this.ring.visible = around !== null
    if (around !== null) this.ring.position.set(around[0], around[2] + 0.02, -around[1])
    for (const ball of this.balls.splice(0)) this.group.remove(ball)
    for (const handle of list) {
      const ball = new Mesh(this.ball, handle.kind === 'between' ? this.soft : this.strong)
      ball.position.set(handle.at[0], handle.at[2], -handle.at[1])
      ball.renderOrder = 31
      this.balls.push(ball)
      this.group.add(ball)
    }
  }

  /** The dots keep their size on the screen, whatever the distance. */
  fit(camera: PerspectiveCamera): void {
    this.balls.forEach((ball, i) => {
      ball.scale.setScalar(camera.position.distanceTo(ball.position) * (this.list[i]?.kind === 'between' ? 0.0045 : 0.0075))
    })
  }

  dispose(): void {
    this.ball.dispose()
    this.strong.dispose()
    this.soft.dispose()
    this.ring.geometry.dispose()
    this.strip.dispose()
    this.wrong.dispose()
  }
}
