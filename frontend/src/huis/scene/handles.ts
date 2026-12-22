import { Group, Mesh, MeshBasicMaterial, RingGeometry, SphereGeometry, type PerspectiveCamera } from 'three'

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

  constructor() {
    this.ring.rotation.x = -Math.PI / 2
    this.ring.renderOrder = 30
    this.ring.visible = false
    this.group.add(this.ring)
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
  }
}
