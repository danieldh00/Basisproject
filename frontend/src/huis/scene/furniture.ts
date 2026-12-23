import type { Item, MaterialName } from '../model/schema'

/** One block of a piece of furniture: from-to in metres around the middle of its underside. */
export interface Block {
  x: [number, number]
  y: [number, number]
  z: [number, number]
  material: MaterialName
}

type Furniture = Extract<Item['shape'], 'sofa' | 'table' | 'chair' | 'bed'>

/** The round parts of a chesterfield: arms and back end in a roll of the same height, and the leather is buttoned. */
export interface Chesterfield {
  blocks: Block[]
  rolls: { from: [number, number, number]; to: [number, number, number]; radius: number }[]
  buttons: [number, number, number][]
}
export function chesterfield(w: number, d: number, h: number, material: MaterialName): Chesterfield {
  const [l, r, f, b] = [-w / 2, w / 2, -d / 2, d / 2]
  const radius = Math.min(0.11, h * 0.16)
  const thick = radius * 1.5
  const z = h - radius
  const blocks: Block[] = []
  const add = (x0: number, x1: number, y0: number, y1: number, z0: number, z1: number, m: MaterialName = material): void => {
    blocks.push({ x: [x0, x1], y: [y0, y1], z: [z0, z1], material: m })
  }
  for (const x of [l + 0.05, r - 0.11]) for (const y of [f + 0.05, b - 0.11]) add(x, x + 0.06, y, y + 0.06, 0, 0.08, 'wood')
  const [left, right, back] = [l + radius + thick / 2, r - radius - thick / 2, b - radius - thick / 2]
  add(left - 0.01, right + 0.01, f + 0.03, back + 0.01, 0.08, 0.27)
  add(left - thick, left, f + 0.02, b - 0.03, 0.08, z)
  add(right, right + thick, f + 0.02, b - 0.03, 0.08, z)
  add(left, right, back, back + thick, 0.08, z)
  const seats = Math.max(1, Math.round((right - left) / 0.7))
  const width = (right - left) / seats
  for (let i = 0; i < seats; i++) add(left + i * width + 0.006, left + (i + 1) * width - 0.006, f, back - 0.006, 0.27, 0.44)
  const rolls: Chesterfield['rolls'] = [
    { from: [left - thick / 2, f, z], to: [left - thick / 2, b - radius, z], radius },
    { from: [right + thick / 2, f, z], to: [right + thick / 2, b - radius, z], radius },
    { from: [l + radius, back + thick / 2, z], to: [r - radius, back + thick / 2, z], radius },
  ]
  // Buttons in a diamond pattern, on the inside of the back and the arms.
  const buttons: Chesterfield['buttons'] = []
  const rows = [0.5, 0.5 + (z - 0.55) / 2, z - 0.05]
  rows.forEach((height, row) => {
    const shift = row % 2 === 0 ? 0 : 0.075
    for (let x = left + 0.09 + shift; x < right - 0.05; x += 0.15) buttons.push([x, back, height])
    for (let y = f + 0.12 + shift; y < back - 0.05; y += 0.15) buttons.push([left, y, height], [right, y, height])
  })
  return { blocks, rolls, buttons }
}

