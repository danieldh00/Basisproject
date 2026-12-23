import {
  BoxGeometry, BufferGeometry, CylinderGeometry, Float32BufferAttribute, Group, Mesh, MeshPhysicalMaterial, MeshStandardMaterial, SphereGeometry, TorusGeometry, type Material,
} from 'three'

import type { HouseModel } from '../model/schema'

export type Car = HouseModel['outside']['cars'][number]

/** One cut across the car: how far from the front, and half of its outline from the sill up to the middle of the roof. */
interface Cut {
  x: number
  /** Height of the underside, the belt line and the top. */
  low: number
  belt: number
  top: number
  /** Half widths at the belt line and at the edge of the roof. */
  wide: number
  roof: number
}
interface Form { cuts: Cut[]; axles: [number, number]; wheel: number; pillars: number[]; length: number }

/** Two common shapes, drawn from their proportions only: a five-door hatchback and a small city car. */
const forms: Record<Car['model'], Form> = {
  hatchback: {
    length: 4,
    axles: [0.84, 3.3],
    wheel: 0.31,
    pillars: [2.08, 3.02],
    cuts: [
      { x: 0, low: 0.3, belt: 0.56, top: 0.58, wide: 0.6, roof: 0.5 },
      { x: 0.07, low: 0.22, belt: 0.72, top: 0.75, wide: 0.72, roof: 0.6 },
      { x: 0.3, low: 0.2, belt: 0.8, top: 0.86, wide: 0.82, roof: 0.66 },
      { x: 0.75, low: 0.2, belt: 0.86, top: 0.95, wide: 0.86, roof: 0.7 },
      { x: 1.12, low: 0.2, belt: 0.92, top: 1.01, wide: 0.86, roof: 0.7 },
      { x: 1.5, low: 0.2, belt: 0.94, top: 1.27, wide: 0.865, roof: 0.62 },
      { x: 1.86, low: 0.2, belt: 0.95, top: 1.45, wide: 0.865, roof: 0.57 },
      { x: 2.4, low: 0.2, belt: 0.96, top: 1.5, wide: 0.865, roof: 0.57 },
      { x: 3.0, low: 0.2, belt: 0.98, top: 1.47, wide: 0.86, roof: 0.56 },
      { x: 3.5, low: 0.22, belt: 1.0, top: 1.4, wide: 0.84, roof: 0.54 },
      { x: 3.82, low: 0.26, belt: 0.98, top: 1.06, wide: 0.8, roof: 0.6 },
      { x: 3.94, low: 0.3, belt: 0.84, top: 0.87, wide: 0.76, roof: 0.62 },
      { x: 4, low: 0.36, belt: 0.6, top: 0.62, wide: 0.68, roof: 0.58 },
    ],
  },
  city: {
    length: 3.44,
    axles: [0.6, 2.94],
    wheel: 0.28,
    pillars: [1.85, 2.62],
    cuts: [
      { x: 0, low: 0.28, belt: 0.58, top: 0.6, wide: 0.6, roof: 0.5 },
      { x: 0.06, low: 0.22, belt: 0.76, top: 0.79, wide: 0.7, roof: 0.6 },
      { x: 0.24, low: 0.2, belt: 0.84, top: 0.91, wide: 0.77, roof: 0.64 },
      { x: 0.62, low: 0.2, belt: 0.9, top: 1.0, wide: 0.81, roof: 0.66 },
      { x: 0.98, low: 0.2, belt: 0.93, top: 1.24, wide: 0.815, roof: 0.6 },
      { x: 1.34, low: 0.2, belt: 0.94, top: 1.42, wide: 0.815, roof: 0.55 },
      { x: 1.8, low: 0.2, belt: 0.95, top: 1.47, wide: 0.815, roof: 0.55 },
      { x: 2.4, low: 0.2, belt: 0.98, top: 1.46, wide: 0.815, roof: 0.55 },
      { x: 2.95, low: 0.2, belt: 1.02, top: 1.41, wide: 0.8, roof: 0.54 },
      { x: 3.26, low: 0.24, belt: 0.92, top: 1.12, wide: 0.77, roof: 0.6 },
      { x: 3.38, low: 0.28, belt: 0.76, top: 0.8, wide: 0.72, roof: 0.62 },
      { x: 3.44, low: 0.34, belt: 0.56, top: 0.58, wide: 0.66, roof: 0.58 },
    ],
  },
}

