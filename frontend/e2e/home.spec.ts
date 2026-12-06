import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** Core flow P3: the start screen shows key figures and the active projects, and leads to the board. */
test('shows key figures per status and the active projects, high priority first', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Goede(morgen|middag|navond), Eigenaar$/)
  await expect(page.getByRole('link', { name: 'Overzicht' })).toHaveAttribute('aria-current', 'page')

  const figures = page.getByRole('definition')
  await expect(figures).toHaveText(['1', '2', '1', '1']) // planned, active, on hold, done; the archived project is left out
  const cards = page.getByRole('region', { name: 'Actieve projecten' }).getByRole('listitem')
  await expect(cards).toHaveCount(2)
  await expect(cards.first()).toContainText('Dashboard-fundament')
})

test('opens an active project on the board', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await page.getByRole('link', { name: /Dashboard-fundament/ }).click()
  await expect(page).toHaveURL(/\/projecten\/0193a1c2-7d4e-7f00-8b00-000000000001$/)
  await expect(page.getByRole('heading', { name: 'PRJ-0001 bewerken' })).toBeVisible()
})

test('says so when there are no active projects', async ({ page }) => {
  const state = await mockApi(page)
  state.projects = state.projects.filter((p) => p.status !== 'active')
  await page.goto('/')
  await expect(page.getByText('Geen actieve projecten.')).toBeVisible()
})
