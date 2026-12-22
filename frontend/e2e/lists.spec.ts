import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { isPhone } from './support/phone'

/** Core flow: Lijstjes on the desktop (ADR 0075), from the start screen to adding and ticking off an item. */
test('opens the lists from the start screen, adds an item and ticks it off', async ({ page }, testInfo) => {
  await mockApi(page)
  await page.goto('/')
  await page.getByRole('navigation', { name: 'Onderdelen' }).getByRole('link', { name: /Lijstjes/ }).click()
  // A wide screen opens the first list by itself; a phone starts with the overview.
  if (isPhone(testInfo)) await page.getByRole('link', { name: /Boodschappen/ }).click()
  await expect(page.getByRole('heading', { level: 2, name: /Boodschappen/ })).toBeVisible()
  await expect(page.getByRole('region', { name: 'Slager' })).toContainText('Kipfilet (600 g)')

  await page.getByLabel('Nieuw item').fill('Koffie')
  await page.getByLabel('Nieuw item').press('Enter')
  await expect(page.getByRole('link', { name: 'Koffie' })).toBeVisible()
  await expect(page.getByLabel('Nieuw item')).toBeFocused()

  const sent = page.waitForRequest((request) => request.url().endsWith('/api/lists/sync') && (request.postData() ?? '').includes('"done"'))
  await page.getByRole('button', { name: 'Koffie afvinken' }).click()
  await expect(page.getByRole('region', { name: 'Afgevinkt' })).toContainText('Koffie')
  // The part switches of the phone app must not close the desktop screen.
  expect((await sent).headers()['x-pwa-part']).toBeUndefined()
})

test('edits an item and returns to the list', async ({ page }) => {
  await mockApi(page)
  await page.goto('/lijstjes/0193a1c2-7d4e-7f00-9000-000000000001')
  await page.getByRole('link', { name: /Melk/ }).click()
  await page.getByLabel('Tekst').fill('Karnemelk')
  await page.getByRole('button', { name: 'Opslaan' }).click()
  await expect(page.getByRole('link', { name: /Karnemelk/ })).toBeVisible()
})