/** Points of a cut from the sill, over the belt line (4), to the edge (6) and the middle (8) of the roof. */
function outline({ low, belt, top, wide, roof }: Cut): [number, number][] {
  const edge = top - Math.min(0.07, (top - belt) * 0.4)
  return [
    [wide * 0.88, low], [wide * 0.98, low + 0.07], [wide, low + (belt - low) * 0.5], [wide * 0.985, belt - 0.05], [wide * 0.95, belt],
    [(wide * 0.95 + roof) / 2 + 0.03, (belt + edge) / 2], [roof, edge], [roof * 0.72, top - 0.008], [0, top],
  ]
}
const BELT = 4
const EDGE = 6

/** Steps between two cuts, so the body bends instead of folding. */
const FINE = 4

function between(cuts: Cut[], at: number): Cut {
  const i = Math.min(cuts.length - 2, Math.floor(at))
  const pick = (k: number): Cut => cuts[Math.min(cuts.length - 1, Math.max(0, k))] ?? { x: 0, low: 0, belt: 0, top: 0, wide: 0, roof: 0 }
  const [p, a, b, n] = [pick(i - 1), pick(i), pick(i + 1), pick(i + 2)]
  const t = at - i
  const blend = (key: keyof Cut): number => {
    // The slope at a cut never overshoots its neighbours: a bonnet has no waves.
    const slope = (l: number, m: number, r: number): number => ((m - l) * (r - m) <= 0 ? 0 : (2 * (m - l) * (r - m)) / (r - l))
    const [ma, mb] = [slope(p[key], a[key], b[key]), slope(a[key], b[key], n[key])]
    const [t2, t3] = [t * t, t * t * t]
    return a[key] * (2 * t3 - 3 * t2 + 1) + ma * (t3 - 2 * t2 + t) + b[key] * (3 * t2 - 2 * t3) + mb * (t3 - t2)
  }
  return { x: a.x + (b.x - a.x) * t, low: blend('low'), belt: blend('belt'), top: blend('top'), wide: blend('wide'), roof: blend('roof') }
}

