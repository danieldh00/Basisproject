import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** Core flow P1: board per status, create, edit, archive with undo, restore from the archive. */
test('shows the board with a column per status', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await expect(page).toHaveURL(/\/projecten$/)
  await expect(page.getByRole('heading', { level: 1, name: 'Mijn projecten' })).toBeVisible()
  for (const column of ['Gepland', 'Actief', 'Wacht', 'Afgerond']) {
    await expect(page.getByRole('heading', { level: 2, name: new RegExp(`^${column}`) })).toBeVisible()
  }
  await expect(page.getByRole('region', { name: /^Actief/ }).getByRole('link')).toHaveCount(2)
  await expect(page.getByText('Oude NAS uitfaseren')).toHaveCount(0)
})

test('creates a project and keeps it open for editing', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten')
  await page.getByRole('link', { name: 'Nieuw project' }).click()
  await expect(page.getByRole('heading', { name: 'Nieuw project' })).toBeFocused()

  await page.getByLabel('Naam').fill('Back-up naar off-site')
  await page.getByLabel('Status').selectOption({ label: 'Actief' })
  await page.getByRole('button', { name: 'Aanmaken' }).click()

  await expect(page).toHaveURL(/\/projecten\/[0-9a-f-]{36}$/)
  await expect(page.getByRole('heading', { name: 'PRJ-0007 bewerken' })).toBeVisible()
  await expect(page.getByRole('region', { name: /^Actief/ }).getByText('Back-up naar off-site')).toBeVisible()
})

test('edits a project from the board and shows server validation', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten')
  await page.getByRole('link', { name: /Zonnepanelen monitoren/ }).click()
  await expect(page.getByRole('heading', { name: 'PRJ-0003 bewerken' })).toBeVisible()

  await page.route('**/api/projects/*', (route) =>
    route.request().method() === 'PATCH'
      ? route.fulfill({ status: 422, json: { message: 'invalid', errors: { name: ['Vul een naam in.'] } } })
      : route.fallback(),
  )
  await page.getByLabel('Naam').fill('')
  await page.getByRole('button', { name: 'Opslaan' }).click()
  await expect(page.getByText('Vul een naam in.')).toBeVisible()
  await expect(page.getByLabel('Naam')).toHaveAttribute('aria-invalid', 'true')

  await page.unroute('**/api/projects/*')
  await page.getByLabel('Naam').fill('Zonnepanelen uitlezen')
  await page.getByLabel('Status').selectOption({ label: 'Wacht' })
  await page.getByRole('button', { name: 'Opslaan' }).click()
  await expect(page.getByRole('region', { name: /^Wacht/ }).getByText('Zonnepanelen uitlezen')).toBeVisible()
})

test('archives a project, offers undo and restores from the archive', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000004')
  await page.getByRole('button', { name: 'Archiveren' }).click()

  await expect(page).toHaveURL(/\/projecten$/)
  await expect(page.getByRole('status')).toContainText('PRJ-0004 is gearchiveerd.')
  await expect(page.getByText('Documentatie Proxmox')).toHaveCount(0)
  await page.getByRole('button', { name: 'Ongedaan maken' }).click()
  await expect(page.getByText('Documentatie Proxmox')).toBeVisible()

  await page.getByRole('button', { name: 'Archief tonen' }).click()
  await page.getByRole('button', { name: 'PRJ-0006 terugzetten' }).click()
  await expect(page.getByRole('region', { name: /^Afgerond/ }).getByText('Oude NAS uitfaseren')).toBeVisible()
})

test('closes the panel with the close button', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001')
  await page.getByRole('link', { name: 'Paneel sluiten' }).click()
  await expect(page).toHaveURL(/\/projecten$/)
  await expect(page.getByRole('complementary')).toHaveCount(0)
})
