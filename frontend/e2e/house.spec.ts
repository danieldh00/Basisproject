import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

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

test('opens a level, a room and a device in the example house', async ({ page }) => {
  // No camera flights, and time for slow frames.
  test.setTimeout(150_000)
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
})

test('switches, asks first where needed and moves a device in the example house', async ({ page }) => {
  test.setTimeout(150_000)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await mockApi(page)
  await page.goto('/huis/voorbeeld')
  await expect(page.locator('.canvas.shown')).toBeVisible(DRAWN)
  const open = async (name: string) => {
    if ((await page.locator('.filters').count()) === 0) await page.getByRole('button', { name: 'Apparaten', exact: true }).click()
    await page.locator('.row', { hasText: name }).first().click()
    return page.getByRole('region', { name })
  }
  const lamp = await open('Leeslamp')
  await lamp.getByRole('switch').click()
  await expect(lamp.getByRole('switch')).not.toBeChecked({ timeout: 25_000 })
  const fryer = await open('Frituurpan')
  await fryer.getByRole('switch').click()
  await expect(fryer).toContainText('Frituurpan aanzetten?')
  await fryer.getByRole('button', { name: 'Ja, zet aan' }).click()
  await expect(fryer.getByRole('switch')).toBeChecked({ timeout: 25_000 })

  // On a phone the buttons at the bottom make room for the open sheet.
  const close = page.getByRole('button', { name: / sluiten$/ })
  while ((await close.count()) > 0) await close.first().click()
  await page.getByRole('button', { name: 'Indelen' }).click()
  await page.locator('.pick', { hasText: 'Leeslamp' }).click()
  await page.getByRole('button', { name: 'Naar rechts' }).click()
  await page.getByRole('button', { name: 'Ongedaan maken' }).click()
  await expect(page.getByRole('button', { name: 'Ongedaan maken' })).toBeDisabled()
})

test('looks at yesterday and comes back to the present', async ({ page }) => {
  test.setTimeout(150_000)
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

test('refuses an owner without 2FA', async ({ page }) => {
  await mockApi(page, 'owner-without-2fa')
  await page.goto('/huis/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Geen toegang')
})
