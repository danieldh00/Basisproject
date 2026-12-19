/**
 * Scaling of a recipe in the app (ADR 0054). Everything follows from one number: the amount the recipe is shown for
 * (servings, or grams of the main ingredient). Quantities scale linearly. A time that grows with the amount does not
 * grow linearly (a bigger roast is not twice the time at twice the weight), so it grows with the square root of the
 * factor, a rule of thumb that is also stated in the screen.
 */
export function factor(amount: number, base: number): number {
  return base > 0 && amount > 0 ? amount / base : 1
}

/** A time that scales: seconds times the square root of the factor, rounded to whole minutes from one minute up. */
export function scaledSeconds(seconds: number, scaleFactor: number): number {
  const scaled = seconds * Math.sqrt(scaleFactor)
  return scaled >= 60 ? Math.round(scaled / 60) * 60 : Math.round(scaled)
}

/** Rounds to what a cook can measure: whole numbers from 10 up, one decimal below, halves for small spoon amounts. */
function niceNumber(value: number): number {
  if (value >= 100) return Math.round(value / 5) * 5
  if (value >= 10) return Math.round(value)
  if (value >= 1) return Math.round(value * 10) / 10
  return Math.round(value * 100) / 100
}

const decimal = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 2 })

/** "1,5 kg", "450 g": grams and millilitres turn into kg and l from 1000 up. */
export function formatQuantity(quantity: number, unit: string | null): string {
  if (unit === 'g' && quantity >= 1000) return `${decimal.format(niceNumber(quantity / 1000))} kg`
  if (unit === 'ml' && quantity >= 1000) return `${decimal.format(niceNumber(quantity / 1000))} l`
  const text = decimal.format(niceNumber(quantity))
  return unit === null || unit === '' ? text : `${text} ${unit}`
}

/** The text of an ingredient line for the chosen factor; lines that do not scale or have no quantity stay as written. */
export function ingredientAmount(line: { quantity: number | null; unit: string | null; scales: boolean }, scaleFactor: number): string {
  if (line.quantity === null) return ''
  return formatQuantity(line.scales ? line.quantity * scaleFactor : line.quantity, line.unit)
}

/** The label of the scale amount: "1,8 kg" for weight, "4 porties" for servings. */
export function formatAmount(by: 'servings' | 'weight', amount: number): string {
  if (by === 'weight') return formatQuantity(amount, 'g')
  return `${String(amount)} ${amount === 1 ? 'portie' : 'porties'}`
}

/** One step of the stepper: 100 g for weight (50 g under 500 g), one serving for servings. */
export function amountStep(by: 'servings' | 'weight', amount: number): number {
  if (by === 'servings') return 1
  return amount < 500 ? 50 : 100
}

/** "3:00", "1:30:00": a timer face. */
export function formatClock(totalSeconds: number): string {
  const seconds = Math.max(0, Math.round(totalSeconds))
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60
  const pad = (value: number): string => String(value).padStart(2, '0')
  return h > 0 ? `${String(h)}:${pad(m)}:${pad(s)}` : `${String(m)}:${pad(s)}`
}

/** "14 uur", "35 min", "1 uur 20 min". */
export function formatMinutes(minutes: number): string {
  const rounded = Math.round(minutes)
  if (rounded < 60) return `${String(rounded)} min`
  const h = Math.floor(rounded / 60)
  const m = rounded % 60
  return m === 0 ? `${String(h)} uur` : `${String(h)} uur ${String(m)} min`
}
