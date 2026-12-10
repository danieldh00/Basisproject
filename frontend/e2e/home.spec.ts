import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { mainMenu } from './support/phone'

/** Core flow P3: the start screen shows key figures, active projects and open ideas, and captures an idea. */
test('shows key figures per status and the active projects, high priority first', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Goede(morgen|middag|navond), Eigenaar$/)
  await expect((await mainMenu(page)).getByRole('link', { name: 'Overzicht' })).toHaveAttribute('aria-current', 'page')

  const figures = page.getByRole('definition')
  await expect(figures).toHaveText(['1', '2', '1', '1']) // planned, active, on hold, done; the archived project is left out
  // Only the cards themselves; a card has its own list of tags.
  const cards = page.getByRole('region', { name: 'Actieve projecten' }).getByRole('list').first().locator(':scope > li')
  await expect(cards).toHaveCount(2)
  await expect(cards.first()).toContainText('Dashboard-fundament')
})

test('opens an active project on the board', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await page.getByRole('link', { name: /Dashboard-fundament/ }).click()
  await expect(page).toHaveURL(/\/projecten\/0193a1c2-7d4e-7f00-8b00-000000000001$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Dashboard-fundament' })).toBeVisible()
})

test('says so when there are no active projects', async ({ page }) => {
  const state = await mockApi(page)
  state.projects = state.projects.filter((p) => p.status !== 'active')
  await page.goto('/')
  await expect(page.getByText('Geen actieve projecten.')).toBeVisible()
})

test('shows the newest open ideas and captures a new one on top', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  const ideas = page.getByRole('region', { name: 'Laatste ideeën' }).getByRole('listitem')
  await expect(ideas).toHaveCount(3) // archived and converted ideas are left out
  await expect(ideas.first()).toContainText('Kassasysteem')

  await page.getByLabel('Nieuw idee').fill('Wekelijkse back-uprapportage per mail')
  await page.getByRole('button', { name: 'Vastleggen' }).click()
  await expect(ideas.first()).toContainText('Wekelijkse back-uprapportage per mail')
  await expect(page.getByLabel('Nieuw idee')).toBeFocused()
})

test('opens an idea in its panel', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await page.getByRole('link', { name: /Back-up van de NAS/ }).click()
  await expect(page).toHaveURL(/\/ideeen\/[0-9a-f-]{36}$/)
})