/** The body as one skin with shared points, split in paint, glass and lamps. */
function body(form: Form): Record<'paint' | 'glass' | 'front' | 'back', BufferGeometry> {
  const { cuts } = form
  const rows = Array.from({ length: (cuts.length - 1) * FINE + 1 }, (_, i) => between(cuts, i / FINE))
  const places: number[] = []
  const rings = rows.map((cut) => {
    const half = outline(cut)
    return [...half, ...half.slice(0, -1).reverse().map(([y, z]): [number, number] => [-y, z])]
  })
  const across = rings[0]?.length ?? 0
  rings.forEach((ring, i) => {
    for (const [y, z] of ring) places.push((rows[i]?.x ?? 0) - form.length / 2, z, y)
  })
  const [paint, glass, front, back]: [number[], number[], number[], number[]] = [[], [], [], []]
  // Glass runs from the foot of the windscreen to the foot of the rear window.
  const tall = rows.map((c) => c.top - c.belt)
  const cabin = (i: number): boolean => (tall[i] ?? 0) > 0.12 && (tall[i + 1] ?? 0) > 0.12
  for (let i = 0; i < rings.length - 1; i++) {
    for (let j = 0; j < across - 1; j++) {
      const k = Math.min(j, across - 2 - j)
      const rise = Math.abs((rows[i + 1]?.top ?? 0) - (rows[i]?.top ?? 0)) / Math.max(0.01, (rows[i + 1]?.x ?? 0) - (rows[i]?.x ?? 0))
      const clear = cabin(i) && ((k >= BELT && k < EDGE) || (k >= EDGE && rise > 0.42))
      const [a, b, c, d] = [i * across + j, (i + 1) * across + j, (i + 1) * across + j + 1, i * across + j + 1]
      const x = ((rows[i]?.x ?? 0) + (rows[i + 1]?.x ?? 0)) / 2
      const lamp = x > 0.02 && x < form.length * 0.1 && k >= 3 && k < 5 ? front : x > form.length * 0.955 && x < form.length - 0.015 && k >= 2 && k < 5 ? back : null
      ;(lamp ?? (clear ? glass : paint)).push(a, b, c, a, c, d)
    }
  }
  // Nose and tail, closed around their middle.
  for (const [i, flip] of [[0, false], [rings.length - 1, true]] as const) {
    for (let j = 1; j < across - 1; j++) paint.push(i * across, i * across + (flip ? j + 1 : j), i * across + (flip ? j : j + 1))
  }
  const whole = new BufferGeometry().setAttribute('position', new Float32BufferAttribute(places, 3)).setIndex([...paint, ...glass, ...front, ...back])
  whole.computeVertexNormals()
  const share = (index: number[]): BufferGeometry => new BufferGeometry().setAttribute('position', whole.getAttribute('position')).setAttribute('normal', whole.getAttribute('normal')).setIndex(index)
  return { paint: share(paint), glass: share(glass), front: share(front), back: share(back) }
}

/** The cars of the people who live here: only there while their owner is at home. */
export class Cars {
  readonly group = new Group()
  private readonly cars: { person: string; group: Group }[] = []
  private readonly geometries = new Set<BufferGeometry>()
  private readonly materials: Material[] = []

