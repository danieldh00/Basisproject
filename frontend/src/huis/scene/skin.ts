import { BackSide, Color, DoubleSide, Mesh, MeshDepthMaterial, MeshStandardMaterial, type BufferGeometry, type DataTexture, type Scene, type Texture } from 'three'

import type { HouseModel, MaterialName } from '../model/schema'
import { breath } from './breath'
import { paintAll, plainTexture, texturesOf, type SurfaceTextures } from './dressing'
import { cardNames, drawCard, type CardName } from './foliage'
import type { Parts, Surface } from './parts'
import { seeded } from './random'
import type { InnerName, SurfaceName } from './surfaces'
import { defaultColours, isPainted } from './textures'

const roughness: Partial<Record<MaterialName, number>> = {
  brick: 0.9, plaster: 0.95, white: 0.45, dark: 0.5, trim: 0.45, glass: 0.06, frosted: 0.5, planks: 0.5, carpet: 1, fabric: 0.95, tiles: 0.4, pavers: 0.9, clinkers: 0.9, corrugated: 0.7,
  'far-glass': 0.12, 'far-brick': 0.95, 'far-roof': 0.85, asphalt: 0.95, metal: 0.35, solar: 0.22, wood: 0.6, leather: 0.45, cognac: 0.4, mahogany: 0.24, wenge: 0.42, zebrano: 0.5, rust: 0.45, slate: 0.75, marble: 0.2, stone: 0.8, pine: 0.55, brass: 0.35, lacquer: 0.35, iron: 0.42, navy: 0.85, moss: 0.85, forest: 0.85, anthracite: 0.7, sage: 0.9, taupe: 0.9, lime: 0.4, jungle: 0.85, 'tiles-wall': 0.25, 'tiles-blue': 0.35, cream: 0.95, wallpaper: 0.85, panelling: 0.6, rug: 0.95, paint: 0.8, 'paint-low': 0.8, cabinet: 0.55, worktop: 0.25, leaves: 0.75, blossom: 0.8,
}
const metalness: Partial<Record<MaterialName, number>> = { metal: 0.8, brass: 0.8, iron: 0.45, corrugated: 0.15, solar: 0 }

/** The materials of the house and what is around it: their colours, drawings and shine, one mesh per material. */
export class Skin {
  private readonly materials = new Map<SurfaceName, MeshStandardMaterial>()
  /** The same materials for what is around the plot, which has no baked light. */
  private readonly outer = new Map<SurfaceName, MeshStandardMaterial>()
  /** What throws the shadow of a card has the same holes. */
  private readonly holes = new Map<CardName, MeshDepthMaterial[]>()
  private readonly depths: MeshDepthMaterial[] = []
  private readonly geometries: BufferGeometry[] = []
  private readonly shells: Mesh[] = []
  private readonly solids: Mesh[] = []
  /** What is seen of the closed house; the other materials only show when a floor is open. */
  private readonly outdoors = new Set<SurfaceName>()
  /** These stand in until the real pictures are there. */
  private readonly level = plainTexture([128, 128, 255, 255])
  private readonly lit = plainTexture([255, 255, 255, 255])
  private readonly plain: DataTexture[] = [this.level, this.lit]

  constructor(private readonly scene: Scene, private readonly parts: Parts, private readonly colours: HouseModel['colours']) {
    this.lit.channel = 1
  }

  /** The house itself. */
  house(geometries: Iterable<[SurfaceName, BufferGeometry]>): void {
    for (const [name, geometry] of geometries) {
      this.solids.push(this.solid(geometry, this.material(name), name))
      const where = geometry.getAttribute('aPart')
      let outside = 0
      for (let i = 0; i < where.count; i += 3) if (where.getW(i) >= 1) outside += 3
      if (outside > where.count * MOSTLY) this.outdoors.add(name)
      if (name !== 'glass' && !isCard(name)) this.shell(geometry, name)
    }
  }

  /** What stands around the plot. */
  around(geometries: Iterable<[SurfaceName, BufferGeometry]>): void {
    for (const [name, geometry] of geometries) {
      this.solid(geometry, this.material(name, this.outer), name)
      this.outdoors.add(name)
    }
  }

