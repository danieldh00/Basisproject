import {
  AdditiveBlending, BufferAttribute, BufferGeometry, CanvasTexture, Color, EquirectangularReflectionMapping, Group, LinearFilter, LinearMipmapLinearFilter, Mesh, PMREMGenerator, RepeatWrapping, Sprite, SpriteMaterial, SRGBColorSpace, Texture,
  type Camera, type IUniform, type MeshDepthMaterial, type MeshStandardMaterial, type Object3D, type Scene, type Vector2, type WebGLRenderer, type WebGLRenderTarget,
} from 'three'

import type { Device } from '../model/devices'
import { corners, directions, leftOut, readRoom, readShapes, words, type Files, type LifelikeRoom } from '../model/lifelike'
import { lightOf, type RoomLight, type RoomMoment } from '../model/lifelikeLight'
import type { DeviceNow } from '../model/live'
import type { HouseModel, Point2 } from '../model/schema'
import { pauses } from './breath'
import { coreMesh } from './core'
import { dress, lifelikeUniforms, MAX_SOURCES, shadowOf, type LifelikeUniforms } from './lifelikeSkin'
import { LightMix } from './mix'

/** So many places of the sun stay in the memory of the graphics card. */
const KEPT_SUNS = 8
/** So many pictures of a room are unpacked at the same time. */
const UNPACKED_AT_ONCE = 4
/** How fast the room comes and walls go, per second. */
const PACE = 7

/** What the sky does at this moment, from `Firmament`. */
export interface Above {
  azimuth: number
  elevation: number
  clouds: number
  /** The sun as the house gets it, so the room can make its own of it. */
  sunlight: Color
}

/**
 * One room of the house as it really looks (ADR 0092). All light except the sun itself was worked out beforehand: this
 * only adds the pictures up for the lamps, the hour and the weather of now. The house around it leaves out what this draws.
 */
export class Lifelike {
  readonly group = new Group()
  private readonly uniforms: LifelikeUniforms
  private readonly cast: { value: number[] }
  private readonly geometries: BufferGeometry[] = []
  private readonly materials = new Map<string, MeshStandardMaterial>()
  private readonly shadow: MeshDepthMaterial
  private readonly pictures = new Map<string, Texture>()
  private readonly suns = new Map<string, Texture>()
  private readonly halos: { lamp: number; sprite: Sprite }[] = []
  private readonly shine = soft()
  private core: ReturnType<typeof coreMesh> | null = null
  private readonly mix: LightMix
  private readonly mirror: LightMix
  private readonly blur: PMREMGenerator
  private around: WebGLRenderTarget | null = null
  private wanted = false
  /** It came while its floor was open already: only then the house and the room pass into each other. */
  private late = false
  /** The stairs to the next floor stand here, so from there one looks down into it. */
  private stairwell = false
  /** The whole house is open from the side. */
  private cut = false
  /** It only shows through the stairwell now. */
  private below = false
  /** Its floor opens in a moment: the light is made ready for it. */
  awaited = false
  private out: boolean[] = []
  private lamps: number[]
  private moment: RoomMoment | null = null
  private known = ''
  private working = false
  private lit = false
  private gone = false
  private sun: RoomLight['sun'] = [0, 0, 0]

  private constructor(private readonly renderer: WebGLRenderer, readonly room: LifelikeRoom, private readonly files: Files, readonly floor: number, size: number, private readonly changed: () => void, uCut: IUniform<Vector2>) {
    this.uniforms = lifelikeUniforms(room, uCut)
    this.cast = { value: this.uniforms.uSeen.value.map(() => 1) }
    this.shadow = shadowOf(this.cast)
    this.mix = new LightMix(renderer, size, size)
    this.uniforms.uLight.value = this.mix.target.texture
    this.mirror = new LightMix(renderer, 512, 256)
    this.mirror.target.texture.mapping = EquirectangularReflectionMapping
    this.blur = new PMREMGenerator(renderer)
    this.lamps = room.lights.map(() => 0)
    this.group.position.y = floor
    this.group.visible = false
  }

