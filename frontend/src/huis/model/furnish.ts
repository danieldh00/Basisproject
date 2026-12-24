import { along, areaFoot, footOf, followers, isMoved, outward, overlapOf, plainTurn, settled, troubleOf, type Foot, type Pose, type Standing } from './furniture'
import type { RoomPlan } from './lifelike'
import { contains } from './rooms'
import type { Point2 } from './schema'

/**
 * Proposes other arrangements of a room (ADR 0102), worked out on the page from its own measurements: no service is asked.
 * It tries many places for the seating and the dining table, leaves out what does not fit or shuts somebody in, and keeps the
 * best one of each idea.
 */
export interface Proposal {
  id: string
  name: string
  /** What is good about it, and what is not. */
  good: string[]
  less: string[]
  poses: Map<string, Pose>
}
interface Idea { id: string; name: string; fits: (setup: Setup) => boolean }
interface Setup { sofa: Pose; seats: Standing[]; all: Standing[]; walk: number; score: number }

const CELL = 0.1
const STEP = 0.2
/** Half the width somebody needs to walk, widest first; less than the last one is no way through. */
const WIDTHS = [0.45, 0.4, 0.35, 0.3, 0.25]
/** What a metre of width counts for. */
const WALK = 3
/** What it costs to move the dining table as well: only for a way through that is clearly wider. */
const MOVED = 0.7
/** Somebody walks around a low lamp. */
const LAMP = 0.2
/** So many places of the sofa are worked out completely per idea. */
const TRIED = 6
/** From here on something counts as standing elsewhere. */
const FAR = 0.45

const cm = (metres: number): number => Math.round(metres * 100) / 100
const away = (a: Point2, b: Point2): number => Math.hypot(a[0] - b[0], a[1] - b[1])
const turned = (a: number, b: number): number => Math.abs(plainTurn(a - b))
const samePlace = (a: Pose, b: Pose): boolean => away(a.at, b.at) < FAR && turned(a.turn, b.turn) < 30
const holds = (foot: Foot, [x, y]: Point2, more: number): boolean => {
  const angle = (-foot.turn * Math.PI) / 180
  const [dx, dy] = [x - foot.at[0], y - foot.at[1]]
  const [u, v] = [Math.cos(angle) * dx - Math.sin(angle) * dy, Math.sin(angle) * dx + Math.cos(angle) * dy]
  return Math.hypot(Math.max(0, Math.abs(u) - foot.w / 2), Math.max(0, Math.abs(v) - foot.d / 2)) < more
}

interface Grid { nx: number; ny: number; spots: Point2[]; inside: boolean[]; doors: number[]; near: boolean[]; fixed: Float64Array }

/** How far each square of the floor is from the nearest of these. */
function clearance(spots: Point2[], feet: Foot[], start?: Float64Array): Float64Array {
  const result = start === undefined ? new Float64Array(spots.length).fill(9) : start.slice()
  for (const foot of feet) {
    const angle = (-foot.turn * Math.PI) / 180
    const [c, s, w, d] = [Math.cos(angle), Math.sin(angle), foot.w / 2, foot.d / 2]
    for (let i = 0; i < spots.length; i++) {
      const spot = spots[i]
      if (spot === undefined) continue
      const dx = spot[0] - foot.at[0]
      const dy = spot[1] - foot.at[1]
      const u = Math.max(0, Math.abs(c * dx - s * dy) - w)
      const v = Math.max(0, Math.abs(s * dx + c * dy) - d)
      const far = Math.sqrt(u * u + v * v)
      if (far < (result[i] ?? 0)) result[i] = far
    }
  }
  return result
}

