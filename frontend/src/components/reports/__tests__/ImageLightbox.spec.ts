import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

import ImageLightbox from '../ImageLightbox.vue'

describe('ImageLightbox', () => {
  it('shows a thumbnail button and a dialog with the full image', () => {
    const wrapper = mount(ImageLightbox, { props: { src: '/x.png', alt: 'Optie A: kaart', width: 400, height: 300 } })
    const button = wrapper.find('button.thumb')
    expect(button.attributes('aria-label')).toBe('Optie A: kaart (vergroten)')
    expect(wrapper.find('dialog img').attributes('src')).toBe('/x.png')
  })

  it('opens on the thumbnail and closes on the button and outside the image, not on the image', async () => {
    const wrapper = mount(ImageLightbox, { props: { src: '/x.png', alt: 'Optie A' } })
    const dialog = wrapper.get('dialog')
    // jsdom has no showModal/close.
    const showModal = vi.fn()
    const close = vi.fn()
    Object.assign(dialog.element, { showModal, close })

    await wrapper.get('button.thumb').trigger('click')
    expect(showModal).toHaveBeenCalledTimes(1)
    await wrapper.get('dialog img').trigger('click')
    expect(close).not.toHaveBeenCalled()
    await dialog.trigger('click')
    expect(close).toHaveBeenCalledTimes(1)
    await wrapper.get('.lightbox-close').trigger('click')
    expect(close).toHaveBeenCalledTimes(2)
  })
})
