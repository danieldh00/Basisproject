import type { Appliance, HeatSource } from '@/api/recipes'

/**
 * The wizard for a recipe written by hand (new recipe screen). The draft holds what the fields show (text), `toPayload`
 * turns it into the body of POST /api/recipes, and `problems` says per step what is still missing. The server checks
 * the same rules again (RecipeInput); this only spares a round trip.
 */
export interface DraftIngredient {
  name: string
  quantity: string
  unit: string
  /** Number of the step that uses it, or empty. */
  step: string
}

export interface DraftStep {
  body: string
  timerMinutes: string
  heatLevel: string
  temperature: string
  doneWhen: string
}

export interface Draft {
  appliance: Appliance
  title: string
  summary: string
  scaleBy: 'servings' | 'weight'
  scaleAmount: string
  scaleLabel: string
  heatSource: HeatSource | ''
  totalMinutes: string
  temperature: string
  ingredients: DraftIngredient[]
  steps: DraftStep[]
  photoMode: 'upload' | 'link'
  /** Base64 of the shrunk photo (no data: prefix). */
  photo: string | null
  photoUrl: string
}

export const wizardSteps = ['Basis', 'Ingrediënten', 'Stappen', 'Foto'] as const

export function emptyIngredient(): DraftIngredient {
  return { name: '', quantity: '', unit: '', step: '' }
}

export function emptyStep(): DraftStep {
  return { body: '', timerMinutes: '', heatLevel: '', temperature: '', doneWhen: '' }
}

export function emptyDraft(): Draft {
  return {
    appliance: 'kamado',
    title: '',
    summary: '',
    scaleBy: 'servings',
    scaleAmount: '4',
    scaleLabel: '',
    heatSource: '',
    totalMinutes: '',
    temperature: '',
    ingredients: [emptyIngredient()],
    steps: [emptyStep()],
    photoMode: 'upload',
    photo: null,
    photoUrl: '',
  }
}

/** A decimal with a comma or a point ("1,5"), or null when it is not a number. */
export function parseNumber(value: string): number | null {
  const text = value.trim().replace(',', '.')
  if (text === '') return null
  const number = Number(text)
  return Number.isFinite(number) ? number : null
}

function wholeNumber(value: string): number | null {
  const number = parseNumber(value)
  return number !== null && Number.isInteger(number) ? number : null
}

const filled = (value: string): boolean => value.trim() !== ''

/** What is wrong with each wizard step (index 0-3); an empty list means the step is complete. */
export function problems(draft: Draft): string[][] {
  const basis: string[] = []
  if (!filled(draft.title)) basis.push('Geef het recept een titel.')
  const amount = wholeNumber(draft.scaleAmount)
  if (amount === null || amount < 1) basis.push(draft.scaleBy === 'weight' ? 'Vul het gewicht in gram in (heel getal).' : 'Vul het aantal porties in (heel getal).')
  if (filled(draft.totalMinutes) && (wholeNumber(draft.totalMinutes) ?? 0) < 1) basis.push('Totale tijd is een heel aantal minuten.')
  if (filled(draft.temperature) && wholeNumber(draft.temperature) === null) basis.push('Temperatuur is een heel getal.')

  const ingredients: string[] = []
  const lines = draft.ingredients.filter((line) => filled(line.name) || filled(line.quantity))
  if (lines.length === 0) ingredients.push('Voeg minstens één ingrediënt toe.')
  for (const [index, line] of lines.entries()) {
    if (!filled(line.name)) ingredients.push(`Ingrediënt ${String(index + 1)} heeft geen naam.`)
    if (filled(line.quantity) && (parseNumber(line.quantity) ?? -1) < 0) ingredients.push(`Hoeveelheid van "${line.name}" klopt niet.`)
    if (filled(line.step) && (wholeNumber(line.step) ?? 0) < 1) ingredients.push(`Stapnummer van "${line.name}" klopt niet.`)
  }

  const steps: string[] = []
  const written = draft.steps.filter((step) => filled(step.body))
  if (written.length === 0) steps.push('Voeg minstens één stap toe.')
  for (const [index, step] of draft.steps.entries()) {
    if (!filled(step.body) && (filled(step.timerMinutes) || filled(step.heatLevel) || filled(step.temperature) || filled(step.doneWhen))) steps.push(`Stap ${String(index + 1)} heeft geen tekst.`)
    if (filled(step.timerMinutes) && (parseNumber(step.timerMinutes) ?? 0) <= 0) steps.push(`Timer van stap ${String(index + 1)} klopt niet.`)
    if (filled(step.heatLevel) && ((wholeNumber(step.heatLevel) ?? 0) < 1 || (wholeNumber(step.heatLevel) ?? 0) > 9)) steps.push(`Vuurstand van stap ${String(index + 1)} is 1 tot 9.`)
    if (filled(step.temperature) && wholeNumber(step.temperature) === null) steps.push(`Temperatuur van stap ${String(index + 1)} klopt niet.`)
  }

  const photo: string[] = []
  if (draft.photoMode === 'upload' ? draft.photo === null : !/^https:\/\/\S+$/i.test(draft.photoUrl.trim())) photo.push(draft.photoMode === 'upload' ? 'Kies een foto.' : 'Plak een https-link naar de foto.')

  return [basis, ingredients, steps, photo]
}

/** The body for POST /api/recipes; only call it when `problems` is empty everywhere. Empty optional fields are left out. */
export function toPayload(draft: Draft): Record<string, unknown> {
  const body: Record<string, unknown> = {
    appliance: draft.appliance,
    title: draft.title.trim(),
    scale_by: draft.scaleBy,
    scale_amount: wholeNumber(draft.scaleAmount),
  }
  if (filled(draft.summary)) body.summary = draft.summary.trim()
  if (draft.scaleBy === 'weight' && filled(draft.scaleLabel)) body.scale_label = draft.scaleLabel.trim()
  if (draft.heatSource !== '') body.heat_source = draft.heatSource
  if (filled(draft.totalMinutes)) body.total_minutes = wholeNumber(draft.totalMinutes)
  if (filled(draft.temperature)) body.temperature_c = wholeNumber(draft.temperature)

  body.ingredients = draft.ingredients
    .filter((line) => filled(line.name))
    .map((line) => {
      const out: Record<string, unknown> = { name: line.name.trim() }
      if (filled(line.quantity)) out.quantity = parseNumber(line.quantity)
      if (filled(line.unit)) out.unit = line.unit.trim()
      if (filled(line.step)) out.step = wholeNumber(line.step)
      return out
    })
  body.steps = draft.steps
    .filter((step) => filled(step.body))
    .map((step) => {
      const out: Record<string, unknown> = { body: step.body.trim() }
      const minutes = parseNumber(step.timerMinutes)
      if (minutes !== null) {
        out.timer_seconds = Math.round(minutes * 60)
        // A timer of a weight recipe grows with the amount; the owner can change that later over MCP.
        out.timer_scales = draft.scaleBy === 'weight'
      }
      if (filled(step.heatLevel)) out.heat_level = wholeNumber(step.heatLevel)
      if (filled(step.temperature)) out.temperature_c = wholeNumber(step.temperature)
      if (filled(step.doneWhen)) out.done_when = step.doneWhen.trim()
      return out
    })
  if (draft.photoMode === 'upload') body.image = draft.photo
  else body.image_url = draft.photoUrl.trim()
  return body
}