const grids = new WeakMap<RoomPlan, Grid>()
function gridOf(plan: RoomPlan): Grid {
  const known = grids.get(plan)
  if (known !== undefined) return known
  const [xs, ys] = [plan.outline.map((p) => p[0]), plan.outline.map((p) => p[1])]
  const [x0, y0] = [Math.min(...xs), Math.min(...ys)]
  const [nx, ny] = [Math.ceil((Math.max(...xs) - x0) / CELL), Math.ceil((Math.max(...ys) - y0) / CELL)]
  const all = Array.from({ length: nx * ny }, (_, i): Point2 => [x0 + ((i % nx) + 0.5) * CELL, y0 + (Math.floor(i / nx) + 0.5) * CELL])
  const inside = all.map((p) => contains(plan.outline, p))
  const doors = plan.doors.map((d) => {
    let best = -1
    let least = Infinity
    all.forEach((p, i) => {
      if (inside[i] !== true || away(p, d.at) >= least) return
      best = i
      least = away(p, d.at)
    })
    return best
  })
  const grid = { nx, ny, spots: all, inside, doors, near: all.map((p) => plan.doors.some((d) => away(p, d.at) < 0.5)), fixed: clearance(all, plan.fixed.map(areaFoot)) }
  grids.set(plan, grid)
  return grid
}

/** The width of the widest way that joins all doors, in metres; 0 when there is none. */
export function walkway(all: Standing[], plan: RoomPlan): number {
  const { nx, spots: squares, inside, doors, near, fixed } = gridOf(plan)
  const [first, ...others] = doors
  const widest = 2 * (WIDTHS[0] ?? 0)
  if (first === undefined) return widest
  const feet = all.filter((s) => s.there && s.piece.kind !== 'rug').map((s) => footOf(s.piece, s.pose))
  const room = clearance(squares, feet, fixed)
  // Nobody bumps a head on a lamp that hangs above something.
  const lamps = plan.lamps.filter((l) => l.low && !feet.some((f) => holds(f, l.at, 0.01)))
  const lamp = lamps.length === 0 ? null : squares.map((p) => Math.min(...lamps.map((l) => away(l.at, p))))
  for (const half of WIDTHS) {
    // Right at a door its own frame is the measure.
    const free = (i: number): boolean => inside[i] === true && (room[i] ?? 0) >= (near[i] === true ? 0.2 : half - CELL * 0.4) && (lamp === null || (lamp[i] ?? 9) >= LAMP + half * 0.5)
    const seen = new Uint8Array(squares.length)
    const queue = [first]
    seen[first] = 1
    for (let i = queue.pop(); i !== undefined; i = queue.pop()) {
      const x = i % nx
      for (const next of [x > 0 ? i - 1 : -1, x < nx - 1 ? i + 1 : -1, i - nx, i + nx]) {
        if (next < 0 || next >= squares.length || seen[next] === 1 || !free(next)) continue
        seen[next] = 1
        queue.push(next)
      }
    }
    if (others.every((d) => seen[d] === 1)) return 2 * half
  }
  return 0
}

/** Where the back of something looks: how far the nearest wall is behind it. */
function behind(plan: RoomPlan, piece: Standing['piece'], pose: Pose): number {
  for (let far = 0; far < 1.5; far += 0.05) {
    if (!contains(plan.outline, outward(pose, [0, piece.size[1] / 2 + far + 0.03]))) return far
  }
  return Infinity
}
const atWindow = (plan: RoomPlan, pose: Pose, depth: number): boolean => plan.windows.some((w) => holds(areaFoot(w), outward(pose, [0, depth / 2 + 0.2]), 0.45))

