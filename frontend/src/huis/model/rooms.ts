import type { Level, Point2, Room } from './schema'

export interface RoomSize {
  width: number
  depth: number
  area: number
  centre: Point2
}

/** Surface of the outline (shoelace), its bounding box, and a middle that lies inside for the usual L-shaped room. */
export function roomSize(room: Pick<Room, 'outline'>): RoomSize {
  let twice = 0
  let cx = 0
  let cy = 0
  room.outline.forEach(([x, y], i) => {
    const [nx, ny] = room.outline[(i + 1) % room.outline.length] ?? [x, y]
    const cross = x * ny - nx * y
    twice += cross
    cx += (x + nx) * cross
    cy += (y + ny) * cross
  })
  const xs = room.outline.map(([x]) => x)
  const ys = room.outline.map(([, y]) => y)
  const centre: Point2 = twice === 0 ? [xs[0] ?? 0, ys[0] ?? 0] : [cx / (3 * twice), cy / (3 * twice)]
  return { width: Math.max(...xs) - Math.min(...xs), depth: Math.max(...ys) - Math.min(...ys), area: Math.abs(twice) / 2, centre }
}

export function contains(outline: Point2[], [x, y]: Point2): boolean {
  let inside = false
  for (let i = 0, j = outline.length - 1; i < outline.length; j = i++) {
    const [ax, ay] = outline[i] ?? [0, 0]
    const [bx, by] = outline[j] ?? [0, 0]
    if (ay > y !== by > y && x < ((bx - ax) * (y - ay)) / (by - ay) + ax) inside = !inside
  }
  return inside
}

/** The rooms a floor opens with: those under the next floor, so a long extension does not make the house small in the picture. */
export function mainRooms(open: Pick<Level, 'rooms'>, above: Pick<Level, 'rooms'> | undefined): Room[] {
  const over = above?.rooms.flatMap((r) => r.outline) ?? []
  const [xs, ys] = [over.map((p) => p[0]), over.map((p) => p[1])]
  const under = open.rooms.filter((room) => {
    const [x, y] = roomSize(room).centre
    return x > Math.min(...xs) && x < Math.max(...xs) && y > Math.min(...ys) && y < Math.max(...ys)
  })
  return under.length === 0 ? open.rooms : under
}
