import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { mainMenu, showList } from './support/phone'

/** Core flow external sources (ADR 0018): from the menu to a collection, edit a record, export to Excel. */
test('opens a collection from the menu and edits a record via the queue', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/')
  await (await mainMenu(page)).getByRole('link', { name: 'Bronnen' }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Bronnen' })).toBeVisible()
  await expect(page.getByText('De bron is niet bereikbaar.')).toBeVisible()

  await page.getByRole('link', { name: /Boeken 6/ }).click()
  await expect(page.getByRole('heading', { level: 1, name: 'Boeken' })).toBeVisible()
  await expect((await mainMenu(page)).getByRole('link', { name: 'Bronnen' })).toHaveClass(/router-link-active/)
  await expect(page.getByRole('row')).toHaveCount(7)

  await page.getByRole('searchbox', { name: 'Zoeken' }).fill('havelaar')
  await expect(page.getByRole('row')).toHaveCount(2)
  await page.getByRole('link', { name: 'Max Havelaar' }).click()
  await expect(page.getByRole('heading', { name: 'Max Havelaar' })).toBeFocused()
  await expect(page.getByLabel('Luisterduur')).toHaveAttribute('readonly', '')

  await page.getByLabel("Pagina's").fill('512')
  await page.getByRole('button', { name: 'Opslaan' }).click()
  await expect(page.getByText('De wijziging gaat via de wachtrij naar de bron.')).toBeVisible()
  await showList(page, testInfo)
  await expect(page.getByRole('row', { name: /Max Havelaar/ })).toContainText('Wordt verstuurd')
})

test('exports the collection as an Excel file', async ({ page }) => {
  await mockApi(page)
  await page.goto('/bronnen/0193a1c2-7d4e-7f00-8e00-000000000001/books')
  const download = page.waitForEvent('download')
  await page.getByRole('button', { name: 'Excel' }).click()
  expect((await download).suggestedFilename()).toMatch(/^Boekenkast-Boeken-\d{4}-\d{2}-\d{2}\.xlsx$/)
})

test('shows a read-only collection without save buttons', async ({ page }) => {
  await mockApi(page)
  await page.goto('/bronnen/0193a1c2-7d4e-7f00-8e00-000000000001/authors/r/a1')
  await expect(page.getByText('Deze collectie is alleen-lezen.')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Opslaan' })).toHaveCount(0)
})
