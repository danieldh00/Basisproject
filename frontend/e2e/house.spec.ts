import AxeBuilder from '@axe-core/playwright'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'
import { expect, test } from './support/test'

// CI draws WebGL in software: two houses at once starve each other, so the tests here run one after another.
test.describe.configure({ mode: 'default' })
/** Working out the soft light takes about 25 s in software; a graphics card needs a moment. */
const DRAWN = { timeout: 60_000 }

/** The live house page (ADR 0077): own entry, signing in on the page itself, for the owner only. */
test('signs in on the page and then shows the live value, without the dashboard menu', async ({ page }) => {
  const state = await mockApi(page, 'guest')
  await page.route('**/api/auth/login', (route) => route.fulfill({ json: { two_factor: true } }))
  await page.route('**/api/auth/two-factor-challenge', (route) => {
    state.visitor = 'owner'
    return route.fulfill({ status: 204 })
  })
  await page.goto('/huis')
  await expect(page).toHaveURL(/\/huis\/inloggen$/)
  await page.getByLabel('E-mailadres').fill('eigenaar@example.com')
  await page.getByLabel('Wachtwoord').fill('geheim')
  await page.getByRole('button', { name: 'Inloggen' }).click()
  await page.getByLabel(/code/i).first().fill('123456')
  await page.getByRole('button', { name: /bevestigen|inloggen|doorgaan/i }).click()

  await expect(page.locator('.value')).toHaveText(/412,5\sW/)
  await expect(page.getByText('Live', { exact: true })).toBeVisible()
  await expect(page.getByRole('navigation', { name: 'Hoofdmenu' })).toHaveCount(0)
})

