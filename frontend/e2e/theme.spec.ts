import { mockApi } from './support/api-mock'
import { expect, test } from './support/test'

/** The switch between dark and light (ADR 0109): remembered on the device, shared by the dashboard and the app. */
test('light mode stays after a reload and also holds in the app', async ({ page, isMobile }) => {
  await mockApi(page)
  await page.goto('/')
  const html = page.locator('html')
  await expect(html).not.toHaveAttribute('data-theme')

  if (isMobile) await page.getByRole('button', { name: /^Menu/ }).click()
  await page.getByRole('button', { name: 'Lichte modus' }).click()
  await expect(html).toHaveAttribute('data-theme', 'light')
  await page.reload()
  await expect(html).toHaveAttribute('data-theme', 'light')

  await page.goto('/pwa/meer')
  await expect(html).toHaveAttribute('data-theme', 'light')
  await page.getByRole('group', { name: 'Weergave' }).getByRole('button', { name: 'Donker' }).click()
  await expect(html).not.toHaveAttribute('data-theme')

  await page.getByRole('button', { name: 'Account' }).click()
  await page.getByRole('button', { name: 'Lichte modus' }).click()
  await expect(html).toHaveAttribute('data-theme', 'light')
})
