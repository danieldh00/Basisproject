import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Page } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'

/** The mobile app under /pwa (ADR 0053): own screens, app-like layout, parts that follow the server. */
const PROJECT = '0193a1c2-7d4e-7f00-8b00-000000000001'

async function noSidewaysScroll(page: Page): Promise<boolean> {
  return page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)
}

test('shows the start screen with the tab bar and tiles in the lower half', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Goede(morgen|middag|navond), Eigenaar$/)

  const tabs = page.getByRole('navigation', { name: 'Hoofdmenu' })
  await expect(tabs.getByRole('link')).toHaveText(['Start', 'Projecten', 'Taken', 'Vastleggen'])
  await expect(tabs.getByRole('button', { name: 'Meer' })).toBeVisible()
  await tabs.getByRole('button', { name: 'Meer' }).click()
  await expect(page.getByRole('menuitem')).toHaveText(['Wijnkelder', 'Account en meldingen'])
  await page.keyboard.press('Escape')

  const viewport = page.viewportSize()
  const tile = await page.locator('.tile').first().boundingBox()
  expect(tile).not.toBeNull()
  if (tile && viewport) expect(tile.y).toBeGreaterThan(viewport.height / 2)
  expect(await noSidewaysScroll(page)).toBe(true)
})

test('has no desktop menu and no link into the desktop app', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/')
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()

  await expect(page.getByRole('navigation', { name: 'Hoofdmenu' })).toHaveCount(1)
  const hrefs = await page.locator('a[href]').evaluateAll((links) => links.map((link) => link.getAttribute('href') ?? ''))
  expect(hrefs.filter((href) => !href.startsWith('/pwa/'))).toEqual([])
})

test('links the manifest and a startup image, and shows no version number', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/meer')
  await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', '/pwa/manifest.webmanifest')
  expect(await page.locator('link[rel="apple-touch-startup-image"]').count()).toBeGreaterThan(5)
  await expect(page.getByText(/\bv?\d+\.\d+\.\d+\b/)).toHaveCount(0)

  const manifest = await page.request.get('/pwa/manifest.webmanifest')
  const body = (await manifest.json()) as { scope: string; start_url: string; display: string }
  expect(body).toMatchObject({ scope: '/pwa/', start_url: '/pwa/', display: 'standalone' })
})

test('opens a project, has a back arrow and an action bar above the tab bar, and adds a task', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/projecten')
  await page.getByRole('link', { name: /Dashboard-fundament/ }).click()
  await expect(page).toHaveURL(new RegExp(`/pwa/projecten/${PROJECT}$`))
  await expect(page.getByRole('button', { name: 'Terug' })).toBeVisible()

  const bar = await page.locator('.actionbar').boundingBox()
  const tabs = await page.getByRole('navigation', { name: 'Hoofdmenu' }).boundingBox()
  expect(bar && tabs && bar.y + bar.height <= tabs.y).toBe(true)

  const created = page.waitForRequest((request) => request.method() === 'POST' && request.url().endsWith(`/api/projects/${PROJECT}/tasks`))
  await page.getByLabel('Nieuwe taak').fill('Foto van de meterkast maken')
  await page.getByRole('button', { name: 'Toevoegen' }).click()
  expect((await created).headers()['x-pwa-part']).toBe('projects')
  await page.getByRole('button', { name: 'Terug' }).click()
  await expect(page).toHaveURL(/\/pwa\/projecten$/)
})

test('cuts a long project description and opens it with "Meer lezen"', async ({ page }) => {
  const state = await mockApi(page)
  const project = state.projects.find((item) => item.id === PROJECT)
  if (project) project.description = 'Een lange beschrijving die flink doorgaat. '.repeat(40)
  await page.goto(`/pwa/projecten/${PROJECT}`)
  const text = page.locator('.clamp-text').first()
  await expect(page.getByRole('button', { name: 'Meer lezen' })).toBeVisible()
  const cut = (await text.boundingBox())?.height ?? 0
  expect(cut).toBeLessThan(120)
  expect(await noSidewaysScroll(page)).toBe(true)
  await page.getByRole('button', { name: 'Meer lezen' }).click()
  expect((await text.boundingBox())?.height ?? 0).toBeGreaterThan(cut)
  await expect(page.getByRole('button', { name: 'Minder' })).toBeVisible()
})

test('the logo goes to the start screen', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/projecten')
  await page.getByRole('link', { name: 'Naar het startscherm' }).click()
  await expect(page).toHaveURL(/\/pwa\/$/)
})

test('captures an idea', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/vastleggen')
  await page.getByLabel('Titel').fill('Wekelijkse samenvatting per mail')
  await page.getByRole('button', { name: 'Opslaan' }).click()
  await expect(page.getByText('Idee opgeslagen.')).toBeVisible()
})

test('shows initials in the header and signs out from there', async ({ page }) => {
  const state = await mockApi(page)
  await page.goto('/pwa/')
  await page.getByRole('button', { name: 'Account' }).click()
  await expect(page.getByRole('button', { name: 'Account' })).toHaveText('E')
  await page.getByRole('button', { name: 'Uitloggen' }).click()
  state.visitor = 'guest'
  await expect(page).toHaveURL(/\/pwa\/inloggen$/)
})

test('sends a guest to the app sign-in', async ({ page }) => {
  await mockApi(page, 'guest')
  await page.goto('/pwa/projecten')
  await expect(page).toHaveURL(/\/pwa\/inloggen\?terug=/)
  await expect(page.getByRole('heading', { name: 'Inloggen' })).toBeVisible()
})

test('a part that is off has no tab and its address goes to another part', async ({ page }) => {
  const state = await mockApi(page)
  state.pwaParts = ['start', 'projects']
  await page.goto('/pwa/meldingen')
  await expect(page).toHaveURL(/\/pwa\/$/)
  await expect(page.getByRole('navigation', { name: 'Hoofdmenu' }).getByRole('link')).toHaveText(['Start', 'Projecten'])
})

test('layout and accessibility of the app screens', async ({ page }) => {
  await mockApi(page)
  for (const path of ['/pwa/', '/pwa/projecten', `/pwa/projecten/${PROJECT}`, '/pwa/meldingen', '/pwa/vastleggen', '/pwa/meer']) {
    await page.goto(path)
    await page.waitForLoadState('networkidle')
    expect(await findLayoutProblems(page), path).toEqual([])
    expect(await noSidewaysScroll(page), path).toBe(true)
    const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
    expect(results.violations.map((violation) => `${violation.id}: ${violation.help}`), path).toEqual([])
  }
})