test('has its own icon and opens as its own app from the home screen', async ({ page }) => {
  await mockApi(page, 'guest')
  await page.goto('/huis')
  await expect(page.locator('link[rel="apple-touch-icon"]')).toHaveAttribute('href', '/house-app/apple-touch-icon.png')

  const manifest = await page.request.get('/house-app/manifest.webmanifest')
  const body = (await manifest.json()) as { scope: string; start_url: string; display: string; icons: { src: string }[] }
  expect(body).toMatchObject({ scope: '/huis/', start_url: '/huis/', display: 'standalone' })

  // A missing file would answer with the dashboard page, so the type counts, not only the status.
  const linked = await page.locator('link[rel="icon"], link[rel="apple-touch-icon"]').evaluateAll((links) => links.map((link) => link.getAttribute('href') ?? ''))
  for (const src of [...linked, ...body.icons.map((icon) => icon.src)]) {
    expect(src).toMatch(/^\/house-app\//)
    expect((await page.request.get(src)).headers()['content-type']).toMatch(/^image\//)
  }
})

test('opens the overview from the line under the title', async ({ page }) => {
  test.setTimeout(120_000)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  // The light that the server computes is one folded line; behind it are the progress and the time left.
  const light = page.getByText(/^Licht uitrekenen · \d+%$/)
  await expect(page.getByRole('progressbar')).toBeHidden()
  await light.click()
  await expect(page.getByRole('progressbar', { name: 'Licht uitrekenen' })).toBeVisible()
  await expect(page.getByText(/^Nog ongeveer/)).toBeVisible()
  const unfolded = await new AxeBuilder({ page }).include('.head').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
  expect(unfolded.violations.map((violation) => `${violation.id}: ${violation.help}`)).toEqual([])
  await light.click()
  await page.getByRole('button', { name: /^1 aandachtspunt · \d+ dingen aan$/ }).click()
  const panel = page.getByRole('region', { name: 'Nu in huis' })
  await expect(panel).toContainText('Afstandsbediening')
  const lamp = panel.getByRole('switch', { name: /^Leeslamp/ })
  if ((page.viewportSize()?.width ?? 0) < 700) {
    // On a phone the lamps start folded.
    await expect(lamp).toBeHidden()
    await panel.getByText('Lampen', { exact: true }).click()
  }
  await expect(lamp).toBeVisible()
  expect(await findLayoutProblems(page)).toEqual([])
  const results = await new AxeBuilder({ page }).include('.head').include('[data-panel=overview]').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
  expect(results.violations.map((violation) => `${violation.id}: ${violation.help}`)).toEqual([])
})

test('opens a level, a room and a device in the example house', async ({ page }) => {
  // No camera flights, and time for slow frames.
  test.setTimeout(120_000)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  await page.getByRole('button', { name: 'Begane grond' }).click()
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Begane grond')
  await page.locator('[data-mark="room:woonkamer"]').click()
  const room = page.getByRole('region', { name: 'Woonkamer' })
  await expect(room).toContainText('m²', { timeout: 25_000 })
  await room.getByRole('button', { name: /Leeslamp/ }).click()
  await expect(page.getByRole('region', { name: 'Leeslamp' })).toContainText('Helderheid')
  await page.getByRole('button', { name: 'Leeslamp sluiten' }).click()
  await expect(page.getByRole('region', { name: 'Leeslamp' })).toHaveCount(0)

  // Every line in the picture has its colour in the legend.
  await page.getByRole('button', { name: 'Uitleg' }).click()
  const colours = await page.locator('.legend i').evaluateAll((lines) => lines.map((line) => getComputedStyle(line).backgroundColor))
  expect(colours).toEqual(['rgb(240, 160, 16)', 'rgb(47, 134, 238)', 'rgb(84, 72, 60)', 'rgb(148, 139, 128)'])
})

test('switches and asks first where needed, from the list that also works without 3D', async ({ page }) => {
  await page.addInitScript(() => {
    HTMLCanvasElement.prototype.getContext = () => null
  })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  const lamp = page.getByRole('switch', { name: /^Leeslamp/ })
  await lamp.click()
  await expect(lamp).not.toBeChecked({ timeout: 15_000 })
  await page.getByRole('button', { name: /^Frituurpan/ }).click()
  const fryer = page.getByRole('switch', { name: 'Frituurpan', exact: true })
  await fryer.click()
  await expect(page.getByText('Frituurpan aanzetten?')).toBeVisible()
  await page.getByRole('button', { name: 'Ja, zet aan' }).click()
  await expect(fryer).toBeChecked({ timeout: 15_000 })
})

test('fits a phone in the morning, when the forecast has the most hours, in the list without 3D', async ({ page }) => {
  await page.clock.setSystemTime(new Date('2026-12-22T06:00:00+01:00'))
  await page.addInitScript(() => {
    HTMLCanvasElement.prototype.getContext = () => null
  })
  await mockApi(page)
  await page.setViewportSize({ width: 375, height: 812 })
  await page.goto('/huis/voorbeeld')
  await expect(page.getByRole('switch', { name: /^Leeslamp/ })).toBeAttached()
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375)
})

test('moves a device in the example house and takes it back', async ({ page }) => {
  test.setTimeout(120_000)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  // The list of the edit mode is about the floor on the screen.
  await page.getByRole('button', { name: 'Begane grond' }).click()
  await page.getByRole('button', { name: 'Indelen' }).click()
  await page.locator('.pick', { hasText: 'Leeslamp' }).click()
  await page.getByRole('button', { name: 'Naar rechts' }).click()
  await page.getByRole('button', { name: 'Ongedaan maken' }).click()
  await expect(page.getByRole('button', { name: 'Ongedaan maken' })).toBeDisabled()
})

test('looks at yesterday and comes back to the present', async ({ page }) => {
  test.setTimeout(120_000)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  const time = page.getByRole('region', { name: 'Tijd en dag' })
  // On a phone the slider opens with a button.
  const chip = page.getByRole('button', { name: 'Tijd', exact: true })
  if (await chip.isVisible()) await chip.click()
  await time.getByRole('button', { name: 'Vorige dag' }).click()
  await expect(time.getByRole('slider')).toHaveAttribute('aria-valuetext', /^Gisteren .*Gemeten$/, { timeout: 25_000 })
  await time.getByRole('button', { name: 'Terug naar live' }).click()
  await expect(time.getByRole('slider')).toHaveAttribute('aria-valuetext', /Live$/, { timeout: 25_000 })
})

test('keeps the house in the picture on a phone when nobody turns it', async ({ page }) => {
  test.setTimeout(120_000)
  // On a phone a house that stands still is drawn from a kept picture; a copy that fails only shows in the console.
  await page.setViewportSize({ width: 390, height: 844 })
  const failures: string[] = []
  page.on('console', (message) => {
    if (message.text().includes('GL_INVALID')) failures.push(message.text())
  })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  await page.waitForTimeout(5_000)
  expect(failures).toEqual([])
})

test('stops drawing while nobody touches the house, and goes on at once', async ({ page }) => {
  test.setTimeout(120_000)
  await page.addInitScript(() => {
    // Nothing is really drawn: only the number of drawn frames counts, at the pace of a graphics card.
    const counter = window as unknown as { drawn: number; frames: number }
    counter.drawn = 0
    counter.frames = 0
    for (const name of ['drawArrays', 'drawElements', 'drawArraysInstanced', 'drawElementsInstanced']) {
      Object.assign(WebGL2RenderingContext.prototype, { [name]: () => counter.drawn++ })
    }
    const request = window.requestAnimationFrame.bind(window)
    window.requestAnimationFrame = (frame) => request((time) => {
      const before = counter.drawn
      frame(time)
      if (counter.drawn > before) counter.frames++
    })
  })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  const frames = async (ms: number): Promise<number> => {
    const read = (): Promise<number> => page.evaluate(() => (window as unknown as { frames: number }).frames)
    const before = await read()
    await page.waitForTimeout(ms)
    return (await read()) - before
  }
  // The example has wind and running power. A new value may ask for a frame now and then, but nothing keeps going.
  await expect.poll(() => frames(4000), { timeout: 60_000 }).toBeLessThan(10)
  await page.locator('.canvas').focus()
  await page.keyboard.press('ArrowLeft')
  expect(await frames(2000)).toBeGreaterThan(20)
})

test('draws the shadows once, not again for every step around the house', async ({ page }) => {
  test.setTimeout(120_000)
  await page.addInitScript(() => {
    const counter = window as unknown as { shadows: number }
    counter.shadows = 0
    for (const name of ['drawArrays', 'drawElements', 'drawArraysInstanced', 'drawElementsInstanced']) {
      Object.assign(WebGL2RenderingContext.prototype, { [name]: () => undefined })
    }
    // On software rendering the picture of the shadows is the only one of 1024 by 1024.
    const viewport = Object.getOwnPropertyDescriptor(WebGL2RenderingContext.prototype, 'viewport')?.value as (...at: number[]) => void
    Object.assign(WebGL2RenderingContext.prototype, {
      viewport(this: WebGL2RenderingContext, x: number, y: number, width: number, height: number) {
        if (width === 1024 && height === 1024) counter.shadows++
        viewport.call(this, x, y, width, height)
      },
    })
  })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  const shadows = (): Promise<number> => page.evaluate(() => (window as unknown as { shadows: number }).shadows)
  await page.waitForTimeout(3000)
  const before = await shadows()
  expect(before).toBeGreaterThan(0)
  await page.locator('.canvas').focus()
  for (let i = 0; i < 20; i++) {
    await page.keyboard.press('ArrowLeft')
    await page.waitForTimeout(100)
  }
  // Now and then the sun or the weather of the example moves on.
  expect(await shadows() - before).toBeLessThan(12)
})

test('refuses an owner without 2FA', async ({ page }) => {
  await mockApi(page, 'owner-without-2fa')
  await page.goto('/huis/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Geen toegang')
})
