/**
 * A number as someone in the Netherlands types or pastes it: "12,50", "€ 12,50", "12,-", "1.250" (a point with three
 * digits behind it groups thousands) and "0.125" (a decimal point). Null when it is not a number.
 */
export function parseDutchNumber(value: string): number | null {
  const text = value.replace(/[€\s]/g, '').replace(/,-+$/, '')
  if (!/^-?\d[\d.]*(,\d*)?$/.test(text) && !/^-?[.,]\d+$/.test(text)) return null
  const grouped = /^-?[1-9]\d{0,2}(\.\d{3})+(,\d*)?$/.test(text)
  const number = Number((grouped ? text.replace(/\./g, '') : text).replace(',', '.'))
  return Number.isFinite(number) ? number : null
}
