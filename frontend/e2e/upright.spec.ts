import type { Page } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { isPhone } from './support/phone'
import { expect, test } from './support/test'

const LIST = '/pwa/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001'

/** Tilts the phone: landscape viewport plus the angle the browser reports. */
async function tilt(page: Page, angle: 0 | 90 | -90): Promise<void> {
  await page.evaluate((value) => { Object.defineProperty(window, 'orientation', { value, configurable: true }) }, angle)
  await page.setViewportSize(angle === 0 ? { width: 375, height: 812 } : { width: 812, height: 375 })
  await page.evaluate(() => window.dispatchEvent(new Event('orientationchange')))
}

const box = (page: Page, selector: string) => page.locator(selector).evaluate((element) => {
  const { x, y, width, height } = element.getBoundingClientRect()
  return [x, y, width, height].map(Math.round)
})

test.beforeEach(async ({ page }, testInfo) => {
  test.skip(!isPhone(testInfo), 'only a phone is tilted')
  const state = await mockApi(page)
  state.pwaParts = [...state.pwaParts, 'lists']
})

test('Lijstjes stays upright when the phone is tilted, and still works', async ({ page }) => {
  await page.goto(LIST)
  await expect(page.getByLabel('Nieuw item')).toBeVisible()

  // Top of the phone to the left: the header runs along the left side of the landscape viewport.
  await tilt(page, 90)
  await expect.poll(() => box(page, '#app')).toEqual([0, 0, 812, 375])
  const left = await box(page, '#app > header.head')
  expect(left[0]).toBe(0)
  expect(left[3]).toBe(375)

  await page.getByLabel('Nieuw item').fill('Koffie')
  await page.getByLabel('Nieuw item').press('Enter')
  await page.getByRole('button', { name: 'Koffie afvinken' }).click()
  await expect(page.getByRole('region', { name: 'Afgevinkt' })).toContainText('Koffie')

  // Top to the right: the header runs along the right side.
  await tilt(page, -90)
  await expect.poll(async () => { const [x = 0, , width = 0] = await box(page, '#app > header.head'); return x + width }).toBe(812)
  expect((await box(page, '#app > header.head'))[3]).toBe(375)

  await tilt(page, 0)
  await expect.poll(() => box(page, '#app')).toEqual([0, 0, 375, 812])
})

test('other screens keep turning along with the phone', async ({ page }) => {
  await page.goto('/pwa/projecten')
  await expect(page.locator('#app > header.head')).toBeVisible()
  await tilt(page, 90)
  await expect.poll(async () => (await box(page, '#app > header.head'))[2]).toBe(812)
})