export function proposals(all: Standing[], plan: RoomPlan | undefined): Proposal[] {
  // What is there now decides which pieces take part, and where they stand in the room file is what they are compared with.
  const home = all.filter((s) => s.there).map((s): Standing => ({ ...s, pose: { at: s.piece.at, turn: s.piece.turn } }))
  const found = home.find((s) => s.piece.kind === 'sofa')
  if (plan === undefined || found === undefined) return []
  const sofa = found
  const room = plan
  const of = (kind: string): Standing[] => home.filter((s) => s.piece.kind === kind)
  const [table] = of('table')
  const chairs = table === undefined ? [] : followers(table, home)
  const [coffee] = of('coffee')
  // The coffee table stands in for the middle of the seating. One that is new here goes to its place in front of the sofa.
  const ahead = coffee === undefined ? null : ((): Pose => {
    const now = { at: outward({ at: [0, 0], turn: -sofa.pose.turn }, [coffee.pose.at[0] - sofa.pose.at[0], coffee.pose.at[1] - sofa.pose.at[1]]), turn: coffee.pose.turn - sofa.pose.turn }
    return away(now.at, [0, 0]) < 2.2 ? now : { at: [0, -(sofa.piece.size[1] / 2 + 0.4 + coffee.piece.size[1] / 2)], turn: 0 }
  })()
  const rugs = of('rug').filter((r) => away(r.pose.at, sofa.pose.at) < 2.5)
  const seats = of('seat')
  const plants = of('plant')
  const rest = home.filter((s) => ![sofa, coffee, table, ...chairs, ...rugs, ...seats, ...plants].includes(s))
  const tableLamp = room.lamps.find((l) => l.over === 'table')
  const coffeeLamp = room.lamps.find((l) => l.over === 'coffee')
  const centre = (pose: Pose): Point2 => outward(pose, [0, -(sofa.piece.size[1] / 2 + 0.9)])
  const fine = (one: Standing, others: Standing[]): boolean => troubleOf(one, [...others, one], room) === null

  /** The seating without its loose seats: null when it does not fit. */
  function seating(pose: Pose): Standing[] | null {
    const own: Standing[] = [{ ...sofa, pose }]
    for (const r of rugs) own.push({ ...r, pose: along(sofa.pose, pose, r.pose) })
    if (coffee !== undefined && ahead !== null) own.push({ ...coffee, pose: { at: outward(pose, ahead.at), turn: plainTurn(ahead.turn + pose.turn) } })
    return own.every((s) => fine(s, own)) ? own : null
  }

  /** Opposite the sofa, at its ends or at an angle; as it was comes first. */
  function seatPlaces(seat: Standing, pose: Pose): Pose[] {
    const reach = sofa.piece.size[1] / 2 + 0.45 + (coffee?.piece.size[1] ?? 0.6)
    const side = sofa.piece.size[0] / 2 + seat.piece.size[1] / 2 + 0.05
    const list: { at: Point2; turn: number }[] = [
      { at: [0, -(reach + 0.4 + seat.piece.size[1] / 2)], turn: 180 },
      ...[-1, 1].flatMap((s) => [{ at: [s * side, -reach * 0.85] as Point2, turn: s * 90 }, { at: [s * (side - 0.15), -(reach + 0.35)] as Point2, turn: s * 135 }]),
    ]
    return [along(sofa.pose, pose, seat.pose), ...list.map((p) => ({ at: outward(pose, p.at), turn: plainTurn(p.turn + pose.turn) }))]
  }

  const dining = ((): Standing[][] => {
    if (table === undefined) return [[]]
    const at = (pose: Pose): Standing[] => [{ ...table, pose }, ...chairs.map((c) => ({ ...c, pose: along(table.pose, pose, c.pose) }))]
    const list = [at(table.pose)]
    for (const turn of [table.pose.turn, plainTurn(table.pose.turn + 90)]) {
      for (const [x, y] of spots(room, 0.3)) list.push(at({ at: [x, y], turn }))
    }
    return list.filter((set) => set.every((s) => fine(s, set)))
  })()

  /** Everything around one place of the sofa, as good as it gets. */
  function complete(pose: Pose, wanted: (set: Setup) => boolean): Setup | null {
    const own = seating(pose)
    if (own === null) return null
    const tables = dining.filter((set) => set.every((s) => fine(s, own)))
      .sort((a, b) => diningScore(b) - diningScore(a)).slice(0, 3)
    // Turned the other way as well, when there is room for it.
    const across = dining.filter((set) => table !== undefined && turned(set[0]?.pose.turn ?? 0, table.pose.turn) > 45 && set.every((s) => fine(s, own))).sort((a, b) => diningScore(b) - diningScore(a)).slice(0, 2)
    let best: Setup | null = null
    for (const eat of table === undefined ? [[]] : [...tables, ...across]) {
      let sets = [[...rest, ...own, ...eat]]
      for (const seat of seats) {
        sets = sets.flatMap((set) => seatPlaces(seat, pose).map((p): Standing => ({ ...seat, pose: settled(seat.piece, p, room) })).filter((s) => fine(s, set) && outwardness(s.pose, centre(pose)) > 0.3).map((s) => [...set, s])).slice(0, 4)
      }
      for (const set of sets) {
        for (const plant of plants) {
          const spot = plantSpot(plant, set)
          if (spot !== null) set.push(spot)
        }
        if (set.length !== home.length) continue
        const setup: Setup = { sofa: pose, seats: set.filter((s) => s.piece.kind === 'seat'), all: set, walk: 0, score: 0 }
        if (!wanted(setup)) continue
        // Finding the way through takes the longest: only for what could still be the best.
        setup.score = scoreOf(setup)
        if (setup.score + WALK * 2 * (WIDTHS[0] ?? 0) <= (best?.score ?? -Infinity)) continue
        setup.walk = walkway(set, room)
        setup.score += WALK * setup.walk
        if (setup.walk > 0 && (best === null || setup.score > best.score)) best = setup
      }
    }
    return best
  }

  const lampAway = (set: Standing[]): number => {
    const now = set.find((s) => s.piece.kind === 'table')
    return now === undefined || tableLamp === undefined ? 0 : away(now.pose.at, tableLamp.at)
  }
  const moving = (pose: Pose | undefined): number => (table === undefined || pose === undefined || (away(pose.at, table.pose.at) < 0.05 && turned(pose.turn, table.pose.turn) < 5) ? 0 : samePlace(pose, table.pose) ? MOVED / 2 : MOVED)
  function diningScore(set: Standing[]): number {
    const [first] = set
    return first === undefined || table === undefined ? 0 : -lampAway(set) - away(first.pose.at, table.pose.at) * 0.2 - moving(first.pose)
  }

  /** A plant stays, or goes to the free corner with the most light. */
  function plantSpot(plant: Standing, set: Standing[]): Standing | null {
    if (fine(plant, set)) return plant
    const wall = plant.piece.size[0] / 2 + 0.1
    const list = spots(room, 0.2).map((at): Standing => ({ ...plant, pose: settled(plant.piece, { at, turn: plant.pose.turn }, room) }))
      .filter((s) => fine(s, set) && [[wall, 0], [-wall, 0], [0, wall], [0, -wall]].filter(([dx = 0, dy = 0]) => !contains(room.outline, [s.pose.at[0] + dx, s.pose.at[1] + dy])).length > 0)
    const light = (s: Standing): number => Math.min(...room.windows.map((w) => away(areaFoot(w).at, s.pose.at)), 9)
    return list.sort((a, b) => light(a) - light(b))[0] ?? null
  }

  function scoreOf({ sofa: pose, seats: loose, all: set }: Setup): number {
    const wall = behind(room, sofa.piece, pose)
    const over = coffee === undefined || coffeeLamp === undefined ? 0 : Math.min(2.5, away(centre(pose), coffeeLamp.at))
    // Who sits down sees who comes in.
    const looks = room.doors.filter((d) => outwardness(pose, d.at) > 0).length
    const talk = loose.filter((s) => outwardness(s.pose, centre(pose)) > 0.5 && away(s.pose.at, centre(pose)) < 1.9).length
    const heater = room.fixed.some((f) => f.heater && overlapOf(areaFoot(f), { at: outward(pose, [0, 0.15]), turn: pose.turn, w: sofa.piece.size[0], d: sofa.piece.size[1] }) > 0)
    return (wall < 0.15 ? 1 : wall < 0.7 ? -0.5 : 0.2) - over * 0.5 - lampAway(set) * 0.6 - moving(set.find((s) => s.piece.kind === 'table')?.pose) + looks * 0.3 + talk * 0.5 - (heater ? 0.4 : 0)
  }

  const eats = (s: Setup): Pose | undefined => s.all.find((o) => o.piece.kind === 'table')?.pose
  const tableStays = (s: Setup): boolean => table === undefined || samePlace(eats(s) ?? table.pose, table.pose)
  const sofaStays = (s: Setup): boolean => samePlace(s.sofa, sofa.pose)
  const free = (s: Setup): boolean => behind(room, sofa.piece, s.sofa) > 0.9
  const window = (s: Setup): boolean => atWindow(room, s.sofa, sofa.piece.size[1]) && behind(room, sofa.piece, s.sofa) < 0.6
  const swapped = (s: Setup): boolean => {
    const now = eats(s)
    return now !== undefined && table !== undefined && away(now.at, sofa.pose.at) < away(now.at, table.pose.at) && away(s.sofa.at, table.pose.at) < away(s.sofa.at, sofa.pose.at)
  }
  const ideas: Idea[] = [
    { id: 'stoel', name: 'Stoel op een andere plek', fits: (s) => sofaStays(s) && tableStays(s) && s.seats.some((c) => !samePlace(c.pose, c.piece)) },
    { id: 'raam', name: 'Bank voor het raam', fits: (s) => !sofaStays(s) && window(s) && !swapped(s) },
    { id: 'midden', name: 'Bank midden in de kamer', fits: (s) => !sofaStays(s) && free(s) && !swapped(s) && (table === undefined || outwardness(s.sofa, eats(s)?.at ?? table.pose.at) < -0.5) },
    { id: 'muur', name: 'Bank langs een andere muur', fits: (s) => !sofaStays(s) && !free(s) && !atWindow(room, s.sofa, sofa.piece.size[1] + 1) && !swapped(s) && turned(s.sofa.turn, sofa.pose.turn) > 45 },
    { id: 'tafel', name: 'Eettafel gedraaid', fits: (s) => sofaStays(s) && table !== undefined && turned(eats(s)?.turn ?? 0, table.pose.turn) > 45 },
    { id: 'ruil', name: 'Zithoek en eethoek geruild', fits: swapped },
  ]

  const wide = walkway(home, room)
  const places: Pose[] = [sofa.pose]
  for (const quarter of [0, 90, 180, 270]) {
    for (const at of spots(room, STEP)) places.push(settled(sofa.piece, { at, turn: sofa.pose.turn + quarter }, room))
  }
  const once = [...new Map(places.map((p) => [`${String(p.at)}/${String(p.turn)}`, p])).values()]
  /** Back towards the wall or the heater behind it, when that is close. */
  function pushed(pose: Pose): Pose {
    let now = pose
    for (let i = 0; i < 12; i++) {
      const next = { ...now, at: outward(now, [0, 0.03]) }
      if (!fine({ ...sofa, pose: { ...next, at: outward(next, [0, 0.03]) } }, [])) return { ...now, at: [cm(now.at[0]), cm(now.at[1])] }
      now = next
    }
    return pose
  }
  const possible = once.filter((p) => fine({ ...sofa, pose: p }, [])).map((p) => (samePlace(p, sofa.pose) ? sofa.pose : pushed(p))).filter((p) => seating(p) !== null)
  const rough = (pose: Pose): number => scoreOf({ sofa: pose, seats: [], all: [], walk: 0, score: 0 })
  /** Whether an idea can still come true with the sofa here; only what depends on the sofa. */
  const hopeful = (idea: Idea, pose: Pose): boolean => {
    const setup: Setup = { sofa: pose, seats: [], all: [], walk: 0, score: 0 }
    if (idea.id === 'stoel' || idea.id === 'tafel') return samePlace(pose, sofa.pose)
    if (idea.id === 'ruil') return table !== undefined && away(pose.at, table.pose.at) < away(pose.at, sofa.pose.at)
    return idea.fits({ ...setup, all: home })
  }
  return ideas.flatMap((idea) => {
    const own = possible.filter((p) => hopeful(idea, p)).sort((a, b) => rough(b) - rough(a))
    const best = spread(own, TRIED).flatMap((p) => complete(p, idea.fits) ?? []).sort((a, b) => b.score - a.score)[0]
    return best === undefined || !best.all.some(isMoved) ? [] : [{ id: idea.id, name: idea.name, ...words(best), poses: new Map(best.all.map((s) => [s.piece.id, { at: [cm(s.pose.at[0]), cm(s.pose.at[1])], turn: Math.round(plainTurn(s.pose.turn)) }])) }]
  })

  function words(setup: Setup): { good: string[]; less: string[] } {
    const good: string[] = []
    const less: string[] = []
    // Compared with the room as it is: what stays the same says nothing.
    const [walk, now] = [setup.walk, wide].map((v) => Math.round(v * 100))
    if (walk !== undefined && now !== undefined && walk !== now) (walk > now ? good : less).push(`Looproute ${walk > now ? 'breder' : 'smaller'}: ongeveer ${String(walk)} cm, nu ${String(now)} cm`)
    if (tableLamp !== undefined && table !== undefined) {
      const far = lampAway(setup.all)
      if (far >= 0.35) less.push(`Lamp hangt ${far.toFixed(1).replace('.', ',')} m naast de eettafel`)
    }
    if (coffee !== undefined && coffeeLamp !== undefined) {
      const now = setup.all.find((s) => s.piece.id === coffee.piece.id)
      if (now === undefined || !holds(footOf(now.piece, now.pose), coffeeLamp.at, 0.25)) less.push(coffeeLamp.low ? 'Hanglamp hangt los in de kamer, daar loop je tegenaan' : 'Hanglamp hangt niet boven de salontafel')
    }
    const back = { at: outward(setup.sofa, [0, 0.2]), turn: setup.sofa.turn, w: sofa.piece.size[0], d: sofa.piece.size[1] }
    if (room.fixed.some((f) => f.heater && overlapOf(areaFoot(f), back) > 0)) less.push('Bank staat voor de verwarming')
    if (setup.seats.some((s) => turned(s.pose.turn, setup.sofa.turn) > 150)) good.push('Stoel recht tegenover de bank')
    if (less.length === 0 && good.length === 0) good.push('Past, en de looproute blijft even breed')
    return { good, less }
  }
}

