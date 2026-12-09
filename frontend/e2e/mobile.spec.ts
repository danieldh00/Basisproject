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

  test('opens a project as a full screen and returns to the board', async ({ page }) => {
    await mockApi(page)
    await page.goto('/projecten')
    const board = page.getByRole('region', { name: /^Actief/ })
    await board.getByRole('link').first().click()

    await expect(page.getByRole('heading', { name: /bewerken$/ })).toBeVisible()
    await expect(board).toBeHidden()
    await expect(page.getByRole('link', { name: 'Nieuw project' })).toBeHidden()
    await expect(page.getByRole('heading', { level: 1, name: 'Mijn projecten' })).toBeVisible()

    await page.goBack()
    await expect(board).toBeVisible()
    await expect(page.getByRole('link', { name: 'Nieuw project' })).toBeVisible()
  })

  test('shows one board column at a time, starting at Actief', async ({ page }) => {
    await mockApi(page)
    await page.goto('/projecten')
    const picker = page.getByRole('group', { name: 'Kolom tonen' })
    await expect(picker.getByRole('button', { name: /^Actief/ })).toHaveAttribute('aria-pressed', 'true')
    await expect(page.getByRole('region', { name: /^Gepland/ })).toBeHidden()

    await picker.getByRole('button', { name: /^Gepland/ }).click()
    await expect(page.getByRole('region', { name: /^Gepland/ })).toBeVisible()
    await expect(page.getByRole('region', { name: /^Actief/ })).toBeHidden()
  })
})
