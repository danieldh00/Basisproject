import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { stubFetch } from '@/__tests__/fake-api'
import { resetTagsForTest } from '@/composables/useTags'

import TagInput from '../TagInput.vue'

const known = { id: '0193a1c2-7d4e-7f00-8a00-0000000000aa', name: 'werk', color: 'blue', project_count: 1, idea_count: 0 }

function mountInput(initial: string[] = []) {
  stubFetch({ 'GET /api/tags': [200, { data: [known] }] })
  const wrapper = mount(TagInput, {
    props: {
      inputId: 'tags',
      modelValue: initial,
      'onUpdate:modelValue': (value: string[]) => wrapper.setProps({ modelValue: value }),
    },
  })
  return wrapper
}

describe('TagInput', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    resetTagsForTest()
  })

  it('adds a normalised tag on Enter and on comma, without doubles', async () => {
    const wrapper = mountInput()
    await flushPromises()
    const input = wrapper.get('#tags')

    await input.setValue('  #Thuis Werk ')
    await input.trigger('keydown', { key: 'Enter' })
    await input.setValue('thuis-werk')
    await input.trigger('keydown', { key: ',' })

    expect(wrapper.props('modelValue')).toEqual(['thuis-werk'])
    expect((input.element as HTMLInputElement).value).toBe('')
  })

  it('offers the known tags as suggestions and shows their colour', async () => {
    const wrapper = mountInput(['werk'])
    await flushPromises()

    expect(wrapper.find('.tag-blue').exists()).toBe(true)
    // A tag already on the item is not offered again.
    expect(wrapper.findAll('datalist option')).toHaveLength(0)
  })

  it('refuses an invalid tag with a message and removes the last tag on Backspace', async () => {
    const wrapper = mountInput(['a', 'b'])
    const input = wrapper.get('#tags')

    await input.setValue('-fout')
    await input.trigger('keydown', { key: 'Enter' })
    expect(wrapper.get('.field-error').text()).toContain('begint met een letter of cijfer')
    expect(input.attributes('aria-invalid')).toBe('true')

    await input.setValue('')
    await input.trigger('keydown', { key: 'Backspace' })
    expect(wrapper.props('modelValue')).toEqual(['a'])

    await wrapper.get('button[aria-label="Tag a weghalen"]').trigger('click')
    expect(wrapper.props('modelValue')).toEqual([])
  })

  it('allows at most ten tags', async () => {
    const ten = Array.from({ length: 10 }, (_, i) => `t${String(i)}`)
    const wrapper = mountInput(ten)
    const input = wrapper.get('#tags')

    await input.setValue('elf')
    await input.trigger('keydown', { key: 'Enter' })

    expect(wrapper.props('modelValue')).toEqual(ten)
    expect(wrapper.get('.field-error').text()).toBe('Hooguit 10 tags.')
  })
})