  /** Builds the room from its files; null when it is not wanted any more by then. */
  static async build(renderer: WebGLRenderer, files: Files, house: HouseModel, small: boolean, changed: () => void, gone: () => boolean, uCut: IUniform<Vector2>): Promise<Lifelike | null> {
    const room = readRoom(files)
    const level = house.levels[room.level]
    if (level === undefined || typeof DecompressionStream === 'undefined') return null
    const shapes = await readShapes(files)
    if (gone()) return null
    const result = new Lifelike(renderer, room, files, level.floor, small ? 1024 : 2048, changed, uCut)
    try {
      await result.load(small ? 4 : 8)
      await result.shape(shapes)
      const core = coreMesh(level, house.roof)
      result.stairwell = level.stairs.some(({ x, y }) => room.boxes.some((b) => between((x[0] + x[1]) / 2, b.x) && between((y[0] + y[1]) / 2, b.y)))
      result.group.add(core)
      result.core = core
    } catch (e) {
      result.dispose()
      throw e
    }
    if (gone()) {
      result.dispose()
      return null
    }
    return result
  }

  private async picture(name: string): Promise<Texture> {
    const bytes = this.files.get(name)
    if (bytes === undefined) throw new Error(`Kamerbestand zonder ${name}.`)
    const image = await createImageBitmap(new Blob([bytes], { type: 'image/webp' }), { imageOrientation: 'flipY', premultiplyAlpha: 'none', colorSpaceConversion: 'none' })
    const texture = new Texture(image)
    texture.flipY = false
    texture.generateMipmaps = false
    texture.minFilter = texture.magFilter = LinearFilter
    texture.needsUpdate = true
    texture.onUpdate = () => {
      image.close()
      texture.onUpdate = null
    }
    return texture
  }

  private async load(anisotropy: number): Promise<void> {
    const { room, pictures } = this
    const light = new Set([...room.lights.flatMap((l) => [l.map, l.env]), room.sky.map, room.sky.env, room.top.map])
    const pause = pauses()
    // On the graphics card one by one: all of them at once would hold up the first picture of the room.
    const send = async (texture: Texture): Promise<void> => {
      await pause()
      if (!this.gone) this.renderer.initTexture(texture)
    }
    for (const [name, texture] of await Promise.all([...light].map(async (name) => [name, await this.picture(name)] as const))) {
      pictures.set(name, texture)
      await send(texture)
    }
    const make = async (name: string, coloured: boolean, repeat?: [number, number]): Promise<void> => {
      const key = keyOf(name, coloured, repeat)
      const texture = await this.picture(name)
      if (coloured) texture.colorSpace = SRGBColorSpace
      texture.wrapS = texture.wrapT = RepeatWrapping
      texture.generateMipmaps = true
      texture.minFilter = LinearMipmapLinearFilter
      texture.anisotropy = Math.min(anisotropy, this.renderer.capabilities.getMaxAnisotropy())
      if (repeat !== undefined) texture.repeat.set(...repeat)
      pictures.set(key, texture)
      await send(texture)
    }
    // A few at a time: a phone has no room for all of them unpacked at once.
    const jobs = new Map<string, () => Promise<void>>()
    const ask = (name: string | undefined, coloured: boolean, repeat?: [number, number]): void => {
      if (name !== undefined) jobs.set(keyOf(name, coloured, repeat), () => make(name, coloured, repeat))
    }
    for (const m of Object.values(room.materials)) {
      ask(m.map, true)
      ask(m.normal, false, m.grain)
      ask(m.shine, false)
    }
    const waiting = [...jobs.values()]
    const work = async (): Promise<void> => {
      for (let job = waiting.shift(); job !== undefined && !this.gone; job = waiting.shift()) await job()
    }
    await Promise.all(Array.from({ length: UNPACKED_AT_ONCE }, work))
    for (const [name, m] of Object.entries(room.materials)) {
      const material = dress(name, m, this.uniforms, (n, coloured, repeat) => pictures.get(keyOf(n, coloured, repeat)) ?? null)
      if (m.bulb !== undefined) material.emissive.set('#ffb469')
      this.materials.set(name, material)
    }
    room.lights.forEach((l, lamp) => {
      for (const [x, y, z] of l.at) {
        const sprite = new Sprite(new SpriteMaterial({ map: this.shine, blending: AdditiveBlending, depthWrite: false, transparent: true, toneMapped: false, fog: false }))
        sprite.position.set(x, z, -y)
        sprite.scale.setScalar(l.halo)
        this.halos.push({ lamp, sprite })
        this.group.add(sprite)
      }
    })
  }

