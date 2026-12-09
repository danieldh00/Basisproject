import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { isPhone, mainMenu, showList } from './support/phone'

/** Core flow P2: capture, filter, edit, convert into a project, archive with undo, restore. */
test('captures ideas in a row from the menu', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten')
  await (await mainMenu(page)).getByRole('link', { name: 'Ideeën' }).click()
  await expect(page).toHaveURL(/\/ideeen$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Ideeën' })).toBeVisible()
  await expect(page.getByText('Oude printer verkopen')).toHaveCount(0)

  const field = page.getByRole('textbox', { name: 'Nieuw idee' })
  await field.fill('Podcast beginnen')
  await field.press('Enter')
  await expect(page.getByRole('link', { name: /IDE-0006 Podcast beginnen/ })).toBeVisible()
  await expect(field).toBeFocused()
  await expect(field).toHaveValue('')
})

test('filters on status', async ({ page }) => {
  await mockApi(page)
  await page.goto('/ideeen')
  await page.getByRole('button', { name: 'Geparkeerd' }).click()
  await expect(page.getByRole('link', { name: /^IDE-/ })).toHaveCount(1)
  await expect(page.getByText('Thuisautomatisering: verwarming per kamer')).toBeVisible()
})

test('edits an idea and converts it into a project', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/ideeen')
  await page.getByRole('link', { name: /Back-up van de NAS/ }).click()
  await expect(page.getByRole('heading', { name: 'IDE-0004 bewerken' })).toBeFocused()

  await page.getByLabel('Status', { exact: true }).selectOption({ label: 'Geparkeerd' })
  await page.getByRole('button', { name: 'Opslaan' }).click()
  // On a phone the panel covers the list (ADR 0032); the list is checked on the wide screen.
  if (!isPhone(testInfo)) await expect(page.getByRole('link', { name: /Back-up van de NAS/ })).toContainText('Geparkeerd')

  await page.getByRole('button', { name: 'Omzetten naar project' }).click()
  await expect(page.getByRole('complementary').getByRole('link', { name: 'PRJ-0007 Back-up van de NAS ook naar een tweede locatie' })).toBeVisible()
  await expect(page.getByLabel('Status', { exact: true })).toHaveCount(0)
  await page.getByRole('complementary').getByRole('link', { name: /PRJ-0007/ }).click()
  await expect(page).toHaveURL(/\/projecten\/[0-9a-f-]{36}$/)
  await showList(page, testInfo)
  await expect(page.getByRole('region', { name: /^Gepland/ }).getByText('Back-up van de NAS ook naar een tweede locatie')).toBeVisible()
})

test('archives an idea, offers undo and restores from the archive', async ({ page }) => {
  await mockApi(page)
  await page.goto('/ideeen/0193a1c2-7d4e-7f00-8d00-000000000003')
  await page.getByRole('button', { name: 'Archiveren' }).click()
  await expect(page).toHaveURL(/\/ideeen$/)
  await expect(page.getByRole('status')).toContainText('IDE-0003 is gearchiveerd.')
  await page.getByRole('button', { name: 'Ongedaan maken' }).click()
  await expect(page.getByText('Thuisautomatisering: verwarming per kamer')).toBeVisible()

  await page.getByRole('button', { name: 'Archief tonen' }).click()
  await page.getByRole('button', { name: 'IDE-0001 terugzetten' }).click()
  await expect(page.getByRole('link', { name: /Oude printer verkopen/ })).toBeVisible()
})
