import { describe, expect, it, vi } from 'vitest'

import { roomFile } from '@/huis/__tests__/room-file'
import { unpack } from '@/huis/model/lifelike'

import { fetchHouseRooms, readRoomFile, saveRoom } from '../houseRoom'
import type { ApiClient } from '../http'

const file = roomFile()
const parts = unpack(file)
const stored = { room: 'boven', level: 1, revision: 'b'.repeat(64), bytes: { shared: 1, phone: 1, desktop: 1 }, uploaded_at: null }

function fakeClient(answer: unknown) {
  const request = vi.fn().mockResolvedValue(answer)
  const bytes = vi.fn((path: string) => Promise.resolve(parts.get(/room\/(\w+)/.exec(path)?.[1] ?? '')?.slice() ?? new Uint8Array()))
  const client: ApiClient = { request, bytes, setAuthFailureHandler: vi.fn() }
  return { client, request, bytes }
}

describe('the lifelike room from the dashboard', () => {
  it('fetches only what this screen needs, of the revision that is stored', async () => {
    const { client, bytes } = fakeClient([stored])
    const [room] = await fetchHouseRooms('phone', client)
    expect(room?.level).toBe(1)
    // Nothing is fetched until its floor is wanted.
    expect(bytes).not.toHaveBeenCalled()
    const files = await room?.load()
    expect([...files?.keys() ?? []]).toEqual(['manifest', 'geometry', 'lm_lamp'])
    expect(files?.get('lm_lamp')).toHaveLength(1)
    expect(bytes.mock.calls.map(([path]) => path)).toEqual([`/api/house/room/shared?revision=${stored.revision}`, `/api/house/room/phone?revision=${stored.revision}`])
  })

  it('has nothing to fetch without a room', async () => {
    const { client, bytes } = fakeClient([])
    expect(await fetchHouseRooms('desktop', client)).toEqual([])
    expect(bytes).not.toHaveBeenCalled()
  })

  it('names every part after the whole file', async () => {
    const { client, request } = fakeClient([stored])
    const room = await readRoomFile(file)
    expect(room.name).toBe('Voorbeeldkamer')
    expect((await readRoomFile(roomFile({ name: ' Eérste verdieping!' }))).room).toBe('eerste-verdieping')
    await saveRoom(room, client)
    const forms = request.mock.calls.map(([, options]) => (options as { body: FormData }).body)
    expect(forms.map((f) => f.get('revision'))).toEqual([room.revision, room.revision, room.revision])
    expect(forms.map((f) => [f.get('room'), f.get('level')])).toEqual(Array.from({ length: 3 }, () => ['voorbeeldkamer', '0']))
    expect(room.revision).toMatch(/^[0-9a-f]{64}$/)
    await expect(readRoomFile(file.slice(0, 200))).rejects.toThrow()
  })
})