  private async shape(all: Uint8Array<ArrayBuffer>): Promise<void> {
    const pause = pauses()
    for (const m of this.room.meshes) {
      await pause()
      const material = this.materials.get(m.material)
      const about = this.room.materials[m.material]
      if (material === undefined || about === undefined) throw new Error(`Kamerbestand zonder materiaal ${m.material}.`)
      const wide = (list: Uint16Array, ranges: [number, number][]): Float32Array<ArrayBuffer> => Float32Array.from(list, (v, i) => {
        const [low, long] = ranges[i % ranges.length] ?? [0, 1]
        return low + (v / 65535) * long
      })
      const groups = new Uint8Array(m.count)
      let from = 0
      for (const [group, count] of m.groups) groups.fill(group, from, from += count)
      const geometry = new BufferGeometry()
      geometry.setAttribute('position', new BufferAttribute(wide(words(all, m.at, m.count, 3), m.box), 3))
      geometry.setAttribute('normal', new BufferAttribute(directions(all, m.normal, m.count), 3, true))
      geometry.setAttribute('uv', new BufferAttribute(wide(words(all, m.uv, m.count, 2), m.tile), 2))
      geometry.setAttribute('aLight', new BufferAttribute(words(all, m.light, m.count, 2), 2, true))
      geometry.setAttribute('aGroup', new BufferAttribute(groups, 1))
      geometry.setIndex(new BufferAttribute(corners(all, m.index, m.triangles, m.count), 1))
      const mesh = new Mesh(geometry, material)
      mesh.frustumCulled = false
      const solid = about.clear === undefined && about.bulb === undefined
      mesh.castShadow = solid
      mesh.receiveShadow = solid
      mesh.customDepthMaterial = this.shadow
      if (!solid) mesh.renderOrder = about.clear === undefined ? 0 : 2
      this.geometries.push(geometry)
      this.group.add(mesh)
    }
  }

  /** How much of it is in the picture: 0, not at all, to 1. */
  get share(): number {
    return this.uniforms.uTaken.value
  }

  /** How much of the house it takes over. On a floor that opens or closes the house never shows its own version in between. */
  get taken(): number {
    if (this.late) return this.share
    return this.share > 0 || (this.wanted && this.lit) ? 1 : 0
  }

  /** Where the house leaves out its own version. A room below stays just under the floor above, which is the house's or another room's. */
  get boxes(): LifelikeRoom['boxes'] {
    return this.below ? this.room.boxes.map((b) => ({ ...b, z: [b.z[0], b.z[1] - 0.02] })) : this.room.boxes
  }

  /** Whether its light is that of now. */
  get fresh(): boolean {
    return this.lit && !this.working && this.moment === null
  }

  /** Works out the light and prepares the programs, so the room is complete the first time it shows. */
  async prepare(scene: Scene, camera: Camera, rehearse: (object: Object3D) => void): Promise<void> {
    this.group.visible = true
    const programs = this.renderer.compileAsync(this.group, camera, scene)
    this.group.visible = this.share > 0
    await programs
    const pause = pauses()
    for (const object of this.group.children) {
      await pause()
      if (this.gone) return
      this.group.visible = true
      rehearse(object)
      this.group.visible = this.share > 0
    }
  }

  /** Which level is open; in the cut house all of them are, and the closed house stays as it is. */
  open(level: number | 'all' | null): void {
    this.below = this.stairwell && level === this.room.level + 1
    this.cut = level === 'all'
    const wanted = level === 'all' || level === this.room.level || this.below
    if (wanted !== this.wanted) this.late = wanted && !this.lit
    this.wanted = wanted
  }

  /** How bright its lamps are now. */
  update(devices: Device[], now: Map<string, DeviceNow>): void {
    this.lamps = this.room.lights.map((l) => {
      const device = devices.find((d) => Object.values(d.entities).includes(l.entity))
      return device === undefined ? 0 : (now.get(device.id)?.glow?.level ?? 0)
    })
  }

  /** A lamp that this room draws itself is not drawn twice. */
  draws(device: Device): boolean {
    return this.share > 0.5 && Object.values(device.entities).some((entity) => this.room.devices.includes(entity))
  }

