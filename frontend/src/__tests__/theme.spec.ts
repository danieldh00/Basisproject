import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { beforeEach, describe, expect, it } from 'vitest'

import { BAR_COLORS, setTheme, theme, toggleTheme } from '../theme'

const file = (path: string) => readFileSync(resolve(import.meta.dirname, '../..', path), 'utf8')
const bar = () => document.querySelector('meta[name="theme-color"]')?.getAttribute('content')

describe('theme', () => {
  beforeEach(() => {
    document.head.innerHTML = '<meta name="theme-color" content="#141b2b">'
    setTheme('dark')
    localStorage.clear()
  })

  it('switches to light and back, and remembers it on this device', () => {
    toggleTheme()
    expect(theme.value).toBe('light')
    expect(document.documentElement.dataset.theme).toBe('light')
    expect(localStorage.getItem('theme')).toBe('light')
    expect(bar()).toBe(BAR_COLORS.light)

    toggleTheme()
    expect(theme.value).toBe('dark')
    expect(document.documentElement.dataset.theme).toBeUndefined()
    expect(localStorage.getItem('theme')).toBe('dark')
    expect(bar()).toBe(BAR_COLORS.dark)
  })

  it('follows a switch in another tab', () => {
    window.dispatchEvent(new StorageEvent('storage', { key: 'theme', newValue: 'light' }))
    expect(theme.value).toBe('light')
    window.dispatchEvent(new StorageEvent('storage', { key: 'something-else', newValue: 'dark' }))
    expect(theme.value).toBe('light')
    window.dispatchEvent(new StorageEvent('storage', { key: null, newValue: null }))
    expect(theme.value).toBe('dark')
  })

  it('uses the same bar colours in the pages, the script before the first paint and the tokens', () => {
    const tokens = file('src/assets/tokens.css')
    expect([...tokens.matchAll(/--color-bg: (#\w+)/g)].map((match) => match[1])).toEqual([BAR_COLORS.dark, BAR_COLORS.light])
    expect(file('public/theme.js')).toContain(BAR_COLORS.light)
    for (const page of ['index.html', 'pwa.html']) {
      expect(file(page)).toContain(`content="${BAR_COLORS.dark}"`)
      expect(file(page)).toContain('<script src="/theme.js"></script>')
    }
  })
})
