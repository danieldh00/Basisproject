/**
 * Turns a recipe amount into something you buy (ADR 0063): "1 tl" or half a pepper is useless on a shopping list.
 * Spoon-sized amounts become one bottle (liquids) or one jar; fractions of whole pieces round up.
 */
const SPOON = new Set(['tl', 'el', 'snuf', 'snufje', 'mespunt', 'scheut', 'scheutje', 'theelepel', 'eetlepel'])
const LIQUID = /(olie|azijn|wijn|saus|sojasaus|bouillon|siroop|melk|room|likeur|jus|fond|extract|aroma)/i
const PIECE = new Set(['', 'stuk', 'stuks', 'st'])

export interface Purchase {
  quantity: number | null
  unit: string | null
}

export function purchaseAmount(name: string, quantity: number | null, unit: string | null): Purchase {
  if (quantity === null) return { quantity, unit }
  const normalized = (unit ?? '').trim().toLowerCase()
  if (SPOON.has(normalized)) return { quantity: 1, unit: LIQUID.test(name) ? 'fles' : 'pot' }
  if (PIECE.has(normalized) && !Number.isInteger(quantity)) return { quantity: Math.ceil(quantity), unit }
  return { quantity, unit }
}
