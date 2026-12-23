import { describe, expect, it, vi } from 'vitest'

import { roomFile } from '@/huis/__tests__/room-file'
import { unpack } from '@/huis/model/lifelike'

import { fetchHouseRoom, readRoomFile, saveRoom } from '../houseRoom'
import type { ApiClient } from '../http'

const file = roomFile()
const parts = unpack(file)
const stored = { revision: 'b'.repeat(64), bytes: { shared: 1, phone: 1, desktop: 1 }, uploaded_at: null }

function fakeClient(answer: unknown) {
  const request = vi.fn().mockResolvedValue(answer)
  const bytes = vi.fn((path: string) => Promise.resolve(parts.get(/room\/(\w+)/.exec(path)?.[1] ?? '')?.slice() ?? new Uint8Array()))
  const client: ApiClient = { request, bytes, setAuthFailureHandler: vi.fn() }
  return { client, request, bytes }
}

describe('the lifelike room from the dashboard', () => {
  it('fetches only what this screen needs, of the revision that is stored', async () => {
    const { client, bytes } = fakeClient(stored)
    const files = await fetchHouseRoom('phone', client)
    expect([...files?.keys() ?? []]).toEqual(['manifest', 'geometry', 'lm_lamp'])
    expect(files?.get('lm_lamp')).toHaveLength(1)
    expect(bytes.mock.calls.map(([path]) => path)).toEqual([`/api/house/room/shared?revision=${stored.revision}`, `/api/house/room/phone?revision=${stored.revision}`])
  })

  it('has nothing to fetch without a room', async () => {
    const { client, bytes } = fakeClient(null)
    expect(await fetchHouseRoom('desktop', client)).toBeNull()
    expect(bytes).not.toHaveBeenCalled()
  })

  it('names every part after the whole file', async () => {
    const { client, request } = fakeClient(stored)
    const room = await readRoomFile(file)
    expect(room.name).toBe('Voorbeeldkamer')
    await saveRoom(room, client)
    const forms = request.mock.calls.map(([, options]) => (options as { body: FormData }).body)
    expect(forms.map((f) => f.get('revision'))).toEqual([room.revision, room.revision, room.revision])
    expect(room.revision).toMatch(/^[0-9a-f]{64}$/)
    await expect(readRoomFile(file.slice(0, 200))).rejects.toThrow()
  })
})
