import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { findLayoutProblems } from './support/layout'
import { reportCards, reportIds, reportProjectId } from './support/reports-mock'
import { expect, test } from './support/test'

/** The mobile app under /pwa (ADR 0053): own screens, app-like layout, parts that follow the server. */
const PROJECT = '0193a1c2-7d4e-7f00-8b00-000000000001'

// The phone layout: a wide window gets the tablet one, which `tablet.spec.ts` covers (ADR 0105).
test.beforeEach(async ({ page, isMobile }) => {
  if (!isMobile) await page.setViewportSize({ width: 700, height: 900 })
})

async function noSidewaysScroll(page: Page): Promise<boolean> {
  return page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)
}

test('shows the start screen with the tab bar and a tile per part', async ({ page }) => {
  await mockApi(page)
  await page.goto('/pwa/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Goede(morgen|middag|navond), Eigenaar$/)

  const tabs = page.getByRole('navigation', { name: 'Hoofdmenu' })
  await expect(tabs.getByRole('link')).toHaveText(['Start', 'Projecten', 'Taken', 'Nieuw'])
  await expect(tabs.getByRole('button', { name: 'Meer' })).toBeVisible()
  await tabs.getByRole('button', { name: 'Meer' }).click()
  await expect(page.getByRole('menuitem')).toHaveText(['Status', 'Account en meldingen'])
  await page.keyboard.press('Escape')

  const tiles = page.getByRole('navigation', { name: 'Onderdelen' }).getByRole('link')
  await expect(tiles).toHaveText([/Takenbord\s*6 open taken, 1 wacht op jou/, /Projecten\s*2 actief/, /Vastleggen/])
  await expect(tiles.first()).toHaveClass(/lit/)
  expect(await noSidewaysScroll(page)).toBe(true)
})

test('keeps the header and the tab bar in place while a long screen scrolls', async ({ page }) => {
  const state = await mockApi(page)
  state.pwaParts = ['start', 'lists']
  await page.goto('/pwa/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001')
  const input = page.getByLabel('Nieuw item')
  for (let n = 1; n <= 15; n += 1) {
    await input.fill(`Artikel ${String(n)}`)
    await input.press('Enter')
  }
  const tabs = page.getByRole('navigation', { name: 'Hoofdmenu' })
  const before = await tabs.boundingBox()
  await page.getByRole('link', { name: 'Artikel 15' }).scrollIntoViewIfNeeded()
  await page.locator('.app-scroll').evaluate((element) => { element.scrollTo(0, element.scrollHeight) })

  // The page itself must not scroll: on an iPhone that is what sets the bars loose (ADR 0079).
  const scrolled = await page.evaluate(() => {
    window.scrollTo(0, 500)
    return { page: window.scrollY, screen: document.querySelector('.app-scroll')?.scrollTop ?? 0 }
  })
  expect(scrolled.page).toBe(0)
  expect(scrolled.screen).toBeGreaterThan(0)
  expect(await tabs.boundingBox()).toEqual(before)
  // The last row ends above the tab bar.
  const last = await page.locator('.app-scroll .row').last().boundingBox()
  expect(last && before && last.y + last.height <= before.y).toBe(true)

  // Another screen starts at the top again.
  await tabs.getByRole('link', { name: 'Start' }).click()
  // The list screen has a heading too, so wait for the new address before looking at the position.
  await expect(page).toHaveURL(/\/pwa\/?$/)
  await expect.poll(() => page.locator('.app-scroll').evaluate((element) => element.scrollTop)).toBe(0)
})

test('keeps the tab bar in view when the browser reports a dvh that is too tall', async ({ page }) => {
  // Chrome does this in an installed app on Android after a reload; a browser here cannot, so the stylesheet plays it.
  let raised = 0
  await page.route('**/*.css', async (route) => {
    const response = await route.fetch()
    const body = (await response.text()).replace(/\b100dvh\b/g, () => { raised += 1; return 'calc(100dvh + 56px)' })
    await route.fulfill({ response, body })
  })
  await mockApi(page)
  await page.goto('/pwa/')
  const tabs = page.getByRole('navigation', { name: 'Hoofdmenu' })
  await expect(tabs).toBeVisible()
  expect(raised).toBeGreaterThan(0)

  const bar = await tabs.boundingBox()
  expect(bar && bar.y + bar.height).toBeLessThanOrEqual(page.viewportSize()?.height ?? 0)
})

test('chooses per kind which notifications arrive', async ({ page }) => {
  // A browser that is subscribed already; the real push service is out of reach here.
  await page.addInitScript(() => {
    Object.defineProperty(Notification, 'permission', { get: () => 'granted' })
    const subscription = { endpoint: 'https://fcm.googleapis.com/fcm/send/abc' }
    Object.defineProperty(navigator, 'serviceWorker', { value: { ready: Promise.resolve({ pushManager: { getSubscription: () => Promise.resolve(subscription) } }) } })
  })
  const state = await mockApi(page)
  state.pushSubscribed = true
  await page.goto('/pwa/meer')
  const lists = page.getByRole('checkbox', { name: /Lijstjes/ })
  await expect(lists).not.toBeChecked()
  await expect(page.getByRole('checkbox', { name: /Open vragen/ })).toBeChecked()

  const saved = page.waitForRequest((request) => request.method() === 'PUT' && request.url().endsWith('/api/pwa/push/topics'))
  await lists.click()
  expect((await saved).postDataJSON()).toEqual({ topic: 'lists', enabled: true })
  await expect(lists).toBeChecked()
  expect(await findLayoutProblems(page)).toEqual([])
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
  expect(results.violations.map((violation) => `${violation.id}: ${violation.help}`)).toEqual([])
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

for (const [kind, description] of [
  ['one paragraph', 'Een lange beschrijving die flink doorgaat. '.repeat(40)],
  ['paragraphs and a list', '**Doel**: een korte alinea.\n\nNog een alinea.\n\n' + '- een punt\n'.repeat(20)],
] as const) test(`cuts a long project description and opens it with "Meer lezen" (${kind})`, async ({ page }) => {
  const state = await mockApi(page)
  const project = state.projects.find((item) => item.id === PROJECT)
  if (project) project.description = description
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

test('shows that an approved task waits for the release on the board', async ({ page }) => {
  const state = await mockApi(page)
  const approved = { status: 'te testen', waiting_on: null }
  await page.route(`**/api/projects/${reportProjectId}/tasks`, (route) => {
    const cards = reportCards()
    const card = cards[reportIds.waiting]
    return route.fulfill({
      json: { data: state.tasks[reportProjectId], sections: [], reports: { ...cards, [reportIds.waiting]: { ...card, ...approved, approved: true } } },
    })
  })
  await page.goto(`/pwa/projecten/${reportProjectId}`)
  await page.getByRole('button', { name: /^Wacht/ }).click()
  await expect(page.locator('.taskrow').getByText('goedgekeurd · wacht op release')).toBeVisible()
  await expect(page.locator('.taskrow').getByText('Vraag', { exact: true })).toHaveCount(0)
  expect(await findLayoutProblems(page)).toEqual([])
})

test('a tap on a task opens the conversation with the reply bar, and back returns to the same column', async ({ page }) => {
  await mockApi(page)
  await page.goto(`/pwa/projecten/${reportProjectId}`)
  await page.getByRole('button', { name: /^Wacht/ }).click()
  await page.getByRole('link', { name: /Offerte versturen/ }).click()

  await expect(page).toHaveURL(new RegExp(`/pwa/meldingen/${reportIds.waiting}$`))
  await expect(page.locator('.bubble.question')).toContainText('Welke variant heeft je voorkeur?')
  await expect(page.getByLabel('Antwoord')).toBeVisible()
  expect(await noSidewaysScroll(page)).toBe(true)
  expect(await findLayoutProblems(page)).toEqual([])
  const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
  expect(results.violations.map((violation) => `${violation.id}: ${violation.help}`)).toEqual([])

  await page.getByRole('button', { name: 'Terug' }).click()
  await expect(page.getByRole('button', { name: /^Wacht/ })).toHaveAttribute('aria-pressed', 'true')
})

test('without the Taken part a tap on a task still shows its text', async ({ page }) => {
  const state = await mockApi(page)
  state.pwaParts = ['start', 'projects']
  await page.goto(`/pwa/projecten/${reportProjectId}`)
  await page.getByRole('button', { name: /^Wacht/ }).click()
  await page.getByRole('button', { name: /Offerte versturen/ }).last().click()
  await expect(page.getByRole('dialog')).toBeVisible()
})
