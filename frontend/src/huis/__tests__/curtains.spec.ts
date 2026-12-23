import { describe, expect, it } from 'vitest'

import { exampleHouse } from '../demo/example'
import { curtainsOpen } from '../model/curtains'
import { momentOf } from '../model/moment'
import { houseModelSchema } from '../model/schema'

describe('the house file', () => {
  it('has every part of the format in the example, which the server checks too', () => {
    const raw = Object.keys(exampleHouse())
    expect(Object.keys(houseModelSchema.shape).filter((key) => !raw.includes(key))).toEqual([])
  })
})

describe('curtains and blinds', () => {
  const house = { ...exampleHouse(), curtains: { workdays: '06:30' } }
  const [wednesday, saturday] = ['2026-12-23', '2026-12-19']

  it('open on a working day at the given time, also when it is still dark', () => {
    expect(curtainsOpen(house, momentOf(wednesday, 6 * 60 + 29), -20)).toBe(false)
    expect(curtainsOpen(house, momentOf(wednesday, 6 * 60 + 30), -20)).toBe(true)
  })

  it('stay closed until that time when the sun is up earlier', () => {
    expect(curtainsOpen(house, momentOf('2026-06-24', 6 * 60), 4)).toBe(false)
  })

  it('close at sunset', () => {
    expect(curtainsOpen(house, momentOf(wednesday, 16 * 60), 3)).toBe(true)
    expect(curtainsOpen(house, momentOf(wednesday, 18 * 60), -10)).toBe(false)
  })

  it('follow the sun at the weekend, and always without a time in the house file', () => {
    expect(curtainsOpen(house, momentOf(saturday, 8 * 60), -5)).toBe(false)
    expect(curtainsOpen(house, momentOf(saturday, 9 * 60), 1)).toBe(true)
    expect(curtainsOpen({ ...exampleHouse(), curtains: undefined }, momentOf(wednesday, 7 * 60), -10)).toBe(false)
  })
})
