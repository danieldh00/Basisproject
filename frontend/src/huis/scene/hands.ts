import { Plane, Vector3 } from 'three'

import { snap } from '../model/arrange'
import { contains } from '../model/rooms'
import { corners } from '../model/routes'
import type { HouseModel, Point3 } from '../model/schema'
import type { Contents } from './contents'
import type { Moving } from './moving'
import { toScene } from './devices'
import { Touch } from './touch'
import type { HouseSceneEvents } from './view'
import type { Viewer } from './viewer'

const NEAR_DEVICE = 28
const NEAR_STREAM = 14

/** What a finger or the mouse holds in the edit mode. */
interface Grip { plane: Plane; offset: Vector3; pointer: number; move: (at: Point3) => void; drop: () => void }
export interface HandEvents extends Pick<HouseSceneEvents, 'tap' | 'moved'> {
  /** Something was dragged: draw again. */
  drawn: () => void
  /** A device moved, so its shadow does too. */
  shadows: () => void
  /** A drag was broken off: everything goes back to its place. */
  undone: () => void
}

/** Fingers and the mouse on the picture: tapping, turning the house, and dragging in the edit mode. */
export class Hands {
  private grip: Grip | null = null
  private readonly touch: Touch
  private readonly stop = new AbortController()

  constructor(private readonly canvas: HTMLCanvasElement, names: HTMLElement, private readonly model: HouseModel, private readonly viewer: Viewer, private readonly contents: Contents, private readonly moving: Moving, private readonly events: HandEvents) {
    this.touch = new Touch(() => ({ width: viewer.width, height: viewer.height }), {
      turn: (across, down) => {
        viewer.swipe(across, down)
      },
      fling: (across, down) => {
        viewer.fling(across, down)
      },
      hold: (x, y) => {
        viewer.hold(x, y)
      },
      carry: (x, y, zoom, twist) => {
        viewer.carry(x, y, zoom, twist)
      },
    })
    this.listen(names)
  }

  /** Lets go of what is held, without moving it. */
  release(): void {
    this.grip = null
  }

  dispose(): void {
    this.stop.abort()
  }

  /** Where a pointer is in the picture, in pixels. */
  private spot(e: PointerEvent): [number, number] {
    const box = this.canvas.getBoundingClientRect()
    return [e.clientX - box.left, e.clientY - box.top]
  }

  private listen(names: HTMLElement): void {
    const { canvas, viewer } = this
    let down: { x: number; y: number; at: number; id: number } | null = null
    const press = (e: PointerEvent): void => {
      down = e.isPrimary ? { x: e.clientX, y: e.clientY, at: performance.now(), id: e.pointerId } : null
    }
    const release = (e: PointerEvent): void => {
      if (down?.id !== e.pointerId) return
      const still = Math.hypot(e.clientX - down.x, e.clientY - down.y) < 8 && performance.now() - down.at < 450
      down = null
      if (still && e.button === 0) this.tap(e)
    }
    let from = { x: 0, y: 0 }
    let dragging = false
    // Before the camera controls see it: a drag of a device must not turn the house.
    const grab = (e: PointerEvent): void => {
      if (this.grip !== null || !e.isPrimary || e.button !== 0) return
      const grip = this.grab(e)
      if (grip === null) return
      this.grip = grip
      e.stopImmediatePropagation()
      canvas.setPointerCapture(e.pointerId)
      from = { x: e.clientX, y: e.clientY }
      dragging = false
    }
    const drag = (e: PointerEvent): void => {
      const { grip } = this
      if (grip?.pointer !== e.pointerId) return
      e.stopImmediatePropagation()
      dragging ||= Math.hypot(e.clientX - from.x, e.clientY - from.y) > 5
      const hit = viewer.rayAt(...this.spot(e)).intersectPlane(grip.plane, new Vector3())
      if (!dragging || hit === null) return
      const { x: gx, y: gy } = this.model.outside.ground
      hit.add(grip.offset)
      grip.move([Math.min(gx[1], Math.max(gx[0], hit.x)), Math.min(gy[1], Math.max(gy[0], -hit.z)), hit.y])
      this.events.drawn()
    }
    const drop = (e: PointerEvent): void => {
      const { grip } = this
      if (grip?.pointer !== e.pointerId) return
      e.stopImmediatePropagation()
      this.grip = null
      if (dragging && e.type === 'pointerup') grip.drop()
      else this.events.undone()
    }
    // Fingers have their own rules (`touch.ts`); the mouse stays with the camera controls.
    const land = (e: PointerEvent): void => {
      if (e.pointerType !== 'touch' || this.grip !== null) return
      viewer.controls.enabled = false
      viewer.halt()
      if (e.isPrimary) this.touch.reset()
      this.touch.down(e.pointerId, ...this.spot(e), e.timeStamp)
    }
    const slide = (e: PointerEvent): void => {
      if (e.pointerType === 'touch') this.touch.move(e.pointerId, ...this.spot(e), e.timeStamp)
    }
    const lift = (e: PointerEvent): void => {
      if (e.pointerType !== 'touch') return
      this.touch.up(e.pointerId, e.timeStamp)
      if (!this.touch.busy) viewer.controls.enabled = true
    }
    const { signal } = this.stop
    const first = { capture: true, signal }
    canvas.addEventListener('pointerdown', grab, first)
    canvas.addEventListener('pointermove', drag, first)
    canvas.addEventListener('pointerup', drop, first)
    canvas.addEventListener('pointercancel', drop, first)
    // A finger may just as well start on a name in the picture. That can disappear on the way, so the rest is heard on the window.
    for (const surface of [canvas, names]) surface.addEventListener('pointerdown', land, first)
    window.addEventListener('pointermove', slide, first)
    window.addEventListener('pointerup', lift, first)
    window.addEventListener('pointercancel', lift, first)
    canvas.addEventListener('pointerdown', press, { signal })
    canvas.addEventListener('pointerup', release, { signal })
  }

