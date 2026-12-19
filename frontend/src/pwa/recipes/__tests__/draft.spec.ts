import { describe, expect, it } from 'vitest'

import { emptyDraft, emptyIngredient, emptyStep, parseNumber, problems, toPayload } from '../draft'

function filledDraft() {
  const draft = emptyDraft()
  draft.title = ' Pulled pork '
  draft.scaleBy = 'weight'
  draft.scaleAmount = '1500'
  draft.scaleLabel = 'varkensschouder'
  draft.heatSource = 'ceramic'
  draft.totalMinutes = '720'
  draft.ingredients = [{ name: 'Varkensschouder', quantity: '1,5', unit: 'kg', step: '2' }, emptyIngredient()]
  draft.steps = [
    { ...emptyStep(), body: 'Rub inwrijven.' },
    { body: 'Roken.', timerMinutes: '90,5', heatLevel: '4', temperature: '120', doneWhen: 'Kern 93 °C' },
    emptyStep(),
  ]
  draft.photo = 'QUJD'
  return draft
}

describe('recipe draft', () => {
  it('reads decimals with a comma', () => {
    expect(parseNumber('1,5')).toBe(1.5)
    expect(parseNumber(' ')).toBeNull()
    expect(parseNumber('abc')).toBeNull()
  })

  it('names what is missing per wizard step', () => {
    const [basis, ingredients, steps, photo] = problems(emptyDraft())
    expect(basis).toEqual(['Geef het recept een titel.'])
    expect(ingredients).toEqual(['Voeg minstens één ingrediënt toe.'])
    expect(steps).toEqual(['Voeg minstens één stap toe.'])
    expect(photo).toEqual(['Kies een foto.'])
  })

  it('accepts a complete draft, with a link instead of an upload', () => {
    const draft = filledDraft()
    expect(problems(draft).flat()).toEqual([])
    draft.photo = null
    draft.photoMode = 'link'
    expect(problems(draft)[3]).toEqual(['Plak een https-link naar de foto.'])
    draft.photoUrl = 'http://example.com/a.jpg'
    expect(problems(draft)[3]).toHaveLength(1)
    draft.photoUrl = 'https://example.com/a.jpg'
    expect(problems(draft)[3]).toEqual([])
  })

  it('refuses a heat level outside 1 to 9 and a step without text', () => {
    const draft = filledDraft()
    draft.steps[1] = { ...emptyStep(), body: 'Roken.', heatLevel: '12' }
    draft.steps[2] = { ...emptyStep(), timerMinutes: '5' }
    expect(problems(draft)[2]).toEqual(['Vuurstand van stap 2 is 1 tot 9.', 'Stap 3 heeft geen tekst.'])
  })

  it('builds the request body and leaves out empty fields', () => {
    expect(toPayload(filledDraft())).toEqual({
      appliance: 'kamado',
      title: 'Pulled pork',
      scale_by: 'weight',
      scale_amount: 1500,
      scale_label: 'varkensschouder',
      heat_source: 'ceramic',
      total_minutes: 720,
      ingredients: [{ name: 'Varkensschouder', quantity: 1.5, unit: 'kg', step: 2 }],
      steps: [{ body: 'Rub inwrijven.' }, { body: 'Roken.', timer_seconds: 5430, timer_scales: true, heat_level: 4, temperature_c: 120, done_when: 'Kern 93 °C' }],
      image: 'QUJD',
    })
  })

  it('sends the link instead of the upload', () => {
    const draft = filledDraft()
    draft.photoMode = 'link'
    draft.photoUrl = ' https://example.com/a.jpg '
    const body = toPayload(draft)
    expect(body.image_url).toBe('https://example.com/a.jpg')
    expect(body).not.toHaveProperty('image')
  })
})
