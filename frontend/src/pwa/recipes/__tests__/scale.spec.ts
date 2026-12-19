import { describe, expect, it } from 'vitest'

import { amountStep, factor, formatAmount, formatClock, formatMinutes, formatQuantity, ingredientAmount, scaledSeconds } from '../scale'

describe('recipe scaling', () => {
  it('computes the factor from the chosen and the written amount', () => {
    expect(factor(2400, 1800)).toBeCloseTo(1.3333, 3)
    expect(factor(0, 1800)).toBe(1)
    expect(factor(500, 0)).toBe(1)
  })

  it('scales a time with the square root of the factor, in whole minutes from one minute up', () => {
    // 12 hours at 1.33 times the weight: about 13,9 hours, rounded to 831 minutes.
    expect(scaledSeconds(12 * 3600, 2400 / 1800)).toBe(831 * 60)
    expect(scaledSeconds(30, 4)).toBe(60)
    expect(scaledSeconds(600, 1)).toBe(600)
  })

  it('formats quantities the way a cook reads them', () => {
    expect(formatQuantity(1800, 'g')).toBe('1,8 kg')
    expect(formatQuantity(450, 'g')).toBe('450 g')
    expect(formatQuantity(2.4, 'el')).toBe('2,4 el')
    expect(formatQuantity(1500, 'ml')).toBe('1,5 l')
    expect(formatQuantity(3, null)).toBe('3')
  })

  it('scales only the lines that scale and leaves lines without a quantity empty', () => {
    expect(ingredientAmount({ quantity: 1800, unit: 'g', scales: true }, 4 / 3)).toBe('2,4 kg')
    expect(ingredientAmount({ quantity: 150, unit: 'g', scales: false }, 4 / 3)).toBe('150 g')
    expect(ingredientAmount({ quantity: null, unit: null, scales: true }, 2)).toBe('')
  })

  it('labels and steps the amount by weight or servings', () => {
    expect(formatAmount('weight', 2400)).toBe('2,4 kg')
    expect(formatAmount('servings', 1)).toBe('1 portie')
    expect(formatAmount('servings', 6)).toBe('6 porties')
    expect(amountStep('servings', 6)).toBe(1)
    expect(amountStep('weight', 400)).toBe(50)
    expect(amountStep('weight', 1800)).toBe(100)
  })

  it('formats clocks and durations', () => {
    expect(formatClock(180)).toBe('3:00')
    expect(formatClock(5400)).toBe('1:30:00')
    expect(formatClock(-4)).toBe('0:00')
    expect(formatMinutes(35)).toBe('35 min')
    expect(formatMinutes(840)).toBe('14 uur')
    expect(formatMinutes(80)).toBe('1 uur 20 min')
  })
})
