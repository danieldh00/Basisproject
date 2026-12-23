import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { roomFile } from '@/huis/__tests__/room-file'

import HouseRoomForm from '../HouseRoomForm.vue'

const stored = { room: 'voorbeeldkamer', level: 0, revision: 'a'.repeat(64), bytes: { shared: 700_000, phone: 1_600_000, desktop: 4_000_000 }, uploaded_at: '2026-12-22T10:00:00Z' }
const none: [number, unknown] = [200, { data: [] }]

async function open(routes: Routes) {
  const calls = stubFetch(routes)
  const wrapper = mount(HouseRoomForm)
  await flushPromises()
  const choose = async (content: Uint8Array<ArrayBuffer>): Promise<void> => {
    const input = wrapper.get<HTMLInputElement>('input[type=file]')
    Object.defineProperty(input.element, 'files', { value: [new File([content], 'kamer.kamer')], configurable: true })
    await input.trigger('change')
    await vi.waitFor(async () => {
      await flushPromises()
      expect(wrapper.text()).toMatch(/, geplaatst|geen kamerbestand\. Kies|wachtwoord/i)
    })
  }
  return { calls, wrapper, choose }
}

describe('HouseRoomForm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('sends the three parts of a room one after the other', async () => {
    const { calls, wrapper, choose } = await open({
      'GET /api/house/room': none,
      'POST /api/house/room/shared': none,
      'POST /api/house/room/phone': none,
      'POST /api/house/room/desktop': [200, { data: [stored] }],
    })
    expect(wrapper.text()).toContain('Nog geen kamerbestand.')
    await choose(roomFile())
    expect(wrapper.text()).toContain('6,3 MB, geplaatst')
    expect(calls).toEqual(['GET /api/house/room', 'POST /api/house/room/shared', 'POST /api/house/room/phone', 'POST /api/house/room/desktop'])
  })

  it('lists every room and removes only the one that was confirmed', async () => {
    const upstairs = { ...stored, room: 'eerste-verdieping', level: 1, revision: 'b'.repeat(64) }
    const { calls, wrapper } = await open({ 'GET /api/house/room': [200, { data: [stored, upstairs] }], 'DELETE /api/house/room?room=eerste-verdieping': [200, { data: [stored] }] })
    expect(wrapper.findAll('li').map((l) => l.text().split(':')[0])).toEqual(['Voorbeeldkamer', 'Eerste verdieping'])
    await wrapper.get('[aria-label="Eerste verdieping verwijderen"]').trigger('click')
    expect(calls).toHaveLength(1)
    await wrapper.get('li .btn-primary').trigger('click')
    await flushPromises()
    expect(calls[calls.length - 1]).toBe('DELETE /api/house/room?room=eerste-verdieping')
    expect(wrapper.findAll('li')).toHaveLength(1)
  })

  it('sends nothing when the file is not a complete room', async () => {
    const { calls, wrapper, choose } = await open({ 'GET /api/house/room': none })
    await choose(new TextEncoder().encode('{"levels":[]}'))
    expect(wrapper.get('[role=alert]').text()).toContain('Dit is geen kamerbestand')
    expect(calls).toHaveLength(1)
  })

  it('asks for the password first when that was too long ago', async () => {
    const { calls, wrapper, choose } = await open({ 'GET /api/house/room': none, 'POST /api/house/room/shared': [423, { message: 'Password confirmation required.' }] })
    await choose(roomFile())
    expect(wrapper.find('input[type=password]').exists()).toBe(true)
    expect(calls).toHaveLength(2)
  })
})