/** An antique table: a top with a stepped edge, an apron with a drawer and turned legs on brass feet. */
export interface AntiqueTable {
  blocks: Block[]
  /** Outline of one leg: radius and height, from the bottom up. */
  leg: [number, number][]
  feet: [number, number][]
}
export function antiqueTable(w: number, d: number, h: number, material: MaterialName): AntiqueTable {
  const blocks: Block[] = []
  const slab = (inset: number, z0: number, z1: number): void => {
    blocks.push({ x: [inset - w / 2, w / 2 - inset], y: [inset - d / 2, d / 2 - inset], z: [z0, z1], material })
  }
  const apron = Math.min(0.12, h * 0.24)
  const under = h - 0.034 - apron
  slab(0, h - 0.014, h)
  slab(0.008, h - 0.024, h - 0.014)
  slab(0.018, h - 0.034, h - 0.024)
  slab(0.05, under, h - 0.034)
  slab(0.044, under, under + 0.01)
  // A drawer with two brass knobs in both long sides, and square blocks where the legs meet the apron.
  const [inX, inY] = [w / 2 - 0.068, d / 2 - 0.068]
  const feet: AntiqueTable['feet'] = [[-inX, -inY], [inX, -inY], [-inX, inY], [inX, inY]]
  for (const [x, y] of feet) blocks.push({ x: [x - 0.026, x + 0.026], y: [y - 0.026, y + 0.026], z: [under - 0.03, h - 0.034], material })
  const long = d >= w
  const reach = (long ? d : w) / 2 - 0.16
  for (const side of [-1, 1]) {
    const face = side * ((long ? w : d) / 2 - 0.05)
    const across = (from: number, to: number): [number, number] => (side < 0 ? [face - to, face - from] : [face + from, face + to])
    const put = (along: [number, number], out: [number, number], z: [number, number], m: MaterialName): void => {
      blocks.push(long ? { x: out, y: along, z, material: m } : { x: along, y: out, z, material: m })
    }
    put([-reach, reach], across(0, 0.005), [under + 0.02, h - 0.044], material)
    const middle = under + apron * 0.52
    for (const at of [-reach / 2, reach / 2]) put([at - 0.011, at + 0.011], across(0.005, 0.022), [middle - 0.011, middle + 0.011], 'metal')
  }
  const tall = under - 0.03
  const leg = ([[0.013, 0.03], [0.018, 0.06], [0.014, 0.1], [0.02, 0.2], [0.024, 0.45], [0.026, 0.62], [0.018, 0.7], [0.017, 0.74], [0.028, 0.79], [0.028, 0.84], [0.017, 0.89], [0.024, 0.95], [0.024, 1]] as const).map(([radius, part]): [number, number] => [radius, part * tall])
  return { blocks, leg, feet }
}

/** A straight piece at any slope. */
export interface Beam {
  from: [number, number, number]
  to: [number, number, number]
  /** The way its width points, made square to its length. */
  across: 'x' | 'y'
  /** Width, and the size at right angles to it. */
  wide: number
  thick: number
  /** A tube of `wide` instead of a flat piece. */
  round?: true
  material: MaterialName
}
export interface Frame { blocks: Block[]; beams: Beam[] }

/** A wooden top in a thin steel rim, on a steel V with a floor plate under both ends. */
export function steelTable(w: number, d: number, h: number, material: MaterialName): Frame {
  const [r, b] = [w / 2, d / 2]
  const long = d >= w
  const rim = 0.006
  const blocks: Block[] = [
    { x: [rim - r, r - rim], y: [rim - b, b - rim], z: [h - 0.05, h], material },
    { x: [-r, rim - r], y: [-b, b], z: [h - 0.052, h - 0.002], material: 'dark' },
    { x: [r - rim, r], y: [-b, b], z: [h - 0.052, h - 0.002], material: 'dark' },
    { x: [rim - r, r - rim], y: [-b, rim - b], z: [h - 0.052, h - 0.002], material: 'dark' },
    { x: [rim - r, r - rim], y: [b - rim, b], z: [h - 0.052, h - 0.002], material: 'dark' },
  ]
  const beams: Beam[] = []
  const reach = (long ? w : d) * 0.34
  const deep = 0.12
  for (const end of [-1, 1]) {
    const at = end * (long ? d : w) * 0.29
    const flat = (half: number, z0: number, z1: number): Block => {
      const [side, along]: [[number, number], [number, number]] = [[-half, half], [at - deep / 2 - 0.02, at + deep / 2 + 0.02]]
      return { x: long ? side : along, y: long ? along : side, z: [z0, z1], material: 'dark' }
    }
    blocks.push(flat(reach * 0.75, 0, 0.012), flat(reach + 0.05, h - 0.062, h - 0.052))
    for (const side of [-1, 1]) {
      const [low, high] = [side * 0.035, side * reach]
      beams.push({ from: long ? [low, at, 0.012] : [at, low, 0.012], to: long ? [high, at, h - 0.06] : [at, high, h - 0.06], across: long ? 'y' : 'x', wide: deep, thick: 0.05, material: 'dark' })
    }
  }
  return { blocks, beams }
}