  constructor(cars: Car[], ground: number) {
    if (cars.length === 0) return
    const make = <M extends Material>(material: M): M => {
      this.materials.push(material)
      return material
    }
    const glass = make(new MeshPhysicalMaterial({ color: '#0d1216', roughness: 0.06, metalness: 0.1, clearcoat: 1 }))
    const rubber = make(new MeshStandardMaterial({ color: '#121314', roughness: 0.85 }))
    const trim = make(new MeshStandardMaterial({ color: '#17191a', roughness: 0.6 }))
    const rim = make(new MeshStandardMaterial({ color: '#b4b8ba', roughness: 0.3, metalness: 0.75 }))
    const front = make(new MeshStandardMaterial({ color: '#e9eef0', roughness: 0.1, metalness: 0.3 }))
    const back = make(new MeshStandardMaterial({ color: '#8d1210', roughness: 0.2 }))
    const plate = make(new MeshStandardMaterial({ color: '#d9ae2c', roughness: 0.5 }))
    for (const car of cars) {
      const form = forms[car.model]
      const group = new Group()
      const paint = make(new MeshPhysicalMaterial({ color: car.paint, roughness: 0.32, metalness: 0.15, clearcoat: 1, clearcoatRoughness: 0.06 }))
      const add = (geometry: BufferGeometry, material: Material, x = 0, y = 0, z = 0): Mesh => {
        this.geometries.add(geometry)
        const mesh = new Mesh(geometry, material)
        mesh.position.set(x, y, z)
        mesh.castShadow = true
        mesh.receiveShadow = true
        group.add(mesh)
        return mesh
      }
      const skin = body(form)
      add(skin.paint, paint)
      add(skin.glass, glass)
      add(skin.front, front)
      add(skin.back, back)
      const half = form.length / 2
      const cutAt = (x: number): Cut => {
        const i = Math.max(0, form.cuts.findIndex((c, k) => k > 0 && c.x >= x) - 1)
        const [a, b] = [form.cuts[i], form.cuts[i + 1]]
        return between(form.cuts, a === undefined || b === undefined ? 0 : i + (x - a.x) / (b.x - a.x))
      }
      for (const axle of form.axles) {
        const side = cutAt(axle).wide
        for (const s of [-1, 1]) {
          const x = axle - half
          // The dark of the wheel arch, the tyre in it, and the rim with its spokes.
          add(new CylinderGeometry(form.wheel + 0.055, form.wheel + 0.055, 0.07, 36), trim, x, form.wheel + 0.02, s * (side - 0.03)).rotation.x = Math.PI / 2
          add(new CylinderGeometry(form.wheel, form.wheel, 0.19, 32), rubber, x, form.wheel, s * (side - 0.085)).rotation.x = Math.PI / 2
          add(new TorusGeometry(form.wheel * 0.66, 0.018, 8, 32), rim, x, form.wheel, s * (side + 0.017))
          for (let k = 0; k < 5; k++) {
            const spoke = add(new BoxGeometry(form.wheel * 0.62, 0.045, 0.012), rim, x, form.wheel, s * (side + 0.02))
            spoke.rotation.z = (k * Math.PI * 2) / 5
            spoke.translateX(form.wheel * 0.31)
          }
        }
      }
      // Posts between the doors and behind them.
      for (const at of form.pillars) {
        const cut = outline(cutAt(at))
        const corner = (k: number): [number, number] => cut[k] ?? [0, 0]
        const [low, high] = [corner(BELT), corner(EDGE)]
        for (const s of [-1, 1]) {
          const post = add(new BoxGeometry(0.075, Math.hypot(high[0] - low[0], high[1] - low[1]), 0.02), trim, at - half, (low[1] + high[1]) / 2, s * ((low[0] + high[0]) / 2 + 0.018))
          post.rotation.x = -s * Math.atan2(low[0] - high[0], high[1] - low[1])
        }
      }
      for (const s of [-1, 1]) {
        // Mirrors.
        add(new SphereGeometry(0.1, 16, 12).scale(0.65, 0.7, 1.05), paint, (form.pillars[0] ?? 2) - 0.72 - half, cutAt(1.4).belt + 0.06, s * (cutAt(1.4).wide + 0.05))
        // Handles and the line between the doors.
        add(new BoxGeometry(0.17, 0.022, 0.02), trim, (form.pillars[0] ?? 2) - 0.16 - half, 0.82, s * (cutAt(1.9).wide + 0.002))
        add(new BoxGeometry(0.008, 0.6, 0.012), trim, (form.pillars[0] ?? 2) - half, 0.58, s * (cutAt(2).wide - 0.001))
      }
      // The floor of the car, which also makes its shadow.
      add(new BoxGeometry(form.length * 0.9, 0.3, cutAt(2).wide * 1.7), trim, 0, 0.4, 0)
      // Grille, air intake and the sill along the bottom.
      add(new BoxGeometry(0.05, 0.05, 0.62), trim, 0.012 - half, 0.55, 0)
      add(new BoxGeometry(0.08, 0.11, 0.86), trim, 0.045 - half, 0.31, 0)
      add(new BoxGeometry(0.07, 0.14, 0.9), trim, half - 0.045, 0.36, 0)
      add(new BoxGeometry(0.02, 0.11, 0.5), plate, 0.005 - half, 0.42, 0)
      add(new BoxGeometry(0.02, 0.11, 0.5), plate, half - 0.005, 0.56, 0)
      group.position.set(car.at[0], ground, -car.at[1])
      group.rotation.y = (car.turn * Math.PI) / 180
      group.visible = false
      this.group.add(group)
      this.cars.push({ person: car.person, group })
    }
  }

  /** Who is at home; somebody whose place is not known has no car here. Tells whether anything changed. */
  update(home: ReadonlySet<string>): boolean {
    let changed = false
    for (const { person, group } of this.cars) {
      if (group.visible === home.has(person)) continue
      group.visible = !group.visible
      changed = true
    }
    return changed
  }

  dispose(): void {
    for (const g of this.geometries) g.dispose()
    for (const m of this.materials) m.dispose()
  }
}
