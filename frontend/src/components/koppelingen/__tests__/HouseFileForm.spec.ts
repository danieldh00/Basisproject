import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch, type Routes } from '@/__tests__/fake-api'
import { exampleDevices, exampleHouse } from '@/huis/demo/example'

import HouseFileForm from '../HouseFileForm.vue'

const model = exampleHouse()
const stored = { uploaded_at: '2026-12-22T10:00:00Z', model }

async function open(routes: Routes, kind: 'model' | 'devices' = 'model') {
  const calls = stubFetch(routes)
  const wrapper = mount(HouseFileForm, { props: { kind } })
  await flushPromises()
  const choose = async (text: string): Promise<void> => {
    const input = wrapper.get<HTMLInputElement>('input[type=file]')
    Object.defineProperty(input.element, 'files', { value: [new File([text], 'huis.json')], configurable: true })
    await input.trigger('change')
    await vi.waitFor(async () => {
      await flushPromises()
      expect(wrapper.text()).toMatch(/geplaatst|Dit is geen|klopt niet/)
    })
  }
  return { calls, wrapper, choose }
}

describe('HouseFileForm', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('stores a valid house file', async () => {
    const { calls, wrapper, choose } = await open({ 'GET /api/house/model': [200, { data: null }], 'PUT /api/house/model': [200, { data: stored }] })
    expect(wrapper.text()).toContain('Nog geen huisbestand.')
    await choose(JSON.stringify(model))
    expect(wrapper.text()).toContain('Voorbeeldhuis, geplaatst')
    expect(calls).toEqual(['GET /api/house/model', 'PUT /api/house/model'])
  })

  it('sends nothing for a wrong or broken file and says where it goes wrong', async () => {
    const { calls, wrapper, choose } = await open({ 'GET /api/house/model': [200, { data: null }] })
    await choose('geen json')
    expect(wrapper.get('[role=alert]').text()).toContain('Dit is geen huisbestand')
    await choose(JSON.stringify({ ...model, name: '' }))
    expect(wrapper.get('[role=alert]').text()).toContain('klopt niet bij "name"')
    expect(calls).toHaveLength(1)
  })

  it('stores a device file, and refuses one with an entity this page may not read', async () => {
    const devices = exampleDevices()
    const { calls, wrapper, choose } = await open({ 'GET /api/house/devices': [200, { data: null }], 'PUT /api/house/devices': [200, { data: { uploaded_at: '2026-12-22T10:00:00Z', devices } }] }, 'devices')
    await choose(JSON.stringify({ ...devices, persons: [{ name: 'Sam', entity: 'lock.voordeur' }] }))
    expect(wrapper.get('[role=alert]').text()).toContain('klopt niet bij "persons.0.entity"')
    await choose(JSON.stringify(devices))
    expect(wrapper.text()).toContain('20 apparaten, geplaatst')
    expect(calls).toEqual(['GET /api/house/devices', 'PUT /api/house/devices'])
  })
})