/** An armchair on a steel frame that is open at the back, with leather stitched in diamonds. The back is at y+. */
export function steelChair(w: number, d: number, h: number, material: MaterialName): Frame {
  const [r, f, b] = [w / 2, -d / 2, d / 2]
  const tube = 0.026
  const [seat, arm] = [h * 0.54, h * 0.76]
  const inner = r - tube - 0.006
  const blocks: Block[] = [
    { x: [-inner, inner], y: [f + 0.03, b - 0.13], z: [seat - 0.09, seat], material },
    { x: [-r, r], y: [b - tube - 0.03, b - 0.03], z: [0, tube], material: 'dark' },
    { x: [-r, r], y: [f + 0.06, f + 0.06 + tube], z: [seat - 0.09 - tube, seat - 0.09], material: 'dark' },
  ]
  for (const side of [-1, 1]) {
    const x: [number, number] = side < 0 ? [-r, tube - r] : [r - tube, r]
    blocks.push(
      { x, y: [f + 0.04, b - 0.03], z: [0, tube], material: 'dark' },
      { x, y: [f + 0.04, f + 0.04 + tube], z: [tube, arm], material: 'dark' },
      { x, y: [f + 0.04, b - 0.07], z: [arm - tube, arm], material: 'dark' },
      { x: [x[0] - 0.004, x[1] + 0.004], y: [f + 0.1, b - 0.14], z: [arm - tube - 0.004, arm + 0.006], material },
    )
  }
  const [foot, top] = [b - 0.15, b - 0.035]
  const thick = 0.07
  const beams: Beam[] = [{ from: [0, foot, seat - 0.08], to: [0, top, h], across: 'x', wide: inner * 2, thick, material }]
  // The stitching: two crossing sets of lines on the seat and on the front of the back.
  const [width, low] = [inner * 2 - 0.04, seat + 0.03]
  const slope = (top - foot) / (h - seat + 0.08)
  const face = (z: number): number => foot + (z - seat + 0.08) * slope - (thick / 2) * Math.hypot(1, slope) - 0.001
  const seam = (p: [number, number, number], q: [number, number, number]): void => {
    beams.push({ from: p, to: q, across: 'x', wide: 0.003, thick: 0.002, material: 'leather' })
  }
  const lines = (tall: number, draw: (x0: number, v0: number, x1: number, v1: number) => void): void => {
    const steep = 1.5
    const step = width / 4
    for (let start = -tall / steep; start < width - 0.001; start += step) {
      const [from, to] = [Math.max(0, start), Math.min(width, start + tall / steep)]
      if (to - from < 0.02) continue
      const [v0, v1] = [(from - start) * steep, (to - start) * steep]
      draw(from - width / 2, v0, to - width / 2, v1)
      draw(width / 2 - from, v0, width / 2 - to, v1)
    }
  }
  lines(h - low - 0.02, (x0, v0, x1, v1) => {
    seam([x0, face(low + v0), low + v0], [x1, face(low + v1), low + v1])
  })
  lines(d - 0.2, (x0, v0, x1, v1) => {
    seam([x0, f + 0.04 + v0, seat + 0.001], [x1, f + 0.04 + v1, seat + 0.001])
  })
  return { blocks, beams }
}

