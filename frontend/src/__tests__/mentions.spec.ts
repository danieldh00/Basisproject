import { describe, expect, it } from 'vitest'

import { matchingNames, openTag, splitTags } from '@/mentions'

describe('mentions', () => {
  it('finds the unfinished tag before the cursor', () => {
    expect(openTag('Hoi @', 5)).toEqual({ start: 4, query: '' })
    expect(openTag('Hoi @An en meer', 7)).toEqual({ start: 4, query: 'An' })
    expect(openTag('@Anna de V', 10)).toEqual({ start: 0, query: 'Anna de V' })
    expect(openTag('info@an', 7)).toBeNull()
    expect(openTag('@Anna\nverder', 12)).toBeNull()
  })

  it('matches the start of any part of the name', () => {
    expect(matchingNames(['Anna de Vries', 'Bob'], 'vr')).toEqual(['Anna de Vries'])
    expect(matchingNames(['Anna de Vries', 'Bob'], '')).toEqual(['Anna de Vries', 'Bob'])
    expect(matchingNames(['Anna de Vries', 'Bob'], 'Bob kijk')).toEqual([])
  })

  it('cuts a text at whole tags only', () => {
    expect(splitTags('@Anna de Vries en @Anna, niet @Annabel', ['@Anna', '@Anna de Vries'])).toEqual([
      { text: '@Anna de Vries', tag: true },
      { text: ' en ', tag: false },
      { text: '@Anna', tag: true },
      { text: ', niet @Annabel', tag: false },
    ])
  })
})