  /** An inner wall of the house that belongs to a wall of this room stays whole as long as that one is there. */
  stands(level: number, middle: Point2): boolean {
    if (!this.wanted || !this.lit || level !== this.room.level) return false
    return this.room.stands.some(({ group, from, to }) => {
      const index = this.room.groups.findIndex((g) => g.id === group)
      return this.out[index] !== true && beside(middle, from, to) < 0.15
    })
  }

  /** Follows the viewer, the sky and the curtains; true while something moves. */
  step(seconds: number, jump: boolean, eye: { x: number; y: number; z: number }, above: Above, curtainsOpen: boolean): boolean {
    const { uTaken } = this.uniforms
    // Through a stairwell all walls are seen from the inside, wherever the viewer is.
    const spot: [number, number, number] = this.below ? [...middle(this.room.boxes[0]), eye.y - this.floor] : [eye.x, -eye.z, eye.y - this.floor]
    this.out = leftOut(this.room, spot, curtainsOpen)
    const opened = this.room.groups.some((g, i) => g.curtains === undefined && this.out[i] === true)
    // Once for a floor that is still closed too: then only a small change is left when it opens.
    if (this.wanted || this.awaited || !this.lit) this.aim({ azimuth: above.azimuth, elevation: above.elevation, clouds: above.clouds, curtainsOpen, opened, below: this.below, cut: this.cut, lamps: this.lamps })
    const towards = (from: number, to: number): number => (jump || Math.abs(to - from) < 0.01 ? to : from + (to - from) * (1 - Math.exp(-seconds * PACE)))
    const goal = this.wanted && this.lit ? 1 : 0
    let moving = uTaken.value !== goal
    uTaken.value = towards(uTaken.value, goal)
    if (uTaken.value === 1) this.late = false
    this.group.visible = uTaken.value > 0
    this.room.groups.forEach((g, i) => {
      const now = this.uniforms.uSeen.value[i] ?? 1
      const next = this.out[i] === true ? 0 : 1
      if (now !== next) moving = true
      this.uniforms.uSeen.value[i] = towards(now, next)
      this.cast.value[i] = g.curtains !== undefined && this.out[i] === true ? 0 : 1
    })
    const ratio = (want: number, have: number): number => (have > 0.001 ? want / have : 0)
    this.uniforms.uSun.value.setRGB(ratio(this.sun[0], above.sunlight.r), ratio(this.sun[1], above.sunlight.g), ratio(this.sun[2], above.sunlight.b))
    return moving
  }

  private aim(moment: RoomMoment): void {
    const key = [moment.azimuth.toFixed(0), moment.elevation.toFixed(1), moment.clouds.toFixed(2), moment.curtainsOpen, moment.opened, moment.below, moment.cut, ...moment.lamps.map((l) => l.toFixed(3))].join()
    if (key === this.known) return
    this.known = key
    this.moment = moment
    if (!this.working) void this.relight()
  }

  /** Light changes while the last change is still being worked out: only the newest one is done after that. */
  private async relight(): Promise<void> {
    this.working = true
    try {
      while (this.moment !== null && !this.gone) {
        const light = lightOf(this.room, this.moment)
        this.moment = null
        const pictures = await Promise.all(light.parts.map(async (p) => this.pictures.get(p.map) ?? await this.sunlit(p.map)))
        if (this.isGone()) return
        this.shed(light, pictures)
      }
    } catch {
      // Without its light the room stays away and the house shows itself.
      this.lit = false
    } finally {
      this.working = false
    }
  }

  private isGone(): boolean {
    return this.gone
  }

  private async sunlit(name: string): Promise<Texture> {
    const known = this.suns.get(name)
    const texture = known ?? await this.picture(name)
    this.suns.delete(name)
    this.suns.set(name, texture)
    for (const [old, other] of this.suns) {
      if (this.suns.size <= KEPT_SUNS) break
      other.dispose()
      this.suns.delete(old)
    }
    return texture
  }

