import type { DeviceNow } from '../model/live'
import type { Sky } from '../model/air'
import type { FurnishedRoom, Pose } from '../model/furniture'
import type { Point3 } from '../model/schema'
import type { StreamNow } from './streams'

/** What the page tells the 3D house, and what it hears back (`HouseScene.ts`). */
export interface HouseView {
  /** Index of the open level, or null for the whole house from outside. */
  level: number | null
  /** Room the camera is at, by id. */
  room: string | null
  /** The whole house cut through and seen from the side: from the left (-1) or the right (1). */
  cut?: -1 | 1 | null
  /** Device the camera is at, by id. */
  device?: string | null
}
/** Everything live in the scene, worked out by the page. */
export interface HouseNow {
  devices: Map<string, DeviceNow>
  rooms: Map<string, { temperature: number | null; motion: boolean }>
  streams: Map<string, StreamNow>
  /** The people who are known to be at home at this moment. */
  home: ReadonlySet<string>
  tint: boolean
  /** Energy view: the house becomes see-through. */
  ghost: boolean
  /** Sun, moon and weather of the moment that is shown. */
  sky: Sky
  /** The curtains and blinds are drawn open. */
  open: boolean
}
export interface Label {
  id: string
  x: number
  y: number
  visible: boolean
}
/** Space the page needs for its own panels, in CSS pixels. */
export interface Insets {
  top: number
  right: number
  bottom: number
  left: number
}
export type Move =
  | { kind: 'device'; id: string; at: Point3; turn: number }
  | { kind: 'route'; id: string; points: Point3[] }
  /** Where "Niet gemeten" ends. */
  | { kind: 'end'; at: Point3 }
  | { kind: 'piece'; id: string; pose: Pose }
/** The edit mode: which device, stream or piece of furniture can be dragged now. */
export interface Editing {
  on: boolean
  device: string | null
  stream: string | null
  piece: string | null
  /** Taps are for the furniture, not for the devices. */
  furniture: boolean
  /** The chairs go where their table goes. */
  together: boolean
}
export interface HouseSceneEvents {
  ready: () => void
  /** The colour of the horizon, whenever it changes. */
  haze: (colour: string) => void
  /** Where rooms, devices and streams are on the screen; ids look like `room:hal`, `device:lamp` or `stream:solar`. */
  labels: (labels: Label[]) => void
  /** What was tapped, with the same kind of id; null for nothing. */
  tap: (id: string | null) => void
  /** A device or a corner of a stream was dropped somewhere else in the edit mode. */
  moved: (move: Move) => void
  /** The rooms with furniture that can be moved; again when there is one more. */
  furnished: (rooms: FurnishedRoom[]) => void
  /** The browser dropped the 3D context (true), or gave it back (false). */
  lost: (lost: boolean) => void
  /** A floor was asked for, and its rooms are still being made ready. */
  waiting: (waiting: boolean) => void
}
