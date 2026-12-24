import type { Ray } from 'three'

import { along, followers, footOf, hitPiece, settled, standing, troubleOf, type FurnishedRoom, type Pose, type Standing } from '../model/furniture'
import type { Layout } from '../model/layout'
import type { HouseModel, Point2 } from '../model/schema'
import type { Handles } from './handles'
import type { Rooms } from './rooms'
import type { Editing } from './view'
import type { Viewer } from './viewer'

/** Furniture in the edit mode (ADR 0102): which piece is under a finger, and where it goes while it is dragged. */
export class Moving {
  private layout: Layout = {}
  private editing: Editing | null = null

  constructor(private readonly model: HouseModel, private readonly viewer: Viewer, private readonly handles: Handles, private readonly rooms: () => Rooms | null) {}

  /** The room with furniture on the floor that is open. */
  private get room(): FurnishedRoom | null {
    const { shown } = this.viewer
    const level = typeof shown === 'number' ? this.model.levels[shown]?.id : undefined
    return this.rooms()?.furnished.find((r) => r.level === level) ?? null
  }

  get floor(): number {
    return this.model.levels.find((l) => l.id === this.room?.level)?.floor ?? 0
  }

  private get all(): Standing[] {
    return this.room === null ? [] : standing(this.room.pieces, this.layout)
  }

  chosen(): Standing | null {
    return this.all.find((s) => s.there && s.piece.id === this.editing?.piece) ?? null
  }

  /** The piece that is hit first. */
  under({ origin: o, direction: d }: Ray): string | null {
    const hits = this.all.flatMap((s) => {
      const far = s.there ? hitPiece(s, this.floor, [o.x, -o.z, o.y], [d.x, -d.z, d.y]) : null
      return far === null ? [] : [{ id: s.piece.id, far }]
    })
    return hits.sort((a, b) => a.far - b.far)[0]?.id ?? null
  }

  /** Follows the finger, and gives where the chosen piece is then. */
  drag(at: Point2): Pose {
    const { room, all } = this
    const one = this.chosen()
    if (room === null || one === null) return { at, turn: 0 }
    const pose = settled(one.piece, { at, turn: one.pose.turn }, room.plan)
    const poses = new Map([[one.piece.id, pose]])
    if (this.editing?.together === true) for (const f of followers(one, all)) poses.set(f.piece.id, along(one.pose, pose, f.pose))
    this.rooms()?.hold(room.level, poses)
    this.mark(all.map((s) => ({ ...s, pose: poses.get(s.piece.id) ?? s.pose })))
    return pose
  }

  arrange(layout: Layout): void {
    this.layout = layout
    this.rooms()?.arrange(layout)
    this.mark()
  }

  edit(editing: Editing): void {
    this.editing = editing
    this.mark()
  }

  /** A drag was broken off, or another floor is open. */
  mark(all: Standing[] = this.all): void {
    const one = this.editing?.on === true ? all.find((s) => s.there && s.piece.id === this.editing?.piece) : undefined
    this.handles.around(one === undefined ? null : footOf(one.piece, one.pose), this.floor, one !== undefined && troubleOf(one, all, this.room?.plan) !== null)
  }
}