  /** One mesh per material, with a shadow that follows the moving parts. */
  private solid(geometry: BufferGeometry, material: MeshStandardMaterial, name: SurfaceName): Mesh {
    const mesh = new Mesh(geometry, material)
    const foliage = isCard(name) || name === 'leaves' || name === 'blossom' || name === 'petals' || name === 'grass'
    mesh.frustumCulled = false
    mesh.receiveShadow = true
    mesh.castShadow = name !== 'glass' && name !== 'grass'
    const depth = new MeshDepthMaterial({ side: foliage ? DoubleSide : BackSide })
    this.parts.attach(depth, isCard(name) ? 'card-shade' : 'shade')
    if (isCard(name)) {
      Object.assign(depth, { map: this.stand('#ffffff'), alphaTest: HOLES })
      this.holes.set(name, [...(this.holes.get(name) ?? []), depth])
    }
    mesh.customDepthMaterial = depth
    this.depths.push(depth)
    this.geometries.push(geometry)
    this.scene.add(mesh)
    return mesh
  }

  private colour(name: Exclude<SurfaceName, CardName>): string {
    if (name === 'bark') return '#6f6353'
    // A wall that is cut through is dark, as on a drawing: then the rooms stand out and not the walls.
    if (name === 'cap') return '#47413d'
    if (name === 'petals') return '#ffffff'
    if (name === 'weave') return '#3b3b3b'
    const known = name === 'slabs' ? 'concrete' : name
    return this.colours[known] ?? defaultColours[known]
  }

  private material(name: SurfaceName, set = this.materials): MeshStandardMaterial {
    const known = set.get(name)
    if (known !== undefined) return known
    const colour = isCard(name) ? '#ffffff' : this.colour(name)
    const material = new MeshStandardMaterial({ color: colour, roughness: isCard(name) || isInner(name) ? 0.9 : (roughness[name] ?? 0.85), metalness: isCard(name) || isInner(name) ? 0 : (metalness[name] ?? 0) })
    if (name === 'glass') {
      material.transparent = true
      material.opacity = 0.62
      material.depthWrite = false
      material.envMapIntensity = 1.7
    }
    if (isCard(name) || name === 'leaves' || name === 'blossom' || name === 'petals' || name === 'grass') material.side = DoubleSide
    if (surfaceOf(name) === 'solid') {
      // A wall that is cut through is seen from the inside too. Changing the side then would build every program again,
      // which takes a phone seconds: both sides are always drawn, and `parts.ts` leaves the inside out of a whole house.
      material.side = DoubleSide
      material.shadowSide = BackSide
      material.forceSinglePass = true
    }
    material.name = name
    // From the start with the pictures it will have: another program later would hold up the page.
    if (isCard(name)) Object.assign(material, { map: this.stand(colour), alphaTest: HOLES })
    else if (isPainted(name)) {
      material.map = this.stand(colour)
      material.normalMap = this.level
      material.color.set('#ffffff')
    }
    if (set === this.materials) material.aoMap = this.lit
    this.parts.attach(material, surfaceOf(name))
    set.set(name, material)
    return material
  }

  /** One pixel in the colour of a material. On the same coordinates as its drawing: a program keeps those it was built with. */
  private stand(colour: string): DataTexture {
    const { r, g, b } = new Color(colour).convertLinearToSRGB()
    const texture = plainTexture([r * 255, g * 255, b * 255, 255], true)
    this.plain.push(texture)
    return texture
  }

  /** A copy that only fills the depth, so a see-through house shows its nearest side and not every wall behind it. */
  private shell(geometry: BufferGeometry, name: SurfaceName): void {
    const material = new MeshDepthMaterial({ colorWrite: false })
    this.parts.attach(material, surfaceOf(name))
    const mesh = new Mesh(geometry, material)
    mesh.frustumCulled = false
    mesh.renderOrder = -1
    mesh.visible = false
    this.shells.push(mesh)
    this.scene.add(mesh)
  }

  /**
   * Gets the see-through house ready piece by piece, so it does not hold up the page the first time: `draw` draws one of
   * them where nobody sees it. A material keeps the programs it had, so the solid house is not built again.
   */
  async warm(draw: (mesh: Mesh) => void, gone: () => boolean): Promise<void> {
    for (const mesh of [...this.solids, ...this.shells]) {
      await breath()
      if (gone()) return
      const material = mesh.material instanceof MeshStandardMaterial ? mesh.material : null
      // Glass always is, and the leaves on cards never are.
      if (material !== null && (material.transparent || isCard(material.name as SurfaceName))) continue
      if (material !== null) Object.assign(material, { transparent: true, needsUpdate: true })
      draw(mesh)
      if (material !== null) Object.assign(material, { transparent: false, needsUpdate: true })
    }
  }

