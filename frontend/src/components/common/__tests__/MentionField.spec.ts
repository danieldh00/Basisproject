import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { nextTick } from 'vue'

import MarkdownText from '../MarkdownText.vue'
import MentionField from '../MentionField.vue'

const people = [{ name: 'Anna de Vries', you: false }, { name: 'Bob', you: false }, { name: 'Ik', you: true }]

function field() {
  const wrapper = mount(MentionField, {
    props: { people, modelValue: '', 'onUpdate:modelValue': (value: string) => wrapper.setProps({ modelValue: value }) },
    attachTo: document.body,
  })
  return wrapper
}

const options = (wrapper: ReturnType<typeof field>): string[] => wrapper.findAll('[role="option"]').map((option) => option.text())

describe('MentionField', () => {
  it('offers the others after an @ and fills in the chosen name', async () => {
    const wrapper = field()
    await wrapper.find('textarea').setValue('Kijk @')
    expect(options(wrapper)).toEqual(['Anna de Vries', 'Bob'])

    await wrapper.find('textarea').setValue('Kijk @an')
    expect(options(wrapper)).toEqual(['Anna de Vries'])
    await wrapper.find('[role="option"]').trigger('click')
    expect(wrapper.props('modelValue')).toBe('Kijk @Anna de Vries ')
    await nextTick()
    expect(options(wrapper)).toEqual([])
  })

  it('chooses with the keyboard and closes with Escape', async () => {
    const wrapper = field()
    const box = wrapper.find('textarea')
    await box.setValue('@')
    await box.trigger('keydown', { key: 'ArrowDown' })
    await box.trigger('keydown', { key: 'Enter' })
    expect(wrapper.props('modelValue')).toBe('@Bob ')

    await box.setValue('@')
    await box.trigger('keydown', { key: 'Escape' })
    expect(options(wrapper)).toEqual([])
  })

  it('leaves Enter alone when no names are offered', async () => {
    const wrapper = field()
    await wrapper.find('textarea').setValue('Klaar')
    const event = new KeyboardEvent('keydown', { key: 'Enter', cancelable: true })
    wrapper.find('textarea').element.dispatchEvent(event)
    expect(event.defaultPrevented).toBe(false)
  })
})

describe('tags in MarkdownText', () => {
  it('highlights a tag in the text, not in code', () => {
    const wrapper = mount(MarkdownText, { props: { text: '**@Bob** kijk, niet `@Bob`', tags: ['@Bob'] } })
    expect(wrapper.findAll('.tagged').map((tag) => tag.text())).toEqual(['@Bob'])
  })
})
