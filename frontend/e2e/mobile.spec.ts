import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'

/** Phone layout (ADR 0032): folded main menu, panel as full screen, one board column at a time. */
test.describe('phone layout', () => {
  test.skip(({ viewport }) => (viewport?.width ?? 0) >= 720, 'phone only')

  test('folds the main menu behind a button that names the current screen', async ({ page }) => {
    await mockApi(page)
    await page.goto('/projecten')
    const menu = page.getByRole('navigation', { name: 'Hoofdmenu' })
    const toggle = page.getByRole('button', { name: 'Menu: Projecten' })
    await expect(menu).toBeHidden()
    await expect(toggle).toHaveAttribute('aria-expanded', 'false')

    await toggle.click()
    await expect(menu).toBeVisible()
    await menu.getByRole('link', { name: 'Ideeën' }).click()
    await expect(page).toHaveURL(/\/ideeen$/)
    await expect(menu).toBeHidden()
    await expect(page.getByRole('button', { name: 'Menu: Ideeën' })).toBeVisible()
  })

  test('shows the overview in one column and opens a project page', async ({ page }) => {
    await mockApi(page)
    await page.goto('/projecten')
    const rows = page.getByRole('list', { name: 'Projecten' })
    await expect(rows).toBeVisible()
    const width = await page.evaluate(() => document.documentElement.scrollWidth)
    expect(width).toBeLessThanOrEqual(375)
    await rows.getByRole('link', { name: /Dashboard-fundament/ }).click()
    await expect(page.getByRole('heading', { level: 1, name: 'Dashboard-fundament' })).toBeVisible()
  })

  test('opens the edit panel as a full screen and returns to the board', async ({ page }) => {
    await mockApi(page)
    await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001')
    const board = page.getByRole('region', { name: 'Takenbord' })
    await expect(board).toBeVisible()
    await page.getByRole('link', { name: 'Bewerken' }).click()

    await expect(page.getByRole('heading', { name: /bewerken$/ })).toBeVisible()
    await expect(board).toBeHidden()
    await expect(page.getByRole('link', { name: 'Bewerken' })).toBeHidden()

    await page.goBack()
    await expect(board).toBeVisible()
  })

  test('shows the report number and the close button of an opened report', async ({ page }) => {
    await mockApi(page)
    const project = '/projecten/0193a1c2-7d4e-7f00-8b00-000000000003'
    await page.goto(`${project}/melding/0193a1c2-7d4e-7f00-8c00-000000000001`)
    // The page-head rule for an open panel must not hide the panel's own heading (number) or close button.
    await expect(page.getByRole('heading', { level: 2, name: /^TAK-0012/ })).toBeVisible()
    await page.getByRole('link', { name: 'Melding sluiten' }).click()
    await expect(page).toHaveURL(new RegExp(`${project}$`))
  })

  test('shows one board column at a time, starting at Bezig when something is in progress', async ({ page }) => {
    await mockApi(page)
    await page.goto('/projecten/0193a1c2-7d4e-7f00-8b00-000000000001')
    const picker = page.getByRole('group', { name: 'Kolom tonen' })
    await expect(picker.getByRole('button', { name: /^Bezig/ })).toHaveAttribute('aria-pressed', 'true')
    await expect(page.getByRole('region', { name: /^Te doen/ })).toBeHidden()

    await picker.getByRole('button', { name: /^Te doen/ }).click()
    await expect(page.getByRole('region', { name: /^Te doen/ })).toBeVisible()
    await expect(page.getByRole('region', { name: /^Bezig/ })).toBeHidden()
  })
})