  /** How see-through the house is, from 0 (solid) to 1. */
  fade(clear: number): void {
    for (const [name, material] of this.materials) {
      // Leaves on cards are only outside, and fainter their holes would close.
      if (name === 'glass' || isCard(name)) continue
      const through = clear > 0
      if (material.transparent !== through) {
        material.transparent = through
        material.needsUpdate = true
      }
      material.opacity = 1 - 0.68 * clear
    }
    for (const shell of this.shells) shell.visible = clear > 0
  }

  /** In the dark one looks through a window; by day it mostly shows the sky. */
  night(dark: number): void {
    for (const set of [this.materials, this.outer]) {
      const glass = set.get('glass')
      if (glass !== undefined) glass.opacity = 0.62 - 0.34 * dark
    }
  }

  /**
   * Draws the materials without holding up the page; stops when `gone` says so. Those of the closed house come first and
   * are awaited here; `rest` ends when the ones indoors are there too. `send` gets each new picture.
   */
  async draw(anisotropy: number, gone: () => boolean, send: (texture: Texture) => void): Promise<{ rest: Promise<void> }> {
    const names = [...new Set([...this.materials.keys(), ...this.outer.keys()])]
    const seen = (name: SurfaceName): boolean => this.outdoors.has(name)
    const orders = names.filter((name) => !isCard(name)).filter(isPainted).sort((a, b) => Number(seen(b)) - Number(seen(a)))
    const first = new Set<SurfaceName>(orders.filter(seen))
    let ready = (): void => undefined
    const outside = new Promise<void>((resolve) => { ready = resolve })
    const rest = paintAll(orders.map((name) => ({ name, colour: this.colour(name) })), (name, painting) => {
      if (painting !== null) {
        const pictures = texturesOf(painting, anisotropy)
        this.clothe(name, pictures)
        send(pictures.map)
        send(pictures.normalMap)
      }
      first.delete(name)
      if (first.size === 0) ready()
    }, gone).finally(ready)
    if (first.size === 0) ready()
    for (const name of names.filter(isCard)) {
      await breath()
      if (gone()) break
      this.dress(name, drawCard(name, seeded(cardNames.indexOf(name) + 3), anisotropy))
    }
    await outside
    return { rest }
  }

  private clothe(name: SurfaceName, { map, normalMap }: SurfaceTextures): void {
    for (const material of [this.materials.get(name), this.outer.get(name)]) {
      if (material === undefined) continue
      material.map = map
      material.normalMap = normalMap
    }
  }

  /** Puts the drawing on the cards, and its holes in their shadow. */
  private dress(name: CardName, map: DataTexture | null): void {
    if (map === null) return
    for (const material of [this.materials.get(name), this.outer.get(name), ...(this.holes.get(name) ?? [])]) {
      if (material === undefined) continue
      material.map = map
    }
  }

  /** Puts the soft light on the house. */
  shade(light: Texture): void {
    light.channel = 1
    for (const material of this.materials.values()) material.aoMap = light
  }

  dispose(): void {
    for (const depth of this.depths) depth.dispose()
    for (const { material } of this.shells) if (material instanceof MeshDepthMaterial) material.dispose()
    for (const geometry of this.geometries) geometry.dispose()
    for (const texture of this.plain) texture.dispose()
    for (const m of [...this.materials.values(), ...this.outer.values()]) {
      m.map?.dispose()
      m.normalMap?.dispose()
      m.dispose()
    }
  }
}

/** From this share of its surface outdoors a material has to be there for the first picture. */
const MOSTLY = 0.3
/** What is fainter than this in the drawing of a card is a hole. */
const HOLES = 0.3

const isInner = (name: SurfaceName): name is InnerName => name === 'bark' || name === 'slabs' || name === 'cap' || name === 'petals' || name === 'weave'
const isCard = (name: SurfaceName): name is CardName => (cardNames as readonly string[]).includes(name)

function surfaceOf(name: SurfaceName): Surface {
  return isCard(name) ? 'card' : name === 'leaves' || name === 'blossom' || name === 'petals' ? 'leaf' : name === 'grass' ? 'blade' : name === 'glass' ? 'glass' : 'solid'
}
