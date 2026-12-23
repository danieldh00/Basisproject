import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { reportIds } from './support/reports-mock'

/** Tagging with @name in a comment (ADR 0088), on the desktop and in the phone app. */
for (const [name, path, label] of [
  ['dashboard', `/taken/${reportIds.other}`, 'Reageren'],
  ['app', `/pwa/meldingen/${reportIds.other}`, 'Antwoord'],
] as const) {
  test(`typing @ offers the people of the project (${name})`, async ({ page }) => {
    await mockApi(page)
    await page.goto(path)
    await expect(page.locator('.tagged')).toHaveText('@Compagnon')

    const box = page.getByRole('textbox', { name: label })
    await box.click()
    await box.pressSequentially('Kijk @co')
    const option = page.getByRole('option', { name: 'Compagnon' })
    await expect(option).toBeInViewport({ ratio: 1 })
    await expect(page.getByRole('option')).toHaveCount(1)
    await option.click()
    await expect(box).toHaveValue('Kijk @Compagnon ')
    await expect(box).toBeFocused()
  })
}
