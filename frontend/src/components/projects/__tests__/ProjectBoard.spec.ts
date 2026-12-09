import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import ProjectBoard from '../ProjectBoard.vue'
import { makeProject } from './project-fixture'

function mountBoard(selectedId: string | null = null) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:pathMatch(.*)*', name: 'project', component: { template: '<div />' } }] })
  const projects = [makeProject({ status: 'planned', name: 'Gepland project' }), makeProject({ status: 'active' }), makeProject({ status: 'done' })]
  const wrapper = mount(ProjectBoard, { props: { projects, selectedId: selectedId === 'planned' ? (projects[0]?.id ?? null) : selectedId }, global: { plugins: [router] } })
  return wrapper
}

/** The column picker for phones (ADR 0032); CSS hides it on wider screens and shows only the `.shown` column. */
describe('ProjectBoard column picker', () => {
  it('starts at Actief, with a count per status', () => {
    const wrapper = mountBoard()
    const buttons = wrapper.findAll('.pick')
    expect(buttons.map((button) => button.text())).toEqual(['Gepland 1', 'Actief 1', 'Wacht 0', 'Afgerond 1'])
    expect(wrapper.get('[aria-pressed="true"]').text()).toContain('Actief')
    expect(wrapper.get('.column.shown').text()).toContain('Actief')
  })

  it('shows the column that is picked', async () => {
    const wrapper = mountBoard()
    await wrapper.findAll('.pick')[3]?.trigger('click')
    expect(wrapper.get('[aria-pressed="true"]').text()).toContain('Afgerond')
    expect(wrapper.findAll('.column.shown')).toHaveLength(1)
    expect(wrapper.get('.column.shown').text()).toContain('Afgerond')
  })

  it('brings the column of the selected project into view', () => {
    const wrapper = mountBoard('planned')
    expect(wrapper.get('.column.shown').text()).toContain('Gepland project')
  })
})
