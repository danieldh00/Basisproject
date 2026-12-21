import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'

import UserAppRights from '../UserAppRights.vue'

const id = '0193a1c2-7d4e-7f00-8a00-0000000000b1'
const rights = {
  parts: { start: 'follow', projects: 'follow', reports: 'deny', capture: 'allow', recipes: 'follow', lists: 'follow', push: 'follow' },
  role_allows: { start: true, projects: true, reports: true, capture: false, recipes: false, lists: true, push: true },
}

describe('UserAppRights', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('shows the stored choice per part with the role hint and saves a change', async () => {
    const calls = stubFetch({
      [`GET /api/pwa/users/${id}/rights`]: [200, { data: rights }],
      [`PUT /api/pwa/users/${id}/rights`]: [200, { data: { ...rights, parts: { ...rights.parts, recipes: 'allow' } } }],
    })
    const wrapper = mount(UserAppRights, { props: { userId: id } })
    await flushPromises()

    const reports = wrapper.get('[role="radiogroup"][aria-label="Meldingen"]')
    expect(reports.text()).toContain('Rol: aan')
    expect(reports.findAll('[role="radio"]').map((radio) => radio.attributes('aria-checked'))).toEqual(['false', 'false', 'true'])

    await wrapper.get('[role="radiogroup"][aria-label="Recepten"] .allow').trigger('click')
    await wrapper.findAll('button').find((button) => button.text() === 'App-rechten opslaan')?.trigger('click')
    await flushPromises()

    expect(calls).toContain(`PUT /api/pwa/users/${id}/rights`)
    expect(wrapper.text()).toContain('Opgeslagen.')
  })
})
