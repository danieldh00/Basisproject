import { Color, DirectionalLight, Fog, Vector2, Vector3, type Camera, type Scene, type WebGLRenderer } from 'three'

import { calmAir, type Air, type Sky } from '../model/air'
import type { HouseModel } from '../model/schema'
import { skyward } from '../model/sky'
import { ALONE, LIVE } from './finish'
import { lookFor } from './look'
import type { WeatherUniforms } from './parts'
import { Dome } from './sky'

const RAD = Math.PI / 180
/** The soft light is worked out again at most this often while the sky changes. */
const SHINE_SECONDS = 0.16
/** An open floor in the dark gets this much more light. */
const BRIGHTER = 0.25
const LESS_BLUE = 0.62
const around = (from: number, to: number): number => ((((to - from) % 360) + 540) % 360) - 180
/** So small a step of the sun or moon, in degrees, is taken at once: gliding there costs many drawings for nothing. */
const SMALL_STEP = 1.5
const numbers = ['clouds', 'rain', 'snow', 'wet', 'white', 'fog', 'wind'] as const

const close = (x: number, y: number, by: number): boolean => Math.abs(around(x, y)) < by

function sameAir(a: Sky, b: Sky): boolean {
  return a.air.thunder === b.air.thunder && close(a.air.from, b.air.from, 5) && numbers.every((key) => Math.abs(a.air[key] - b.air[key]) < (key === 'wind' ? 0.2 : 0.01))
}

/** No eye sees the difference between these two. */
function alike(a: Sky, b: Sky): boolean {
  return close(a.sun.azimuth, b.sun.azimuth, 0.25) && close(a.sun.elevation, b.sun.elevation, 0.15) && close(a.moon.azimuth, b.moon.azimuth, 0.5) && close(a.moon.elevation, b.moon.elevation, 0.3) && sameAir(a, b)
}

/** The same weather a minute or two later. */
function almost(a: Sky, b: Sky): boolean {
  return [[a.sun, b.sun], [a.moon, b.moon]].every(([x, y]) => x !== undefined && y !== undefined && close(x.azimuth, y.azimuth, SMALL_STEP) && close(x.elevation, y.elevation, SMALL_STEP)) && sameAir(a, b)
}

/** Everything that comes from above: sun or moon, sky, haze, clouds and wind. It glides from one moment to the next. */
export class Firmament {
  readonly air: Air = { ...calmAir }
  /** How dark it is, 0 to 1. */
  night = 0
  /** The colour of the far distance, for the page around the picture. */
  haze = ''
  /** Where the wind blows to in the scene (x and z), in metres per second. */
  readonly wind = new Vector2()

  private readonly dome: Dome
  private readonly light = new DirectionalLight()
  private readonly now = { azimuth: 200, elevation: 40, moonAzimuth: 0, moonElevation: -30, lit: 0.5, waxing: true }
  private goal: Sky | null = null
  private settled = false
  /** The next step goes there at once. */
  private atOnce = false
  private due = true
  private since = 1
  private ambient = 1
  /** The light of the sky itself, as it falls on a window. */
  readonly skylight = new Color()
  /** The sun as it falls on the house; nothing at night. */
  readonly sunlight = new Color(0, 0, 0)
  private drift = 0
  /** Whether the last `step` moved the lamp that throws the shadows. */
  shifted = true
  private flash = { at: 6, left: 0 }
  private open = false
  private readonly middle: Vector3
  private readonly reach: number

  constructor(renderer: WebGLRenderer, private readonly scene: Scene, private readonly weather: WeatherUniforms, model: HouseModel, shadows: number) {
    this.dome = new Dome(renderer)
    const { x, y } = model.outside.ground
    this.facing = model.outside.facing
    this.reach = Math.hypot(x[1] - x[0], y[1] - y[0]) / 2 + (shadows < 4096 ? 9 : 18)
    this.middle = new Vector3((x[0] + x[1]) / 2, 2, -(y[0] + y[1]) / 2)
    const { shadow, target } = this.light
    target.position.copy(this.middle)
    this.light.castShadow = true
    this.light.layers.enable(ALONE)
    // Three.js prepares every material again when a drawing sees other lights than the one before it.
    this.light.layers.enable(LIVE)
    shadow.mapSize.set(shadows, shadows)
    shadow.normalBias = 0.025
    shadow.bias = -0.0004
    shadow.radius = 2.4
    Object.assign(shadow.camera, { left: -this.reach, right: this.reach, top: this.reach, bottom: -this.reach, near: 1, far: this.reach * 5 })
    scene.add(this.dome.mesh, this.light, target)
  }

