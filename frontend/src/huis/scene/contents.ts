import type { PerspectiveCamera, Scene } from 'three'

import type { Device, HouseDevices } from '../model/devices'
import { corners, routes, type Route } from '../model/routes'
import type { HouseModel } from '../model/schema'
import { Devices } from './devices'
import { LIVE } from './finish'
import { Handles, type Handle } from './handles'
import { Streams } from './streams'
import type { Editing, HouseNow } from './view'
import type { Viewer } from './viewer'

/** What stands in the house and can be moved: the devices, the power streams between them and the handles of the edit mode. */
export class Contents {
  readonly handles = new Handles()
  file: HouseDevices | null = null
  routes: Route[] = []
  devices: Devices | null = null
  streams: Streams | null = null
  /** What a lifelike room draws itself; also true for the devices of the next list. */
  private elsewhere: (device: Device) => boolean = () => false
  editing: Editing = { on: false, device: null, stream: null, piece: null, furniture: false, together: true }

  constructor(private readonly scene: Scene, private readonly model: HouseModel, private readonly viewer: Viewer, private readonly calm: boolean, private readonly indoors: number[]) {
    scene.add(this.handles.group)
  }

  /** Another list of devices, or other places for them. */
  furnish(file: HouseDevices): void {
    this.file = file
    for (const part of [this.devices, this.streams]) {
      if (part === null) continue
      this.scene.remove(part.group)
      part.dispose()
    }
    this.routes = routes(this.model, file)
    this.devices = new Devices(this.model, file, this.calm, this.indoors)
    this.streams = new Streams(this.routes)
    this.scene.add(this.devices.group, this.streams.group)
    this.streams.group.traverse((o) => {
      o.layers.set(LIVE)
    })
    this.resize()
    this.devices.leave(this.elsewhere)
    this.devices.arrange(this.editing.on && !this.editing.furniture)
    this.open()
  }

  /** These devices are drawn elsewhere, so not a second time here. */
  leave(elsewhere: (device: Device) => boolean): void {
    this.elsewhere = elsewhere
    this.devices?.leave(elsewhere)
  }

  resize(): void {
    const { width, height } = this.viewer
    this.streams?.resize(width, height)
  }

  update(now: HouseNow): void {
    this.devices?.update(now.devices, now.rooms, now.tint)
    this.streams?.update(now.streams)
    this.streams?.through(now.ghost)
  }

  edit(editing: Editing): void {
    this.editing = editing
    this.devices?.arrange(editing.on && !editing.furniture)
    this.hold()
  }

  /** Shows what belongs to the level that is open now. */
  open(): void {
    const { shown, level, view } = this.viewer
    this.devices?.open(shown)
    // The ground floor also shows what lies in the crawl space.
    this.streams?.between(level === undefined ? null : [view.level === 0 ? -100 : level.floor - 0.1, level.floor + level.ceiling + 0.2])
    this.hold()
  }

  /** Puts the ring and the dots on what is chosen in the edit mode. */
  private hold(): void {
    const { on, device: id, stream } = this.editing
    const device = on ? this.file?.devices.find((d) => d.id === id && d.placed) : undefined
    const floor = this.model.levels.find((l) => l.id === device?.level)?.floor ?? 0
    const seen = device !== undefined && (this.devices?.visible().some((d) => d.id === device.id) ?? false)
    const route = on ? this.routes.find((r) => r.id === stream) : undefined
    this.streams?.hold(route?.id ?? null)
    const list: Handle[] = []
    if (route !== undefined) {
      const all = corners(route)
      all.forEach((at, index) => {
        const next = all[index + 1]
        list.push({ kind: 'corner', index, at })
        if (next !== undefined && Math.hypot(next[0] - at[0], next[1] - at[1]) > 0.6 && Math.abs(next[2] - at[2]) < 0.2) {
          list.push({ kind: 'between', index, at: [(at[0] + next[0]) / 2, (at[1] + next[1]) / 2, (at[2] + next[2]) / 2] })
        }
      })
      const end = route.points[route.points.length - 1]
      if (route.kind === 'unmeasured' && end !== undefined) list.push({ kind: 'end', index: 0, at: end })
    }
    const { level, view } = this.viewer
    const here = (z: number): boolean => level === undefined || (z >= (view.level === 0 ? -100 : level.floor - 0.1) && z <= level.floor + level.ceiling + 0.2)
    this.handles.show(seen ? [device.at[0], device.at[1], floor + Math.min(0, device.at[2])] : null, list.filter((h) => here(h.at[2])))
  }

  /** The handles keep their size on the screen. */
  fit(camera: PerspectiveCamera): void {
    if (this.editing.on) this.handles.fit(camera)
  }

  dispose(): void {
    this.handles.dispose()
    this.devices?.dispose()
    this.streams?.dispose()
  }
}
