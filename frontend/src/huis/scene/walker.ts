import type { PerspectiveCamera, Vector3 } from 'three'

import { EYE, type Feet, type Start, type WalkMap } from '../model/walk'

/** Metres per second: at ease, and with Shift. */
const PACE = 1.7
const HURRY = 3
/** Radians per second with the arrow keys. */
const TURN = 1.9
const LOOK_UP = 1.35
/** A drag over the whole width turns this far. */
const DRAG = 2.6
const TAP_PX = 8
const TAP_MS = 450

const keys: Record<string, 'ahead' | 'back' | 'left' | 'right' | 'turn-left' | 'turn-right' | 'hurry'> = {
  KeyW: 'ahead', ArrowUp: 'ahead', KeyS: 'back', ArrowDown: 'back', KeyA: 'left', KeyD: 'right', ArrowLeft: 'turn-left', ArrowRight: 'turn-right', KeyQ: 'turn-left', KeyE: 'turn-right', ShiftLeft: 'hurry', ShiftRight: 'hurry',
}

/** Someone who walks through the house: turns keys, fingers and the joystick into steps and a view. */
export class Walker {
  feet: Feet
  yaw: number
  pitch = -0.06
  /** Height of the eyes; follows the feet softly on the stairs. */
  private eye: number
  private readonly held = new Set<string>()
  private readonly stick = { x: 0, y: 0 }
  /** Metres per second, ahead and to the right. */
  private readonly speed = { ahead: 0, right: 0 }
  private look: { id: number; x: number; y: number; from: { x: number; y: number; at: number }; tap: boolean } | null = null
  private stop: (() => void) | null = null

  constructor(readonly map: WalkMap, start: Start, private readonly wake: () => void) {
    this.feet = { x: start.x, y: start.y, z: start.z }
    this.yaw = start.yaw
    this.eye = start.z + EYE
  }

  /** Follows the keyboard, and fingers or the mouse on the picture and its names. */
  listen(canvas: HTMLElement, names: HTMLElement, tap: (x: number, y: number) => void): void {
    const press = (e: PointerEvent): void => {
      if (this.look !== null || e.button !== 0) return
      this.look = { id: e.pointerId, x: e.clientX, y: e.clientY, from: { x: e.clientX, y: e.clientY, at: performance.now() }, tap: true }
    }
    const drag = (e: PointerEvent): void => {
      const { look } = this
      if (look?.id !== e.pointerId) return
      if (look.tap && Math.hypot(e.clientX - look.from.x, e.clientY - look.from.y) < TAP_PX) return
      look.tap = false
      const size = Math.max(480, Math.min(canvas.clientWidth, 1100))
      // The picture sticks to the finger.
      this.yaw += ((e.clientX - look.x) / size) * DRAG
      this.pitch = Math.max(-LOOK_UP, Math.min(LOOK_UP, this.pitch + ((e.clientY - look.y) / size) * DRAG))
      look.x = e.clientX
      look.y = e.clientY
      this.wake()
    }
    const lift = (e: PointerEvent): void => {
      const { look } = this
      if (look?.id !== e.pointerId) return
      this.look = null
      // A name is a button of its own.
      if (e.type !== 'pointerup' || !look.tap || e.target !== canvas || performance.now() - look.from.at > TAP_MS) return
      const box = canvas.getBoundingClientRect()
      tap(e.clientX - box.left, e.clientY - box.top)
    }
    const down = (e: KeyboardEvent): void => {
      if (e.ctrlKey || e.metaKey || e.altKey || (e.target instanceof Element && e.target.closest('input, select, textarea, [role="slider"]') !== null)) return
      const key = keys[e.code]
      if (key === undefined) return
      if (key !== 'hurry') e.preventDefault()
      this.held.add(e.code)
      this.wake()
    }
    const up = (e: KeyboardEvent): void => {
      this.held.delete(e.code)
    }
    const away = (): void => {
      this.held.clear()
      this.look = null
      this.steer(0, 0)
    }
    canvas.addEventListener('pointerdown', press)
    names.addEventListener('pointerdown', press)
    window.addEventListener('pointermove', drag)
    window.addEventListener('pointerup', lift)
    window.addEventListener('pointercancel', lift)
    window.addEventListener('keydown', down)
    window.addEventListener('keyup', up)
    window.addEventListener('blur', away)
    this.stop = () => {
      canvas.removeEventListener('pointerdown', press)
      names.removeEventListener('pointerdown', press)
      window.removeEventListener('pointermove', drag)
      window.removeEventListener('pointerup', lift)
      window.removeEventListener('pointercancel', lift)
      window.removeEventListener('keydown', down)
      window.removeEventListener('keyup', up)
      window.removeEventListener('blur', away)
    }
  }

  leave(): void {
    this.stop?.()
    this.stop = null
  }

  /** The joystick: right and ahead, from -1 to 1. */
  steer(x: number, y: number): void {
    this.stick.x = x
    this.stick.y = y
    this.wake()
  }

  private is(name: (typeof keys)[string]): number {
    return [...this.held].some((code) => keys[code] === name) ? 1 : 0
  }

  /** Walks on; false when standing still. */
  step(seconds: number): boolean {
    let [ahead, right] = [this.stick.y + this.is('ahead') - this.is('back'), this.stick.x + this.is('right') - this.is('left')]
    const long = Math.hypot(ahead, right)
    if (long > 1) [ahead, right] = [ahead / long, right / long]
    const pace = this.is('hurry') === 1 ? HURRY : PACE
    const soft = 1 - Math.exp(-seconds * 11)
    const { speed } = this
    speed.ahead += (ahead * pace - speed.ahead) * soft
    speed.right += (right * pace - speed.right) * soft
    const turning = this.is('turn-left') - this.is('turn-right')
    this.yaw += turning * TURN * seconds
    const goes = Math.hypot(speed.ahead, speed.right) > 0.02
    if (goes) {
      const [cos, sin] = [Math.cos(this.yaw), Math.sin(this.yaw)]
      this.feet = this.map.move(this.feet, (cos * speed.ahead + sin * speed.right) * seconds, (sin * speed.ahead - cos * speed.right) * seconds)
    } else speed.ahead = speed.right = 0
    const goal = this.feet.z + EYE
    const climbs = Math.abs(goal - this.eye) > 0.002
    this.eye = climbs ? this.eye + (goal - this.eye) * (1 - Math.exp(-seconds * 10)) : goal
    return goes || climbs || turning !== 0
  }

  /** Puts the camera behind the eyes, and `target` a little ahead of it. */
  see(camera: PerspectiveCamera, target: Vector3): void {
    camera.position.set(this.feet.x, this.eye, -this.feet.y)
    const flat = Math.cos(this.pitch)
    target.set(Math.cos(this.yaw) * flat, Math.sin(this.pitch), -Math.sin(this.yaw) * flat).multiplyScalar(AHEAD).add(camera.position)
  }
}
/** How far ahead the camera looks: also what it turns around after the walk. */
const AHEAD = 3

/** Wide enough to see a room from inside it, on a wide and on an upright screen; in degrees from top to bottom. */
export function eyeAngle(aspect: number): number {
  const across = (Math.atan(Math.tan((27 * Math.PI) / 180) / aspect) * 360) / Math.PI
  return Math.min(80, Math.max(60, across))
}
