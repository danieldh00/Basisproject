import { describe, expect, it } from 'vitest'

import { parseDutchNumber } from '../number'

describe('parseDutchNumber (B-180)', () => {
  it.each([
    ['1,5', 1.5],
    ['12,50', 12.5],
    ['€ 12,50', 12.5],
    ['€\u00a012,-', 12],
    ['1.250', 1250],
    ['1.250,95', 1250.95],
    ['12.50', 12.5],
    ['0.125', 0.125],
    [',5', 0.5],
    ['-3', -3],
    ['0', 0],
  ])('reads %s', (text, number) => {
    expect(parseDutchNumber(text)).toBe(number)
  })

  it.each(['', ' ', '€', 'abc', '1e5', '0x10', '1,2,3', '1.2.3', '12 euro'])('refuses "%s"', (text) => {
    expect(parseDutchNumber(text)).toBeNull()
  })
})