/** A folding garden chair: crossed legs of tube, with cloth between the rails. The back is at y+. */
export function foldingChair(w: number, d: number, h: number, material: MaterialName): Frame {
  const [r, f, b] = [w / 2, -d / 2, d / 2]
  const tube = 0.024
  const [seat, arm] = [h * 0.41, h * 0.6]
  const [foot, top] = [b - 0.2, b - 0.012]
  const beams: Beam[] = []
  const blocks: Block[] = []
  const pipe = (from: [number, number, number], to: [number, number, number], across: 'x' | 'y' = 'x'): void => {
    beams.push({ from, to, across, wide: tube, thick: tube, round: true, material: 'metal' })
  }
  const inner = r - 0.05
  for (const side of [-1, 1]) {
    const [out, x] = [side * (r - tube / 2), side * inner]
    // From the front foot to the back of the arm, and from the back foot to the front of the seat.
    pipe([out, f + 0.05, 0.005], [out, b - 0.13, arm - 0.02])
    pipe([side * (r - tube * 1.6), b - 0.03, 0.005], [side * (r - tube * 1.6), f + 0.05, seat])
    pipe([x, f + 0.02, seat], [x, foot, seat - 0.02])
    pipe([x, foot, seat - 0.02], [x * 0.96, top - 0.01, h - 0.03])
    blocks.push({ x: side < 0 ? [-r, 0.045 - r] : [r - 0.045, r], y: [f + 0.08, b - 0.1], z: [arm - 0.02, arm], material })
  }
  pipe([-inner, f + 0.02, seat], [inner, f + 0.02, seat], 'y')
  pipe([-r, b - 0.045, 0.03], [r, b - 0.045, 0.03], 'y')
  // The bow at the top of the back is a little higher in the middle.
  pipe([-inner * 0.97, top - 0.01, h - 0.03], [-inner * 0.6, top, h - 0.012], 'y')
  pipe([-inner * 0.6, top, h - 0.012], [inner * 0.6, top, h - 0.012], 'y')
  pipe([inner * 0.6, top, h - 0.012], [inner * 0.97, top - 0.01, h - 0.03], 'y')
  const cloth = (from: [number, number, number], to: [number, number, number]): void => {
    beams.push({ from, to, across: 'x', wide: inner * 2 - 0.01, thick: 0.006, material })
  }
  cloth([0, f + 0.03, seat], [0, foot, seat - 0.02])
  const at = 0.9
  cloth([0, foot, seat], [0, foot + (top - foot) * at, seat + (h - seat) * at])
  return { blocks, beams }
}

/** A desk chair on a star with five castors: a high upholstered back that leans, a seat and two arms. The back is at y+. */
export interface OfficeChair {
  cushions: { x: number; wide: number; thick: number; along: [number, number][] }[]
  tubes: { from: [number, number, number]; to: [number, number, number]; radius: [number, number]; material: MaterialName }[]
  wheels: { at: [number, number, number]; radius: number; turn: number }[]
}
export function officeChair(w: number, d: number, h: number): OfficeChair {
  const [f, b] = [-d / 2, d / 2]
  const [seat, arm] = [h * 0.43, h * 0.6]
  const thick = 0.09
  const inner = w / 2 - 0.075
  const castor = 0.028
  const reach = Math.min(w, d) / 2 - castor
  const cushions: OfficeChair['cushions'] = [
    // The front edge of the seat rolls down a little.
    { x: 0, wide: inner * 2 - 0.02, thick, along: [[f + 0.05, seat - 0.075], [f + 0.12, seat - 0.045], [b - 0.14, seat - 0.05]] },
    { x: 0, wide: inner * 2, thick: thick * 0.95, along: [[b - 0.16, seat - 0.02], [b - 0.125, seat + (h - seat) * 0.35], [b - 0.095, seat + (h - seat) * 0.7], [b - 0.055, h - 0.004]] },
  ]
  const tubes: OfficeChair['tubes'] = [
    { from: [0, 0, 0.075], to: [0, 0, seat * 0.6], radius: [0.03, 0.03], material: 'dark' },
    { from: [0, 0, seat * 0.6], to: [0, 0, seat - 0.1], radius: [0.016, 0.016], material: 'metal' },
    { from: [0, 0, seat - 0.125], to: [0, 0, seat - 0.085], radius: [0.09, 0.12], material: 'dark' },
  ]
  for (const side of [-1, 1]) {
    const x = side * (w / 2 - 0.028)
    cushions.push({ x, wide: 0.055, thick: 0.034, along: [[f + 0.14, arm - 0.022], [b - 0.2, arm - 0.017], [b - 0.15, arm - 0.017]] })
    for (const [from, to] of [[[side * inner * 0.7, -0.06, seat - 0.1], [x, -0.05, seat - 0.06]], [[x, -0.05, seat - 0.06], [x, -0.03, arm - 0.03]]] as [[number, number, number], [number, number, number]][]) {
      tubes.push({ from, to, radius: [0.015, 0.013], material: 'dark' })
    }
  }
  const wheels: OfficeChair['wheels'] = []
  for (let i = 0; i < 5; i++) {
    const a = Math.PI / 2 + (i * Math.PI * 2) / 5
    const [x, y] = [Math.cos(a) * reach, Math.sin(a) * reach]
    tubes.push({ from: [0, 0, 0.1], to: [x, y, castor * 2 + 0.012], radius: [0.025, 0.014], material: 'metal' })
    wheels.push({ at: [x, y, castor], radius: castor, turn: a })
  }
  return { cushions, tubes, wheels }
}

