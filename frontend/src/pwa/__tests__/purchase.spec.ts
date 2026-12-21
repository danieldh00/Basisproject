import { describe, expect, it } from 'vitest'

import { purchaseAmount } from '../recipes/purchase'

describe('purchaseAmount', () => {
  it('turns spoon amounts into a bottle for liquids and a jar for the rest', () => {
    expect(purchaseAmount('Sojasaus', 1, 'tl')).toEqual({ quantity: 1, unit: 'fles' })
    expect(purchaseAmount('Rundertallow of zonnebloemolie', 2, 'el')).toEqual({ quantity: 1, unit: 'fles' })
    expect(purchaseAmount('Paprikapoeder', 1, 'tl')).toEqual({ quantity: 1, unit: 'pot' })
  })

  it('rounds fractions of whole pieces up', () => {
    expect(purchaseAmount('Peper', 0.5, 'stuks')).toEqual({ quantity: 1, unit: 'stuks' })
    expect(purchaseAmount('Ui', 1.5, null)).toEqual({ quantity: 2, unit: null })
  })

  it('leaves weights, volumes, whole pieces and to-taste lines alone', () => {
    expect(purchaseAmount('Winterpeen', 2, 'stuks')).toEqual({ quantity: 2, unit: 'stuks' })
    expect(purchaseAmount('Kastanjechampignons', 150, 'g')).toEqual({ quantity: 150, unit: 'g' })
    expect(purchaseAmount('Zout', null, null)).toEqual({ quantity: null, unit: null })
  })
})
