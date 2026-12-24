import { z } from 'zod'

import { readRoom, roomParts, unpack, type Files, type RoomPart, type RoomSource } from '@/huis/model/lifelike'

import { ApiError } from './errors'
import { fingerprint, keep, readKept } from './houseStore'
import { api, type ApiClient } from './http'

/**
 * Client for the lifelike rooms of the 3D house (ADR 0092, ADR 0095): private, so they come from the dashboard for the
 * signed-in owner. One file is sent and fetched in parts, because together they are larger than one upload may be. What was
 * fetched stays on this device until somebody signs out.
 */
const path = '/api/house/room'
const roomName = z.string().regex(/^[a-z0-9-]{1,40}$/)
const allRooms = z.object({
  data: z.array(z.object({
    room: roomName,
    level: z.int().min(0),
    revision: z.string().regex(/^[0-9a-f]{64}$/),
    bytes: z.record(z.string(), z.int().min(0)),
    uploaded_at: z.iso.datetime().nullable(),
  })),
}).transform((answer) => answer.data)
export type StoredRoom = z.infer<typeof allRooms>[number]
/** As on the server (`HouseRoom::MAX_KILOBYTES`). */
const MAX_PART_BYTES = 7 * 1024 * 1024
export const MAX_ROOM_BYTES = roomParts.length * MAX_PART_BYTES

export function fetchStoredRooms(client: ApiClient = api): Promise<StoredRoom[]> {
  return client.request(path, { schema: allRooms })
}

export function removeRoom(room: string, client: ApiClient = api): Promise<StoredRoom[]> {
  return client.request(`${path}?room=${encodeURIComponent(room)}`, { method: 'DELETE', schema: allRooms })
}

async function part({ room, revision }: StoredRoom, name: RoomPart, client: ApiClient): Promise<Files> {
  const kept = await readKept(`room-${room}-${name}`, revision)
  if (kept !== null) return unpack(kept)
  const bytes = await client.bytes(`${path}/${name}?revision=${revision}`)
  const files = unpack(bytes)
  void keep(`room-${room}-${name}`, revision, bytes.slice().buffer).catch(() => undefined)
  return files
}

/** The rooms there are, each with a way to fetch what a small or a large screen needs of it. */
export async function fetchHouseRooms(size: 'phone' | 'desktop', client: ApiClient = api, list = (): Promise<StoredRoom[]> => fetchStoredRooms(client)): Promise<RoomSource[]> {
  return (await list()).map((stored) => ({
    level: stored.level,
    load: async () => {
      const [shared, own] = await Promise.all([part(stored, 'shared', client), part(stored, size, client)])
      return new Map([...shared, ...own])
    },
  }))
}

export interface RoomFile {
  name: string
  /** The name as an address: the same name replaces the room that was there. */
  room: string
  level: number
  revision: string
  parts: Map<RoomPart, Uint8Array<ArrayBuffer>>
}

/** Checks a chosen file before anything is sent; throws when it is not a complete room. */
export async function readRoomFile(bytes: Uint8Array<ArrayBuffer>): Promise<RoomFile> {
  const outer = unpack(bytes)
  const parts = new Map<RoomPart, Uint8Array<ArrayBuffer>>()
  for (const name of roomParts) {
    const own = outer.get(name)
    if (own === undefined || own.length > MAX_PART_BYTES) throw new Error('Kamerbestand is niet compleet.')
    unpack(own)
    parts.set(name, own.slice())
  }
  const room = readRoom(unpack(parts.get('shared') ?? new Uint8Array()))
  // The name of the file is what is in it: the same file twice changes nothing.
  const revision = await fingerprint(bytes)
  if (revision === null) throw new ApiError('No digest', 0, 'Deze browser kan het bestand niet lezen.')
  return { name: room.name, room: addressOf(room.name), level: room.level, revision, parts }
}

/** "Eerste verdieping" becomes "eerste-verdieping". */
const addressOf = (name: string): string => name.normalize('NFD').toLowerCase().replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').slice(0, 40).replace(/^-|-$/g, '') || 'kamer'

/** Sends the parts one by one; the server shows the new room once it has them all. */
export async function saveRoom(file: RoomFile, client: ApiClient = api): Promise<StoredRoom[]> {
  let stored: StoredRoom[] = []
  for (const [name, bytes] of file.parts) {
    const form = new FormData()
    form.set('room', file.room)
    form.set('level', String(file.level))
    form.set('revision', file.revision)
    form.set('file', new Blob([bytes], { type: 'application/octet-stream' }), 'kamer.bin')
    stored = await client.request(`${path}/${name}`, { method: 'POST', body: form, schema: allRooms })
  }
  return stored
}
