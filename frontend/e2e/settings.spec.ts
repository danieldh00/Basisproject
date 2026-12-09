import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { mainMenu } from './support/phone'

/** Instellingen (ADR 0025): one place for everything set up once, with its own side menu. */
test('opens Instellingen from the main menu and switches parts in the side menu', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  const main = await mainMenu(page)
  await expect(main.getByRole('link', { name: 'Koppelingen' })).toHaveCount(0)
  await main.getByRole('link', { name: 'Instellingen' }).click()

  await expect(page).toHaveURL(/\/instellingen\/koppelingen$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Koppelingen' })).toBeVisible()
  const side = page.getByRole('navigation', { name: 'Instellingen' })
  await side.getByRole('link', { name: /Bronnen/ }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Bronnen' })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Nieuwe bron' })).toBeVisible()
  await expect((await mainMenu(page)).getByRole('link', { name: 'Instellingen' })).toHaveClass(/router-link-active/)

  await side.getByRole('link', { name: /Account en beveiliging/ }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Beveiliging' })).toBeVisible()
})

test('Bronnen in the main menu shows the data and links to the settings', async ({ page }) => {
  await mockApi(page)
  await page.goto('/bronnen')
  await expect(page.getByRole('link', { name: /instellen$/ })).toHaveCount(0)
  await page.getByRole('link', { name: 'Bronnen beheren' }).click()
  await expect(page).toHaveURL(/\/instellingen\/bronnen$/)
})

test('revokes an AI app under AI-koppeling', async ({ page }) => {
  await mockApi(page)
  await page.goto('/instellingen/ai-koppeling')
  await expect(page.getByRole('heading', { level: 2, name: 'Claude' })).toBeVisible()
  await page.getByRole('button', { name: 'Toegang van Claude intrekken' }).click()
  await page.getByRole('button', { name: 'Toegang intrekken' }).click()
  await expect(page.getByText('Er is nu geen AI-app gekoppeld.')).toBeVisible()
})
