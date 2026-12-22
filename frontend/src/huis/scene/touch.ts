/**
 * Two hands' worth of gestures for the camera, as plain numbers: one finger turns or tilts, two fingers hold the floor.
 * One finger keeps to the direction it started in, so turning does not tilt along the way. After two fingers the last
 * one does nothing until it is lifted: letting go of a pinch never swings the house.
 */
export interface TouchActions {
  /** Part of the width and of the height that one finger moved. */
  turn: (across: number, down: number) => void
  /** Speed of the finger when it let go, per second, in the same measure. */
  fling: (across: number, down: number) => void
  /** Two fingers take hold of what lies between them. */
  hold: (x: number, y: number) => void
  /** Their middle now, how much further apart they are than when they took hold, and how far they turned (radians, clockwise). */
  carry: (x: number, y: number, zoom: number, twist: number) => void
}
interface Spot { x: number; y: number }

/** Before this a finger is a tap (pixels). */
const TAP = 8
/** How much more one way than the other counts as only that way. */
const STRAIGHT = 1.4
/** So far off its line the finger clearly wants both. */
const ASTRAY = 44
const PINCH = 0.05
const TWIST = 0.16

export class Touch {
  private readonly fingers = new Map<number, Spot>()
  private mode: 'none' | 'wait' | 'turn' | 'tilt' | 'free' | 'two' | 'spent' = 'none'
  private from: Spot = { x: 0, y: 0 }
  private last: Spot & { at: number } = { x: 0, y: 0, at: 0 }
  private speed: Spot = { x: 0, y: 0 }
  /** How the two fingers stood when they took hold; the zoom and the twist only count once they are meant. */
  private pair = { apart: 1, angle: 0, zoom: false, twist: false, turned: 0 }

  constructor(private readonly size: () => { width: number; height: number }, private readonly act: TouchActions) {}

  get busy(): boolean {
    return this.fingers.size > 0
  }

  /** The first finger of a new touch: whatever was still down has gone unnoticed. */
  reset(): void {
    this.fingers.clear()
    this.mode = 'none'
  }

  down(id: number, x: number, y: number, at: number): void {
    this.fingers.set(id, { x, y })
    if (this.fingers.size === 1) {
      this.mode = 'wait'
      this.from = { x, y }
      this.last = { x, y, at }
      this.speed = { x: 0, y: 0 }
    } else if (this.fingers.size === 2 && this.mode !== 'spent') {
      const { middle, apart, angle } = this.measure()
      this.mode = 'two'
      this.pair = { apart, angle, zoom: false, twist: false, turned: 0 }
      this.act.hold(middle.x, middle.y)
    } else this.mode = 'spent'
  }

  move(id: number, x: number, y: number, at: number): void {
    const finger = this.fingers.get(id)
    if (finger === undefined) return
    finger.x = x
    finger.y = y
    if (this.mode === 'two') this.carry()
    else if (this.mode !== 'none' && this.mode !== 'spent') this.steer(x, y, at)
  }

  up(id: number, at: number): void {
    if (!this.fingers.delete(id)) return
    const { width, height } = this.size()
    // A finger that rested before it let go leaves the house where it is.
    if ((this.mode === 'turn' || this.mode === 'tilt' || this.mode === 'free') && at - this.last.at < 50) this.act.fling(this.speed.x / width, this.speed.y / height)
    this.mode = this.fingers.size === 0 ? 'none' : 'spent'
  }

  private steer(x: number, y: number, at: number): void {
    const [dx, dy] = [x - this.from.x, y - this.from.y]
    if (this.mode === 'wait') {
      if (Math.hypot(dx, dy) < TAP) return
      this.mode = Math.abs(dx) > Math.abs(dy) * STRAIGHT ? 'turn' : Math.abs(dy) > Math.abs(dx) * STRAIGHT ? 'tilt' : 'free'
      this.last = { x, y, at }
      return
    }
    if ((this.mode === 'turn' && Math.abs(dy) > ASTRAY && Math.abs(dy) > Math.abs(dx) / 2) || (this.mode === 'tilt' && Math.abs(dx) > ASTRAY && Math.abs(dx) > Math.abs(dy) / 2)) this.mode = 'free'
    const { width, height } = this.size()
    const across = this.mode === 'tilt' ? 0 : x - this.last.x
    const down = this.mode === 'turn' ? 0 : y - this.last.y
    const seconds = Math.max(0.004, (at - this.last.at) / 1000)
    this.speed = { x: this.speed.x * 0.5 + (across / seconds) * 0.5, y: this.speed.y * 0.5 + (down / seconds) * 0.5 }
    this.last = { x, y, at }
    this.act.turn(across / width, down / height)
  }

  private measure(): { middle: Spot; apart: number; angle: number } {
    const [a = { x: 0, y: 0 }, b = a] = [...this.fingers.values()]
    return { middle: { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }, apart: Math.max(1, Math.hypot(b.x - a.x, b.y - a.y)), angle: Math.atan2(b.y - a.y, b.x - a.x) }
  }

  private carry(): void {
    const { pair } = this
    const { middle, apart, angle } = this.measure()
    const zoom = apart / pair.apart
    if (!pair.zoom && Math.abs(zoom - 1) > PINCH) {
      pair.zoom = true
      pair.apart = apart
    }
    const twist = Math.atan2(Math.sin(angle - pair.angle), Math.cos(angle - pair.angle))
    if (!pair.twist && Math.abs(twist) > TWIST) {
      pair.twist = true
      pair.angle = angle
    }
    // Added up in small steps, so more than half a turn works too.
    if (pair.twist) {
      const step = Math.atan2(Math.sin(angle - pair.angle), Math.cos(angle - pair.angle))
      pair.turned += step
      pair.angle = angle
    }
    this.act.carry(middle.x, middle.y, pair.zoom ? apart / pair.apart : 1, pair.turned)
  }
}
