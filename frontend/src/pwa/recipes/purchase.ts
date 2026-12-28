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

export interface ShoppingLine extends Purchase {
  name: string
}

const decimal = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 3, useGrouping: false })
const sameUnit = (a: string | null, b: string | null): boolean => (a ?? '').trim().toLowerCase() === (b ?? '').trim().toLowerCase()

/** Adds an amount to the ones there are: summed with the same unit, else next to them. No amount adds nothing. */
function collect(amounts: Purchase[], next: Purchase): void {
  if (next.quantity === null) return
  const same = amounts.find((amount) => sameUnit(amount.unit, next.unit))
  if (same?.quantity == null) amounts.push({ ...next })
  else same.quantity += next.quantity
}

/**
 * One line per product for the shopping list. An ingredient that is used in two steps stands twice in the recipe, and the
 * list keeps a product once, so its amounts are added up first and only then turned into what you buy. Amounts in
 * different units both stay, in the text of the one line: "Room (200 ml + 1 fles)".
 */
export function shoppingLines(lines: readonly ShoppingLine[]): ShoppingLine[] {
  const products = new Map<string, { name: string; unit: string | null; amounts: Purchase[] }>()
  for (const line of lines) {
    const key = line.name.trim().toLowerCase()
    const product = products.get(key) ?? { name: line.name, unit: line.unit, amounts: [] }
    products.set(key, product)
    collect(product.amounts, line)
  }
  return [...products.values()].map(({ name, unit, amounts }) => {
    const buy: Purchase[] = []
    for (const amount of amounts) {
      const bought = purchaseAmount(name, amount.quantity === null ? null : Math.round(amount.quantity * 1000) / 1000, amount.unit)
      // Two spoon units are still one jar.
      const jar = buy.some((other) => sameUnit(other.unit, bought.unit)) && (bought.unit === 'fles' || bought.unit === 'pot')
      if (!jar) collect(buy, bought)
    }
    const [first, ...rest] = buy
    if (first === undefined) return { name, quantity: null, unit }
    const more = rest.map((amount) => [decimal.format(amount.quantity ?? 0), amount.unit ?? ''].join(' ').trim())
    return { name, quantity: first.quantity, unit: more.length === 0 ? first.unit : [first.unit ?? '', ...more.map((text) => `+ ${text}`)].join(' ').trim() }
  })
}