  private shed(light: RoomLight, pictures: Texture[]): void {
    this.mix.draw(light.parts.flatMap(({ strength }, i) => {
      const picture = pictures[i]
      return picture === undefined ? [] : [{ picture, strength }]
    }))
    this.mirror.draw(light.mirrored.flatMap(({ map, strength }) => {
      const picture = this.pictures.get(map)
      return picture === undefined ? [] : [{ picture, strength }]
    }))
    const { shadowMap } = this.renderer
    const due = shadowMap.needsUpdate
    shadowMap.needsUpdate = false
    const before = this.around
    this.around = this.blur.fromEquirectangular(this.mirror.target.texture)
    shadowMap.needsUpdate = due
    for (const material of this.materials.values()) material.envMap = this.around.texture
    before?.dispose()

    const { uLevel, uLeast, uExposure, uSource } = this.uniforms
    uLevel.value = light.level * 1.15
    uLeast.value = light.least
    uExposure.value = light.exposure
    this.sun = light.sun
    const sources = [
      ...this.room.lights.flatMap((l, i) => l.at.map((at) => ({ at, strength: (light.lamps[i] ?? 0) * l.reach }))),
      ...this.room.sky.windows.map(({ at }, i) => ({ at, strength: light.windows[i] ?? 0 })),
    ]
    for (let i = 0; i < MAX_SOURCES; i++) {
      const source = sources[i]
      uSource.value[i]?.set(source?.at[0] ?? 0, source?.at[2] ?? -1000, -(source?.at[1] ?? 0), source?.strength ?? 0)
    }
    for (const [name, material] of this.materials) {
      const bulb = this.room.materials[name]?.bulb
      if (bulb === undefined) continue
      const lamp = light.lamps[this.room.lights.findIndex((l) => l.id === bulb)] ?? 0
      // A bulb is far brighter than what it lights, whatever the eye does.
      material.emissiveIntensity = lamp > 0 ? (2 + 7 * lamp) / light.exposure : 0
    }
    for (const { lamp, sprite } of this.halos) {
      sprite.material.opacity = Math.min(1, (light.lamps[lamp] ?? 0) * 1.1) * (1 - 0.65 * light.day)
      sprite.visible = sprite.material.opacity > 0
    }
    this.lit = true
    this.changed()
  }

  dispose(): void {
    this.gone = true
    this.group.removeFromParent()
    for (const g of this.geometries) g.dispose()
    for (const m of this.materials.values()) m.dispose()
    for (const t of [...this.pictures.values(), ...this.suns.values()]) t.dispose()
    for (const { sprite } of this.halos) sprite.material.dispose()
    this.shine.dispose()
    this.shadow.dispose()
    this.core?.geometry.dispose()
    this.core?.material.dispose()
    this.mix.dispose()
    this.mirror.dispose()
    this.around?.dispose()
    this.blur.dispose()
  }
}

const keyOf = (name: string, coloured: boolean, repeat?: [number, number]): string => `${coloured ? 'colour' : 'data'}:${name}:${repeat?.join() ?? ''}`

const between = (v: number, [a, b]: readonly [number, number]): boolean => v > a && v < b
const middle = (box: LifelikeRoom['boxes'][number] | undefined): Point2 => (box === undefined ? [0, 0] : [(box.x[0] + box.x[1]) / 2, (box.y[0] + box.y[1]) / 2])

/** How far a spot is from a line on the floor. */
function beside([x, y]: Point2, [ax, ay]: Point2, [bx, by]: Point2): number {
  const [dx, dy] = [bx - ax, by - ay]
  const t = Math.min(1, Math.max(0, ((x - ax) * dx + (y - ay) * dy) / Math.max(0.0001, dx * dx + dy * dy)))
  return Math.hypot(ax + dx * t - x, ay + dy * t - y)
}

/** The shine around a bulb. */
function soft(): CanvasTexture {
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 128
  const context = canvas.getContext('2d')
  if (context !== null) {
    const gradient = context.createRadialGradient(64, 64, 0, 64, 64, 64)
    gradient.addColorStop(0, 'rgb(255 214 160 / 90%)')
    gradient.addColorStop(0.12, 'rgb(255 190 120 / 42%)')
    gradient.addColorStop(0.4, 'rgb(255 170 95 / 10%)')
    gradient.addColorStop(1, 'rgb(255 160 80 / 0%)')
    context.fillStyle = gradient
    context.fillRect(0, 0, 128, 128)
  }
  return new CanvasTexture(canvas)
}
