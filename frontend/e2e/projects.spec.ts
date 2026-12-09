import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { showColumn, showList } from './support/phone'

/** Core flow P1: board per status, create, edit, archive with undo, restore from the archive. */
test('shows the board with a column per status', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten')
  await expect(page.getByRole('heading', { level: 1, name: 'Mijn projecten' })).toBeVisible()
  // On a phone one column at a time, picked with the status buttons (ADR 0032); showColumn does nothing on a wide screen.
  for (const column of ['Gepland', 'Actief', 'Wacht', 'Afgerond']) {
    await showColumn(page, column)
    await expect(page.getByRole('heading', { level: 2, name: new RegExp(`^${column}`) })).toBeVisible()
  }
  await showColumn(page, 'Actief')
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

test('opens the task board, converts prefixes, adds and ticks off tasks', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/projecten')
  const card = page.getByRole('link', { name: /Dashboard-fundament/ })
  await expect(card).toContainText('1/5 taken')
  await card.click()

  const summary = page.getByRole('region', { name: /^Taken$/ })
  await expect(summary).toContainText('1/5 afgerond')
  await expect(page.getByText('Voortgang: 20%')).toBeVisible()
  await summary.getByRole('link', { name: 'Taken openen' }).click()
  await expect(page).toHaveURL(/\/taken$/)

  const board = page.getByRole('region', { name: /· taken$/ })
  await showColumn(page, 'Te doen')
  await expect(board.getByText('#14')).toBeVisible()
  await board.getByRole('button', { name: 'Omzetten', exact: true }).click()
  await expect(board.getByText('2 taken omgezet, 1 nieuwe secties.')).toBeVisible()
  await board.getByRole('button', { name: 'Per sectie' }).click()
  await showColumn(page, 'Woning')
  const woning = board.getByRole('region', { name: /^Sectie Woning|^Woning/ })
  await expect(woning).toContainText('switch plaatsen')
  await expect(woning).toContainText('0/2')

  await woning.getByRole('button', { name: '+ Taak toevoegen' }).click()
  await woning.getByLabel('Nieuwe taak in Woning').fill('Vezel patchen')
  await woning.getByLabel('Nieuwe taak in Woning').press('Enter')
  await expect(woning).toContainText('Vezel patchen')
  await expect(card).toHaveCount(0)

  await woning.getByRole('checkbox', { name: 'Afgerond: switch plaatsen' }).click()
  await expect(woning).toContainText('1/3')
  await expect(page.getByRole('complementary')).toContainText('2/6 afgerond')

  await page.getByRole('link', { name: 'Terug naar het projectbord' }).click()
  await showList(page, testInfo)
  await expect(page.getByRole('link', { name: /Dashboard-fundament/ })).toContainText('2/6 taken')
})

test('edits and moves a task on the board', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001/taken')
  const board = page.getByRole('region', { name: /· taken$/ })
  await board.getByRole('button', { name: '+ Sectie' }).click()
  await board.getByLabel('Nieuwe sectie').fill('Schuur')
  await board.getByLabel('Nieuwe sectie').press('Enter')
  const schuur = board.getByRole('region', { name: /Schuur/ })
  // Adding a section switches to the section view, where it is a column.
  await expect(schuur).toContainText('Nog geen taken.')
  await expect(board.getByRole('button', { name: 'Per sectie' })).toHaveAttribute('aria-pressed', 'true')

  await showColumn(page, 'Zonder sectie')
  await board.getByRole('button', { name: 'Bewerken: GitHub-issues synchroniseren' }).click()
  await board.getByLabel('Taak', { exact: true }).fill('Issues ophalen')
  await board.getByLabel('Toelichting (optioneel)').fill('Elk kwartier')
  await board.getByRole('combobox', { name: 'Status' }).selectOption({ label: 'Wacht' })
  await board.getByRole('combobox', { name: 'Sectie' }).selectOption({ label: 'Schuur' })
  await board.getByRole('button', { name: 'Opslaan' }).click()
  await showColumn(page, 'Schuur')
  await expect(schuur).toContainText('Issues ophalen')
  await expect(schuur).toContainText('Elk kwartier')
  await expect(schuur.locator('.kicker')).toHaveText('Wacht')

  // Per status: the card sits under "Wacht" with its section as the small heading.
  await board.getByRole('button', { name: 'Per status' }).click()
  await showColumn(page, 'Wacht')
  const waiting = board.getByRole('region', { name: /^Wacht/ })
  await expect(waiting).toContainText('Issues ophalen')
  await expect(waiting.locator('.kicker')).toHaveText('Schuur')
})

test('drags a card to another status', async ({ page }, testInfo) => {
  // Dragging is a mouse feature; on a phone the status select in the edit form does the same (tested above).
  test.skip(testInfo.project.name === 'mobile-375', 'no drag and drop on touch')
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001/taken')
  const board = page.getByRole('region', { name: /· taken$/ })
  const todo = board.getByRole('region', { name: /^Te doen/ })
  const doing = board.getByRole('region', { name: /^Bezig/ })
  await expect(doing).toContainText('GitHub-issues synchroniseren')

  await todo.locator('.task-card', { hasText: 'woning: AP omzetten' }).dragTo(doing)
  await expect(doing).toContainText('woning: AP omzetten')
  await expect(page.getByRole('complementary')).toContainText('2 bezig')
})

test('copies a prompt with the project and its tasks', async ({ page, context }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write'])
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001/taken')
  await page.getByRole('button', { name: 'Prompt genereren' }).click()
  await expect(page.getByRole('status').filter({ hasText: 'Prompt gekopieerd' })).toBeVisible()

  const prompt = await page.evaluate(() => navigator.clipboard.readText())
  expect(prompt).toContain('# PRJ-0001: Dashboard-fundament')
  expect(prompt).toContain('- [ ] Takenlijst per project (#14)')
  expect(prompt).toContain('- [x] Laravel-API opzetten')
})

test('links a GitHub repository and shows issue tasks read-only', async ({ page }) => {
  await mockApi(page)
  await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001/taken')
  await expect(page.getByLabel(/^GitHub-repository/)).toHaveValue('danieldh00/Basisproject')

  const tasks = page.getByRole('region', { name: /· taken$/ })
  await showColumn(page, 'Te doen')
  await expect(tasks.getByRole('link', { name: 'GitHub-issue #14 openen' })).toHaveAttribute('href', 'https://github.com/danieldh00/Basisproject/issues/14')
  await expect(tasks.getByRole('checkbox', { name: 'Afgerond: Takenlijst per project' })).toBeDisabled()
  await tasks.getByRole('button', { name: 'Bewerken: Takenlijst per project' }).click()
  await expect(tasks.getByRole('button', { name: 'Verwijderen' })).toHaveCount(0)
  await tasks.getByRole('button', { name: 'Annuleren' }).click()

  await tasks.getByRole('button', { name: 'Nu synchroniseren' }).click()
  await expect(tasks.getByText(/bijgewerkt .*13:00/)).toBeVisible({ timeout: 10_000 })
})
