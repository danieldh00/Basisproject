import AxeBuilder from '@axe-core/playwright'
import type { Page } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { mockKitchen, RECIPE, WINE } from './support/kitchen-mock'
import { findLayoutProblems } from './support/layout'
import { reportIds, reportProjectId } from './support/reports-mock'
import { expect, test } from './support/test'
import { useLight } from './support/theme'

/** The app on an iPad of 12.9 inch, upright and on its side, and beside another app (ADR 0105). */
const LIST = '0193a1c2-7d4e-7f00-9000-000000000001'
const screens = [
  '/pwa/',
  '/pwa/projecten',
  `/pwa/projecten/${reportProjectId}`,
  '/pwa/status',
  '/pwa/meldingen',
  `/pwa/meldingen/${reportIds.waiting}`,
  '/pwa/vastleggen',
  '/pwa/recepten',
  '/pwa/recepten/nieuw',
  '/pwa/recepten/le_creuset',
  `/pwa/recepten/${RECIPE}`,
  `/pwa/recepten/${RECIPE}/koken?n=1500`,
  '/pwa/wijn',
  '/pwa/wijn/nieuw',
  '/pwa/wijn/quiz',
  '/pwa/wijn/smaak',
  `/pwa/wijn/${WINE}`,
  '/pwa/lijstjes',
  `/pwa/lijstjes/${LIST}`,
  `/pwa/lijstjes/${LIST}/instellingen`,
  '/pwa/meer',
]
const sizes = { upright: { width: 1024, height: 1366 }, 'on its side': { width: 1366, height: 1024 } }

test.use({ hasTouch: true })
test.skip(({ isMobile }) => isMobile, 'sets its own sizes, once is enough')

async function open(page: Page, path: string): Promise<void> {
  const state = await mockApi(page)
  state.pwaParts = ['start', 'projects', 'reports', 'capture', 'recipes', 'lists', 'push']
  await mockKitchen(page)
  await page.goto(path)
  await page.waitForLoadState('networkidle')
}

for (const [name, viewport] of Object.entries(sizes)) {
  test.describe(name, () => {
    test.use({ viewport })

    for (const path of screens) {
      // Dark upright and light on its side: both modes are checked without a double run.
      test(`layout and accessibility of ${path}`, async ({ page }) => {
        if (name === 'on its side') await useLight(page)
        await open(page, path)
        await expect(page.locator('.form-error')).toHaveCount(0)
        expect(await findLayoutProblems(page)).toEqual([])
        const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()
        expect(results.violations.map((violation) => `${violation.id}: ${violation.help}`)).toEqual([])
      })
    }

    test('keeps the list beside the opened item, and back leaves the item', async ({ page }) => {
      await open(page, '/pwa/wijn')
      await page.getByRole('link', { name: /Heuvelrood/ }).click()
      const list = page.getByRole('complementary', { name: 'Overzicht' })
      await expect(page.getByRole('heading', { level: 1, name: /Heuvelrood/ })).toBeVisible()
      await list.getByRole('link', { name: /Kustwit/ }).click()
      await expect(page.getByRole('heading', { level: 1, name: /Kustwit/ })).toBeVisible()
      await expect(list.locator('.router-link-active')).toHaveText(/Kustwit/)
      await page.getByRole('button', { name: 'Terug' }).click()
      await expect(page).toHaveURL(/\/pwa\/wijn$/)
      await expect(list).toHaveCount(0)
    })

    test('shows the step and what it needs side by side while cooking', async ({ page }) => {
      await open(page, `/pwa/recepten/${RECIPE}/koken`)
      const step = await page.getByText('Bak het vlees in porties').boundingBox()
      const needed = await page.getByRole('region', { name: 'Nodig voor deze stap' }).boundingBox()
      expect(step && needed && step.x + step.width <= needed.x).toBe(true)
      // Everything of the step fits without scrolling.
      expect(await page.locator('.app-scroll').evaluate((element) => element.scrollHeight <= element.clientHeight)).toBe(true)
    })

    test('has the menu on the left and every status of the board in view', async ({ page }) => {
      await open(page, `/pwa/projecten/${reportProjectId}`)
      const menu = await page.getByRole('navigation', { name: 'Hoofdmenu' }).boundingBox()
      expect(menu).toMatchObject({ x: 0, y: 0, height: viewport.height })
      await expect(page.locator('.board .column')).toHaveCount(4)
      const created = page.waitForRequest((request) => request.method() === 'POST' && request.url().endsWith(`/api/projects/${reportProjectId}/tasks`))
      await page.getByLabel('Nieuwe taak').fill('Kabel bestellen')
      await page.getByRole('button', { name: 'Toevoegen' }).click()
      expect((await created).postDataJSON()).toMatchObject({ title: 'Kabel bestellen', status: 'todo' })
    })
  })
}

test.describe('beside another app', () => {
  test.use({ viewport: { width: 678, height: 1024 } })

  test('uses the phone layout', async ({ page }) => {
    await open(page, `/pwa/meldingen/${reportIds.waiting}`)
    await expect(page.getByRole('complementary', { name: 'Overzicht' })).toHaveCount(0)
    const menu = await page.getByRole('navigation', { name: 'Hoofdmenu' }).boundingBox()
    expect(menu?.y).toBeGreaterThan(900)
    expect(await findLayoutProblems(page)).toEqual([])
  })
})