  private readonly facing: number

  /** Another sky to go to; false when nobody would see the difference. `atOnce`: without gliding there. */
  aim(sky: Sky, atOnce: boolean): boolean {
    // The sun creeps on with every answer of the server; drawing the whole sky again waits until it can be seen.
    if (this.settled && this.goal !== null && alike(this.goal, sky)) return false
    this.atOnce = atOnce || (this.settled && this.goal !== null && almost(this.goal, sky))
    this.goal = sky
    this.settled = false
    return true
  }

  /** Where the sun stands in the picture, in degrees. */
  get sun(): { azimuth: number; elevation: number } {
    return { azimuth: ((this.now.azimuth % 360) + 360) % 360, elevation: this.now.elevation }
  }

  /** Whether the weather itself keeps the picture moving; on a phone the leaves hang still while nobody turns the house. */
  moves(leaves: boolean): boolean {
    const { air } = this
    return air.rain > 0.01 || air.snow > 0.01 || (leaves && air.wind > 0.8) || air.thunder
  }

  /** Moves on by a frame; true while the light changes. `jump` goes there at once, `open` is a floor seen from above. */
  step(seconds: number, jump: boolean, open: boolean): boolean {
    this.shifted = false
    if (!jump) this.weather.uTime.value = (this.weather.uTime.value + seconds) % 7200
    this.drift = (this.drift + seconds * (0.002 + this.air.wind * 0.0012)) % 1000
    this.dome.set('uDrift', this.drift)
    this.since += seconds
    if (open !== this.open) {
      this.open = open
      this.due = true
    }
    const changed = !this.settled && this.goal !== null
    const atOnce = jump || (changed && this.atOnce)
    if (changed) this.glide(seconds, atOnce)
    this.lightning(seconds, jump)
    if (changed || this.due) this.paint(atOnce)
    this.scene.environmentIntensity = this.ambient * (1 + (open ? BRIGHTER * this.night : 0)) + this.flash.left * 3
    return changed || this.due || this.flash.left > 0
  }

  private glide(seconds: number, jump: boolean): void {
    const { goal, now, air } = this
    if (goal === null) return
    let far = 0
    const near = (from: number, to: number, rate: number, scale: number): number => {
      const next = jump ? to : from + (to - from) * (1 - Math.exp(-seconds * rate))
      if (Math.abs(to - next) < scale * 0.004) return to
      far = Math.max(far, Math.abs(to - next) / scale)
      return next
    }
    now.azimuth += near(0, around(now.azimuth, goal.sun.azimuth), 7, 25)
    now.elevation = near(now.elevation, goal.sun.elevation, 7, 25)
    now.moonAzimuth += near(0, around(now.moonAzimuth, goal.moon.azimuth), 7, 25)
    now.moonElevation = near(now.moonElevation, goal.moon.elevation, 7, 25)
    now.lit = goal.moon.lit
    now.waxing = goal.moon.waxing
    for (const key of numbers) air[key] = near(air[key], goal.air[key], 2.2, key === 'wind' ? 10 : 1)
    air.from = goal.air.from
    air.thunder = goal.air.thunder
    this.settled = far === 0
  }

  private lightning(seconds: number, still: boolean): void {
    const { flash } = this
    if (!this.air.thunder || still) {
      flash.left = 0
    } else {
      flash.at -= seconds
      flash.left = Math.max(0, flash.left - seconds * 3.2)
      if (flash.at < 0) {
        flash.at = 7 + Math.random() * 9
        flash.left = 0.55
      }
    }
    this.dome.set('uFlash', flash.left)
  }