  /** Takes hold of what is under the finger in the edit mode; only what is chosen, so turning the house moves nothing. */
  private grab(e: PointerEvent): Grip | null {
    const { contents, viewer } = this
    const { file, editing, handles } = contents
    if (!editing.on || file === null) return null
    const [px, py] = this.spot(e)
    const away = (p: Point3): number => viewer.distance(p, px, py)
    const reach = e.pointerType === 'mouse' ? 14 : 24
    const hold = (at: Point3, move: Grip['move'], drop: Grip['drop']): Grip => {
      const middle = toScene(at)
      const plane = new Plane(new Vector3(0, 1, 0), -middle.y)
      const hit = viewer.rayAt(px, py).intersectPlane(plane, new Vector3()) ?? middle
      return { plane, offset: middle.sub(hit), pointer: e.pointerId, move, drop }
    }
    if (editing.furniture) {
      // The chosen piece is as large as it looks: anywhere on it will do.
      const chosen = this.moving.chosen()
      if (chosen === null || this.moving.under(viewer.rayAt(px, py)) !== chosen.piece.id) return null
      let last = chosen.pose
      return hold([...chosen.pose.at, this.moving.floor], ([x, y]) => {
        last = this.moving.drag([x, y])
        this.events.shadows()
      }, () => {
        this.events.moved({ kind: 'piece', id: chosen.piece.id, pose: last })
      })
    }
    const handle = [...handles.list].sort((a, b) => away(a.at) - away(b.at) + (a.kind === 'between' ? 4 : 0) - (b.kind === 'between' ? 4 : 0))[0]
    const route = contents.routes.find((r) => r.id === editing.stream)
    if (handle !== undefined && route !== undefined && away(handle.at) < reach) {
      const points = corners(route)
      const { kind } = handle
      if (kind === 'between') points.splice(handle.index + 1, 0, handle.at)
      const index = kind === 'between' ? handle.index + 1 : handle.index
      let end = handle.at
      const draw = (): void => {
        const [first, last] = [route.points[0], route.points[route.points.length - 1]]
        if (first !== undefined && last !== undefined) contents.streams?.redraw({ ...route, points: [first, ...points, kind === 'end' ? end : last] })
      }
      return hold(handle.at, ([x, y]) => {
        end = [x, y, handle.at[2]]
        if (kind !== 'end') points[index] = end
        handle.at = end
        handles.show(null, [{ kind: 'corner', index: 0, at: end }])
        draw()
      }, () => {
        this.events.moved(kind === 'end' ? { kind: 'end', at: end } : { kind: 'route', id: route.id, points })
      })
    }
    const device = file.devices.find((d) => d.id === editing.device)
    const seen = contents.devices?.visible().find((d) => d.id === device?.id)
    if (device === undefined || seen === undefined || away(seen.at) > reach * 1.6) return null
    let last = { at: device.at, turn: device.turn }
    return hold(seen.at, ([x, y]) => {
      last = snap(this.model, device, [x, y, device.at[2]])
      contents.devices?.move(device.id, last.at, last.turn)
      const floor = seen.at[2] - device.at[2]
      handles.show([last.at[0], last.at[1], Math.min(floor, seen.at[2])], [])
      this.events.shadows()
    }, () => {
      this.events.moved({ kind: 'device', id: device.id, ...last })
    })
  }

  /** What was tapped: a device, else a stream, else the room under the finger. */
  private tap(e: PointerEvent): void {
    const { contents, viewer, events } = this
    const [x, y] = this.spot(e)
    if (contents.editing.on && contents.editing.furniture) {
      const piece = this.moving.under(viewer.rayAt(x, y))
      events.tap(piece === null ? null : `piece:${piece}`)
      return
    }
    const away = (p: Point3): number => viewer.distance(p, x, y)
    const closest = (list: { id: string; distance: number }[]): { id: string; distance: number } | undefined => list.sort((a, b) => a.distance - b.distance)[0]
    const device = closest((contents.devices?.visible() ?? []).map((d) => ({ id: d.id, distance: away(d.at) })))
    if (device !== undefined && device.distance < NEAR_DEVICE) {
      events.tap(`device:${device.id}`)
      return
    }
    const stream = closest((contents.streams?.visible() ?? []).map((s) => ({ id: s.id, distance: Math.min(...s.points.map(away)) })))
    if (stream !== undefined && stream.distance < NEAR_STREAM) {
      events.tap(`stream:${stream.id}`)
      return
    }
    const { level } = viewer
    if (level === undefined) {
      events.tap(null)
      return
    }
    const hit = viewer.rayAt(x, y).intersectPlane(new Plane(new Vector3(0, 1, 0), -level.floor), new Vector3())
    const room = hit === null ? undefined : level.rooms.find((r) => contains(r.outline, [hit.x, -hit.z]))
    events.tap(room === undefined ? null : `room:${room.id}`)
  }
}
