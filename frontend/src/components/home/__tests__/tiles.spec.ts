import { describe, expect, it } from 'vitest'

import { fillRows, type Tile } from '../tiles'

function tiles(...sizes: Tile['size'][]): Tile[] {
  return sizes.map((size, index) => ({ key: String(index), label: 'x', icon: '', target: { href: '/' }, line: null, hot: false, ...(size ? { size } : {}) }))
}
const sizes = (list: readonly Tile[]) => list.map((tile) => tile.size)

describe('fillRows', () => {
  it('leaves full rows alone', () => {
    const full = tiles('large', 'wide', undefined, undefined)
    expect(fillRows(full)).toEqual(full)
  })

  it('makes the last small tiles wide to fill the last row', () => {
    expect(sizes(fillRows(tiles('large', 'wide', undefined, undefined, undefined, undefined)))).toEqual(['large', 'wide', undefined, undefined, 'wide', 'wide'])
  })
})