  private paint(jump: boolean): void {
    const { now, air } = this
    const look = lookFor(now.elevation, air)
    const sun = new Vector3(...skyward({ azimuth: now.azimuth, elevation: now.elevation }, this.facing))
    const moon = new Vector3(...skyward({ azimuth: now.moonAzimuth, elevation: now.moonElevation }, this.facing))
    this.night = look.night
    this.dome.set('uClouds', Math.max(air.clouds, air.fog))
    this.dome.set('uLit', now.lit)
    this.dome.set('uWaxing', now.waxing ? 1 : 0)
    this.dome.paint(look, sun, moon)
    this.haze = look.horizon.getStyle()
    const { fog } = this.scene
    if (fog instanceof Fog) fog.color.copy(look.horizon)

    // One lamp throws the shadows: the sun, or after dusk the moon.
    const moonlit = now.elevation < -3.5 && now.moonElevation > 3
    const from = moonlit ? { azimuth: now.moonAzimuth, elevation: now.moonElevation } : { azimuth: now.azimuth, elevation: now.elevation }
    // A lamp right on the horizon would draw shadows without end.
    const way = new Vector3(...skyward({ ...from, elevation: Math.max(5, from.elevation) }, this.facing))
    const at = this.middle.clone().addScaledVector(way, this.reach * 2)
    if (!at.equals(this.light.position)) {
      this.light.position.copy(at)
      this.shifted = true
    }
    // In the dark an open floor still has to be readable, like a map under a lamp: neutral light instead of the blue of the night.
    const lamp = this.open ? look.night : 0
    const night = look.top.clone().add(look.side)
    if (lamp > 0) {
      look.top.lerp(new Color(0.5, 0.47, 0.42), lamp)
      look.side.lerp(new Color(0.42, 0.38, 0.33), lamp)
      look.ground.lerp(new Color(0.2, 0.18, 0.16), lamp)
    }
    // Outside it stays night. The eye takes the blue of it on a white gutter or a brick for paint, so part of that goes.
    const grey = night.r * 0.3 + night.g * 0.55 + night.b * 0.15
    const seen = night.clone().lerp(new Color(grey, grey, grey), LESS_BLUE * look.night)
    const lit = look.top.clone().add(look.side).multiplyScalar(1 + BRIGHTER * lamp)
    this.weather.uOutside.value.set(seen.r / lit.r, seen.g / lit.g, seen.b / lit.b)
    this.light.color.copy(moonlit ? new Color('#9dbcf2') : look.sun)
    this.light.intensity = moonlit ? 0.75 * now.lit * Math.min(1, (now.moonElevation - 3) / 8) * Math.min(1, (-3.5 - now.elevation) / 3) * (1 - Math.max(air.clouds, air.fog) * 0.9) : look.strength

    const strength = Math.min(1, air.wind / 14)
    const to = (air.from + 180 - this.facing) * RAD
    this.wind.set(Math.sin(to), -Math.cos(to)).multiplyScalar(air.wind)
    this.weather.uWind.value.set(Math.sin(to), -Math.cos(to)).multiplyScalar(0.012 + 0.16 * strength)
    if (air.wind < 0.3) this.weather.uWind.value.set(0, 0)
    if (moonlit) this.light.intensity *= 1 - 0.6 * lamp
    this.sunlight.copy(this.light.color).multiplyScalar(moonlit ? 0 : this.light.intensity)
    this.weather.uNight.value = look.night
    this.weather.uWet.value = air.wet
    this.weather.uSnow.value = air.white
    this.ambient = look.ambient
    this.skylight.copy(look.side).multiplyScalar(look.ambient)
    this.due = true
    if (this.since < SHINE_SECONDS && !jump) return
    this.since = 0
    this.due = false
    this.dome.shine(look, sun, this.scene)
  }

  /** Keeps the sky around the viewer, and the haze behind the house. */
  follow(camera: Camera, target: Vector3): void {
    this.dome.mesh.position.copy(camera.position)
    const { fog } = this.scene
    const away = camera.position.distanceTo(target)
    if (!(fog instanceof Fog)) return
    const thick = this.air.fog
    fog.near = (away + 45) * (1 - thick) + away * 0.5 * thick
    fog.far = away + 125 * (1 - thick) + 26 * thick
  }

  reset(): void {
    this.dome.reset()
    this.due = true
    this.since = 1
  }

  dispose(): void {
    this.dome.dispose()
    this.light.dispose()
  }
}