/** Venetian blinds, let down with the slats shut, with a tape every half metre or so. */
export function blinds(w: number, d: number, h: number, material: MaterialName): Frame {
  const blocks: Block[] = [
    { x: [-w / 2, w / 2], y: [-d / 2, d / 2], z: [h - 0.06, h], material },
    { x: [-w / 2, w / 2], y: [-d * 0.4, d * 0.4], z: [0, 0.02], material },
  ]
  const beams: Beam[] = []
  const count = Math.max(1, Math.round((h - 0.08) / 0.055))
  // Each slat reaches just over the next one.
  const [lean, rise] = [d * 0.12, Math.min(d * 0.55, ((h - 0.12) / count) * 0.56)]
  for (let i = 0; i < count; i++) {
    const z = 0.05 + ((h - 0.12) * (i + 0.5)) / count
    beams.push({ from: [0, -lean, z - rise], to: [0, lean, z + rise], across: 'x', wide: w - 0.01, thick: 0.004, material })
  }
  const tapes = Math.max(2, Math.round(w / 0.6))
  for (let i = 0; i < tapes; i++) {
    const x = -w / 2 + (w * (i + 0.35)) / (tapes - 0.3)
    for (const y of [-d * 0.36, d * 0.36]) blocks.push({ x: [x - 0.015, x + 0.015], y: [y - 0.001, y + 0.001], z: [0.02, h - 0.06], material })
  }
  return { blocks, beams }
}

