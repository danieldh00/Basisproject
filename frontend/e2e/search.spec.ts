import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { showList } from './support/phone'

/** Core flow search and tags (ADR 0024): find from the header, open a hit, filter on a tag. */
test('finds a project from the header field and opens it with the keyboard', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await page.keyboard.press('/')
  const field = page.getByRole('combobox', { name: 'Zoeken in projecten, taken en ideeën' })
  await expect(field).toBeFocused()

  await field.fill('thuis')
  const options = page.getByRole('option')
  await expect(options.first()).toContainText('Thuisnetwerk')
  await field.press('ArrowDown')
  await field.press('Enter')

  await expect(page).toHaveURL(/\/projecten\/0193a1c2-7d4e-7f00-8b00-000000000002$/)
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Thuisnetwerk')
})

test('shows all results on Enter and filters them on a tag', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  const field = page.getByRole('combobox', { name: 'Zoeken in projecten, taken en ideeën' })
  await field.fill('th')
  await expect(page.getByRole('option', { name: 'Alle resultaten (Enter)' })).toBeVisible()
  await field.press('Enter')

  await expect(page).toHaveURL(/\/zoeken\?q=th$/)
  await expect(page.getByRole('heading', { name: 'Ideeën' })).toBeVisible()
  await page.getByRole('group', { name: 'Filter op tag' }).getByRole('button', { name: 'thuis' }).click()
  await expect(page).toHaveURL(/tag=thuis/)
  await expect(page.locator('.hit')).toHaveCount(2)
})

test('filters the board on a tag and manages tags', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/projecten')
  await page.getByRole('group', { name: 'Filter op tag' }).getByRole('button', { name: 'werk' }).click()
  await expect(page.locator('.project-row')).toHaveCount(1)

  await page.getByRole('link', { name: 'Tags beheren' }).click()
  await page.getByRole('link', { name: /werk/ }).click()
  await page.getByLabel('Naam').fill('klanten')
  await page.getByRole('button', { name: 'Opslaan' }).click()
  await expect(page.getByLabel('Naam')).toHaveValue('klanten')
  await showList(page, testInfo)
  await expect(page.getByRole('link', { name: /klanten/ })).toBeVisible()
})
