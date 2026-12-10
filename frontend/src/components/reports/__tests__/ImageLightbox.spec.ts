import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import ImageLightbox from '../ImageLightbox.vue'

describe('ImageLightbox', () => {
  it('shows a thumbnail button and a dialog with the full image', () => {
    const wrapper = mount(ImageLightbox, { props: { src: '/x.png', alt: 'Optie A: kaart', width: 400, height: 300 } })
    const button = wrapper.find('button.thumb')
    expect(button.attributes('aria-label')).toBe('Optie A: kaart (vergroten)')
    expect(wrapper.find('dialog img').attributes('src')).toBe('/x.png')
  })
})
