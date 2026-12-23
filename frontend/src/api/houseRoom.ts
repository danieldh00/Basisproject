import { z } from 'zod'

import { readRoom, roomParts, unpack, type Files, type RoomPart } from '@/huis/model/lifelike'

import { ApiError } from './errors'
import { fingerprint, keep, readKept } from './houseStore'
import { api, type ApiClient } from './http'

/**
 * Client for the lifelike room of the 3D house (ADR 0092): private, so it comes from the dashboard for the signed-in owner.
 * One file is sent and fetched in parts, because together they are larger than one upload may be. What was fetched stays on
 * this device until somebody signs out.
 */
const path = '/api/house/room'
const oneRoom = z.object({
  data: z.object({
    revision: z.string().regex(/^[0-9a-f]{64}$/),
    bytes: z.record(z.string(), z.int().min(0)),
    uploaded_at: z.iso.datetime().nullable(),
  }).nullable(),
}).transform((answer) => answer.data)
export type StoredRoom = z.infer<typeof oneRoom>
/** As on the server (`HouseRoom::MAX_KILOBYTES`). */
const MAX_PART_BYTES = 7 * 1024 * 1024
export const MAX_ROOM_BYTES = roomParts.length * MAX_PART_BYTES

export function fetchStoredRoom(client: ApiClient = api): Promise<StoredRoom> {
  return client.request(path, { schema: oneRoom })
}

export function removeRoom(client: ApiClient = api): Promise<StoredRoom> {
  return client.request(path, { method: 'DELETE', schema: oneRoom })
}

async function part(revision: string, name: RoomPart, client: ApiClient): Promise<Files> {
  const kept = await readKept(`room-${name}`, revision)
  if (kept !== null) return unpack(kept)
  const bytes = await client.bytes(`${path}/${name}?revision=${revision}`)
  const files = unpack(bytes)
  void keep(`room-${name}`, revision, bytes.slice().buffer).catch(() => undefined)
  return files
}

/** What a small or a large screen needs, or null when the owner has no room file. */
export async function fetchHouseRoom(size: 'phone' | 'desktop', client: ApiClient = api): Promise<Files | null> {
  const stored = await fetchStoredRoom(client)
  if (stored === null) return null
  const [shared, own] = await Promise.all([part(stored.revision, 'shared', client), part(stored.revision, size, client)])
  return new Map([...shared, ...own])
}

export interface RoomFile {
  name: string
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
  return { name: room.name, revision, parts }
}

/** Sends the parts one by one; the server shows the new room once it has them all. */
export async function saveRoom(file: RoomFile, client: ApiClient = api): Promise<StoredRoom> {
  let stored: StoredRoom = null
  for (const [name, bytes] of file.parts) {
    const form = new FormData()
    form.set('revision', file.revision)
    form.set('file', new Blob([bytes], { type: 'application/octet-stream' }), 'kamer.bin')
    stored = await client.request(`${path}/${name}`, { method: 'POST', body: form, schema: oneRoom })
  }
  return stored
}
