import { mockApi } from './support/api-mock'
import { reportIds } from './support/reports-mock'
import { expect, test } from './support/test'

/** Tagging with @name in a comment (ADR 0088), on the desktop and in the phone app. */
for (const [name, path, label] of [
  ['dashboard', `/taken/${reportIds.other}`, 'Reageren'],
  ['app', `/pwa/meldingen/${reportIds.other}`, 'Antwoord'],
] as const) {
  test(`typing @ offers the people of the project (${name})`, async ({ page }) => {
    await mockApi(page)
    await page.goto(path)
    await expect(page.locator('.tagged')).toHaveText('@Compagnon')
    // Markdown in a comment is shown, not its marks (ADR 0042).
    await expect(page.locator('strong', { hasText: /^Vraag$/ })).toBeVisible()
    await expect(page.getByText('**')).toHaveCount(0)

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

/** The security policy has to allow the example, which is a picture that exists only in this browser. */
test('shows the screenshot that is about to be added', async ({ page }) => {
  await mockApi(page)
  await page.goto(`/taken/${reportIds.other}`)
  await page.getByText('Schermafbeelding toevoegen').first().click()
  const pixel = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
  await page.locator('#add-shot-file').setInputFiles({ name: 'scherm.png', mimeType: 'image/png', buffer: Buffer.from(pixel, 'base64') })
  const example = page.getByAltText('Voorbeeld van de gekozen schermafbeelding')
  await expect(example).toBeVisible()
  await expect.poll(() => example.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBe(1)
})
