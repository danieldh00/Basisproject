import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import ClampText from '../components/ClampText.vue'

function heights(scroll: number, client: number): void {
  vi.spyOn(HTMLElement.prototype, 'scrollHeight', 'get').mockReturnValue(scroll)
  vi.spyOn(HTMLElement.prototype, 'clientHeight', 'get').mockReturnValue(client)
}

describe('ClampText', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('has no toggle when the text fits', async () => {
    heights(40, 40)
    const wrapper = mount(ClampText, { slots: { default: 'Kort' } })
    await wrapper.vm.$nextTick()
    await wrapper.vm.$nextTick()
    expect(wrapper.find('button').exists()).toBe(false)
  })

  it('cuts long text and opens it on "Meer lezen"', async () => {
    heights(300, 80)
    const wrapper = mount(ClampText, { props: { lines: 3 }, slots: { default: 'Lang '.repeat(200) } })
    await wrapper.vm.$nextTick()
    await wrapper.vm.$nextTick()
    const button = wrapper.get('button')
    expect(button.text()).toBe('Meer lezen')
    expect(button.attributes('aria-expanded')).toBe('false')
    expect(wrapper.get('.clamp-text').attributes('style')).toContain('--lines: 3')

    await button.trigger('click')
    expect(wrapper.get('.clamp-text').classes()).toContain('open')
    expect(wrapper.get('button').text()).toBe('Minder')
    expect(wrapper.get('button').attributes('aria-expanded')).toBe('true')
  })

  it('measures again when the text grows after the first render', async () => {
    heights(40, 40)
    const wrapper = mount(ClampText, { props: { lines: 3 }, slots: { default: 'Kort' } })
    await wrapper.vm.$nextTick()
    await wrapper.vm.$nextTick()
    expect(wrapper.find('button').exists()).toBe(false)

    vi.restoreAllMocks()
    heights(300, 80)
    await wrapper.setProps({ lines: 2 })
    await wrapper.vm.$nextTick()
    expect(wrapper.find('button').exists()).toBe(true)
  })
})