/** How much something looks at a point: 1 straight at it, -1 with its back to it. */
function outwardness(pose: Pose, point: Point2): number {
  const front = outward({ at: [0, 0], turn: pose.turn }, [0, -1])
  const far = away(pose.at, point)
  return far < 0.01 ? 0 : ((point[0] - pose.at[0]) * front[0] + (point[1] - pose.at[1]) * front[1]) / far
}

/** Places to try, only in the part of the room that is meant for furniture. */
function spots(plan: RoomPlan, step: number): Point2[] {
  const area = plan.living ?? plan.outline
  const [xs, ys] = [area.map((p) => p[0]), area.map((p) => p[1])]
  const list: Point2[] = []
  for (let x = Math.min(...xs) + step / 2; x < Math.max(...xs); x += step) {
    for (let y = Math.min(...ys) + step / 2; y < Math.max(...ys); y += step) if (contains(area, [x, y])) list.push([x, y])
  }
  return list
}

/** The first ones that do not stand almost on the same spot. */
function spread(list: Pose[], most: number): Pose[] {
  const kept: Pose[] = []
  for (const p of list) {
    if (kept.length >= most) break
    if (!kept.some((k) => away(k.at, p.at) < 0.35 && turned(k.turn, p.turn) < 30)) kept.push(p)
  }
  return kept
}

