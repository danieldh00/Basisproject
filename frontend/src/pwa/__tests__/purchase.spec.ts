import { describe, expect, it } from 'vitest'

import { purchaseAmount, shoppingLines } from '../recipes/purchase'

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

describe('shoppingLines (B-039)', () => {
  it('adds up an ingredient of two steps before it becomes what you buy', () => {
    expect(
      shoppingLines([
        { name: 'Kookroom', quantity: 200, unit: 'ml' },
        { name: 'Ui', quantity: 0.5, unit: null },
        { name: 'kookroom ', quantity: 300, unit: 'ml' },
        { name: 'Ui', quantity: 0.5, unit: null },
      ]),
    ).toEqual([
      { name: 'Kookroom', quantity: 500, unit: 'ml' },
      { name: 'Ui', quantity: 1, unit: null },
    ])
  })

  it('keeps amounts in different units both, and buys one jar for two spoon units', () => {
    expect(shoppingLines([{ name: 'Room', quantity: 200, unit: 'ml' }, { name: 'Room', quantity: 2, unit: 'el' }])).toEqual([{ name: 'Room', quantity: 200, unit: 'ml + 1 fles' }])
    expect(shoppingLines([{ name: 'Ui', quantity: 2, unit: null }, { name: 'Ui', quantity: 150.5, unit: 'g' }])).toEqual([{ name: 'Ui', quantity: 2, unit: '+ 150,5 g' }])
    expect(shoppingLines([{ name: 'Komijn', quantity: 1, unit: 'tl' }, { name: 'Komijn', quantity: 1, unit: 'el' }])).toEqual([{ name: 'Komijn', quantity: 1, unit: 'pot' }])
  })

  it('takes the amount of the line that has one', () => {
    expect(shoppingLines([{ name: 'Zout', quantity: null, unit: null }, { name: 'Zout', quantity: 10, unit: 'g' }])).toEqual([{ name: 'Zout', quantity: 10, unit: 'g' }])
    expect(shoppingLines([{ name: 'Zout', quantity: null, unit: null }])).toEqual([{ name: 'Zout', quantity: null, unit: null }])
  })
})
