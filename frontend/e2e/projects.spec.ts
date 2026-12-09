import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { isPhone, showColumn, showList } from './support/phone'

/** Core flow P1: board per status, create, edit, archive with undo, restore from the archive. */
test('shows the board with a column per status', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/projecten')
  await expect(page.getByRole('heading', { level: 1, name: 'Mijn projecten' })).toBeVisible()
  // On a phone one column at a time, picked with the status buttons (ADR 0032).
  const phone = testInfo.project.name === 'mobile-375'
  for (const column of ['Gepland', 'Actief', 'Wacht', 'Afgerond']) {
    if (phone) await page.getByRole('group', { name: 'Kolom tonen' }).getByRole('button', { name: new RegExp(`^${column}`) }).click()
    await expect(page.getByRole('heading', { level: 2, name: new RegExp(`^${column}`) })).toBeVisible()
  }
  if (phone) await page.getByRole('button', { name: /^Actief/ }).click()
  await expect(page.getByRole('region', { name: /^Actief/ }).getByRole('link')).toHaveCount(2)
  await expect(page.getByText('Oude NAS uitfaseren')).toHaveCount(0)
})

test('creates a project and keeps it open for editing', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/projecten')
  await page.getByRole('link', { name: 'Nieuw project' }).click()
  await expect(page.getByRole('heading', { name: 'Nieuw project' })).toBeFocused()

  await page.getByLabel('Naam').fill('Back-up naar off-site')
  await page.getByLabel('Status').selectOption({ label: 'Actief' })
  await page.getByRole('button', { name: 'Aanmaken' }).click()

  await expect(page).toHaveURL(/\/projecten\/[0-9a-f-]{36}$/)
  await expect(page.getByRole('heading', { name: 'PRJ-0007 bewerken' })).toBeVisible()
  await showList(page, testInfo)
  await expect(page.getByRole('region', { name: /^Actief/ }).getByText('Back-up naar off-site')).toBeVisible()
})

test('edits a project from the board and shows server validation', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/projecten')
  await showColumn(page, 'Gepland')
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
  await expect(page.getByLabel('Status')).toHaveValue('on_hold')
  await showList(page, testInfo)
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
  await showColumn(page, 'Afgerond')
  await expect(page.getByRole('region', { name: /^Afgerond/ }).getByText('Oude NAS uitfaseren')).toBeVisible()
})

test('closes the panel with the close button', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001')
  await page.getByRole('link', { name: 'Paneel sluiten' }).click()
  await expect(page).toHaveURL(/\/projecten$/)
  await expect(page.getByRole('complementary')).toHaveCount(0)
})

test('manages tasks in the panel and progress follows them', async ({ page }, testInfo) => {
  // On a phone the panel covers the board (ADR 0032), so the card is only checked on the wide screen.
  const cardShown = !isPhone(testInfo)
  await mockApi(page)
  await page.goto('/projecten')
  const card = page.getByRole('link', { name: /Dashboard-fundament/ })
  await expect(card).toContainText('1/3 taken')
  await card.click()

  const tasks = page.getByRole('region', { name: /^Taken/ })
  await expect(tasks).toContainText('1/3 afgerond')
  await expect(tasks.getByText('#14')).toBeVisible()
  await expect(page.getByLabel(/^Voortgang/)).toHaveCount(0)
  await expect(page.getByText('Voortgang: 33%')).toBeVisible()

  await tasks.getByLabel('Nieuwe taak').fill('Prompt schrijven')
  await tasks.getByLabel('Nieuwe taak').press('Enter')
  await expect(tasks.getByText('Prompt schrijven')).toBeVisible()
  await expect(tasks.getByLabel('Nieuwe taak')).toHaveValue('')
  if (cardShown) await expect(card).toContainText('1/4 taken')

  await tasks.getByRole('checkbox', { name: 'GitHub-issues synchroniseren' }).check()
  await expect(tasks).toContainText('2/4 afgerond')
  await expect(page.getByText('Voortgang: 50%')).toBeVisible()
  if (cardShown) await expect(card).toContainText('2/4 taken')

  await tasks.getByRole('button', { name: 'Taak verwijderen: Prompt schrijven' }).click()
  await expect(tasks.getByText('Prompt schrijven')).toHaveCount(0)
  if (cardShown) await expect(card).toContainText('2/3 taken')
})

test('copies a prompt with the project and its tasks', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001')
  await page.getByRole('button', { name: 'Prompt genereren' }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Prompt gekopieerd' })).toBeVisible()

  const prompt = await page.evaluate(() => navigator.clipboard.readText())
  expect(prompt).toContain('# PRJ-0001: Dashboard-fundament')
  expect(prompt).toContain('- [ ] Takenlijst per project (#14)')
  expect(prompt).toContain('- [x] Laravel-API opzetten')
})

test('links a GitHub repository and shows issue tasks read-only', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001')
  await expect(page.getByLabel(/^GitHub-repository/)).toHaveValue('danieldh00/Basisproject')

  const tasks = page.getByRole('region', { name: /^Taken/ })
  await expect(tasks.getByRole('link', { name: 'GitHub-issue #14 openen' })).toHaveAttribute('href', 'https://github.com/danieldh00/Basisproject/issues/14')
  await expect(tasks.getByRole('checkbox', { name: 'Takenlijst per project' })).toBeDisabled()
  await expect(tasks.getByRole('button', { name: 'Taak verwijderen: Takenlijst per project' })).toHaveCount(0)

  await tasks.getByRole('button', { name: 'Nu synchroniseren' }).click()
  await expect(tasks.getByText(/bijgewerkt .*13:00/)).toBeVisible({ timeout: 10_000 })
})
