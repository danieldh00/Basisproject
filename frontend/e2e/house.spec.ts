import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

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
  await expect(page.getByRole('navigation')).toHaveCount(0)
})

test('refuses an owner without 2FA', async ({ page }) => {
  await mockApi(page, 'owner-without-2fa')
  await page.goto('/huis/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Geen toegang')
})