/** A panel radiator: pressed ribs, a grille on top, a valve and two pipes to the floor. Its back is at y+, against the wall. */
export function radiator(w: number, d: number, h: number, material: MaterialName): Frame {
  const [r, f, b] = [w / 2, -d / 2, d / 2]
  const deep = 0.016
  const blocks: Block[] = [
    { x: [-r, r], y: [f + 0.008, f + deep], z: [0, h - 0.012], material },
    // Air between the two plates, closed at the sides.
    { x: [-r + 0.01, r - 0.01], y: [f + deep, b - 0.012], z: [0.02, h - 0.03], material: 'dark' },
    { x: [-r, r], y: [b - 0.012, b], z: [0, h - 0.012], material },
    { x: [-r - 0.002, 0.01 - r], y: [f + 0.004, b], z: [0.015, h], material },
    { x: [r - 0.01, r + 0.002], y: [f + 0.004, b], z: [0.015, h], material },
    { x: [-r, r], y: [f + 0.004, f + 0.014], z: [h - 0.03, h], material },
  ]
  const beams: Beam[] = []
  const ribs = Math.max(3, Math.round((w - 0.03) / 0.05))
  const pitch = (w - 0.03) / ribs
  for (let i = 0; i < ribs; i++) {
    const x = 0.015 - r + (i + 0.5) * pitch
    beams.push({ from: [x, f + 0.013, 0.035], to: [x, f + 0.013, h - 0.045], across: 'x', wide: pitch * 0.62, thick: 0.01, round: true, material })
  }
  const slats = Math.max(4, Math.round(w / 0.03))
  for (let i = 0; i <= slats; i++) {
    const x = 0.012 - r + ((w - 0.024) * i) / slats
    blocks.push({ x: [x - 0.004, x + 0.004], y: [f + deep, b - 0.012], z: [h - 0.012, h - 0.004], material })
  }
  // The knob sits at the top of one side, the pipes come out of the floor or the wall below it.
  const y = (f + b) / 2
  beams.push(
    { from: [r, y, h - 0.07], to: [r + 0.035, y, h - 0.07], across: 'y', wide: 0.022, thick: 0.022, round: true, material: 'metal' },
    { from: [r + 0.03, y, h - 0.07], to: [r + 0.095, y, h - 0.07], across: 'y', wide: 0.042, thick: 0.042, round: true, material: 'white' },
    { from: [r + 0.03, y, h - 0.07], to: [r + 0.03, y, -0.08], across: 'x', wide: 0.015, thick: 0.015, round: true, material: 'white' },
    { from: [r - 0.05, y, 0.02], to: [r - 0.05, y, -0.08], across: 'x', wide: 0.015, thick: 0.015, round: true, material: 'white' },
  )
  return { blocks, beams }
}

/** Plain, calm furniture from a few blocks. The back or head end is at y+. */
export function furniture(shape: Furniture, w: number, d: number, h: number, material: MaterialName): Block[] {
  const blocks: Block[] = []
  const add = (x0: number, x1: number, y0: number, y1: number, z0: number, z1: number, m: MaterialName = material): void => {
    blocks.push({ x: [x0, x1], y: [y0, y1], z: [z0, z1], material: m })
  }
  const [l, r, f, b] = [-w / 2, w / 2, -d / 2, d / 2]
  const legs = (inset: number, size: number, top: number, m: MaterialName): void => {
    for (const x of [l + inset, r - inset - size]) for (const y of [f + inset, b - inset - size]) add(x, x + size, y, y + size, 0, top, m)
  }
  if (shape === 'table') {
    add(l, r, f, b, h - 0.04, h)
    legs(0.06, 0.055, h - 0.04, material)
  } else if (shape === 'chair') {
    const seat = h * 0.53
    add(l, r, f, b, seat - 0.05, seat)
    add(l + 0.02, r - 0.02, b - 0.05, b, seat + 0.06, h)
    legs(0.02, 0.035, seat - 0.05, 'wood')
  } else if (shape === 'bed') {
    // The headboard stands inside the length, so a bed against a wall does not stick into it.
    add(l, r, f, b - 0.05, 0.08, 0.3, 'wood')
    add(l - 0.02, r + 0.02, b - 0.05, b - 0.005, 0, h, 'wood')
    add(l + 0.02, r - 0.02, f + 0.02, b - 0.07, 0.3, 0.48, 'white')
  } else {
    const arm = Math.min(0.2, w * 0.16)
    add(l + 0.04, r - 0.04, f + 0.04, b - 0.04, 0.06, 0.24)
    add(l, l + arm, f, b, 0.1, h * 0.74)
    add(r - arm, r, f, b, 0.1, h * 0.74)
    add(l + arm, r - arm, b - 0.22, b, 0.1, h)
    const seats = Math.max(1, Math.round((w - 2 * arm) / 0.85))
    const width = (w - 2 * arm) / seats
    for (let i = 0; i < seats; i++) {
      const x = l + arm + i * width
      add(x + 0.01, x + width - 0.01, f, b - 0.22, 0.24, 0.43)
      add(x + 0.04, x + width - 0.04, b - 0.38, b - 0.22, 0.43, h + 0.03)
    }
  }
  return blocks
}
