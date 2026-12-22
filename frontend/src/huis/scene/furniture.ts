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
    add(l - 0.01, r + 0.01, f, b - d * 0.32, 0.42, 0.53)
    const pillows = w > 1.2 ? 2 : 1
    const width = (w - 0.16) / pillows
    for (let i = 0; i < pillows; i++) add(l + 0.08 + i * width + 0.03, l + 0.08 + (i + 1) * width - 0.03, b - 0.46, b - 0.08, 0.48, 0.6, 'white')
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
