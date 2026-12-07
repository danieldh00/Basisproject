import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { withAllTags, type Tag } from '@/api/tags'

import TagFilter from '../TagFilter.vue'

const tag = (name: string, color: Tag['color'] = 'gray'): Tag => ({ id: `id-${name}`, name, color })
const items = [{ tags: [tag('werk', 'blue'), tag('thuis')] }, { tags: [tag('werk', 'blue')] }, { tags: [] }]

describe('TagFilter', () => {
  it('offers the tags of the items in order and toggles them', async () => {
    const wrapper = mount(TagFilter, {
      props: { items, modelValue: [], 'onUpdate:modelValue': (value: string[]) => wrapper.setProps({ modelValue: value }) },
    })
    const chips = wrapper.findAll('button.chip')
    expect(chips.map((chip) => chip.text())).toEqual(['thuis', 'werk'])

    await chips[1]?.trigger('click')
    expect(wrapper.props('modelValue')).toEqual(['werk'])
    expect(wrapper.findAll('button.chip')[1]?.attributes('aria-pressed')).toBe('true')

    await wrapper.findAll('button').find((button) => button.text() === 'Filter wissen')?.trigger('click')
    expect(wrapper.props('modelValue')).toEqual([])
  })

  it('shows nothing when no item has tags', () => {
    const wrapper = mount(TagFilter, { props: { items: [{ tags: [] }], modelValue: [] } })
    expect(wrapper.find('.tag-filter').exists()).toBe(false)
  })
})

describe('withAllTags', () => {
  it('keeps the items with every given tag', () => {
    expect(withAllTags(items, [])).toHaveLength(3)
    expect(withAllTags(items, ['werk'])).toHaveLength(2)
    expect(withAllTags(items, ['werk', 'thuis'])).toEqual([items[0]])
  })
})
