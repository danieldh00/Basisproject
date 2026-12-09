import { describe, expect, it } from 'vitest'

import { panelScroll } from '../scroll'

describe('panelScroll', () => {
  it('does not scroll on a wide screen, where the panel sits beside the list', () => {
    expect(panelScroll('/projecten/abc', '/projecten', false, 300)).toBe(false)
  })

  it('opens a panel at the top and returns to the same spot in the list on a narrow screen', () => {
    expect(panelScroll('/ideeen/abc', '/ideeen', true, 640)).toBe(0)
    expect(panelScroll('/ideeen', '/ideeen/abc', true, 0)).toBe(640)
  })

  it('starts at the top when switching panels or screens', () => {
    expect(panelScroll('/meldingen/b', '/meldingen/a', true, 400)).toBe(0)
    expect(panelScroll('/projecten', '/', true, 400)).toBe(0)
  })

  it('leaves the position alone when only the query changes', () => {
    expect(panelScroll('/zoeken', '/zoeken', true, 400)).toBe(false)
  })

  it('falls back to the top for a list it never left', () => {
    expect(panelScroll('/instellingen/tags', '/instellingen/tags/xyz', true, 0)).toBe(0)
  })
})
