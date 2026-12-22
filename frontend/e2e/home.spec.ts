import { expect, test } from '@playwright/test'

import { mockApi } from './support/api-mock'
import { mainMenu } from './support/phone'

/** Core flow: the start screen is a page of buttons, one per part of the dashboard, with a line of figures. */
test('shows a button with figures for every part', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(/^Goede(morgen|middag|navond), Eigenaar$/)
  await expect((await mainMenu(page)).getByRole('link', { name: 'Overzicht' })).toHaveAttribute('aria-current', 'page')

  // The mocked phone app has no recipes part, so the first request decides which buttons stay.
  const buttons = page.getByRole('navigation', { name: 'Onderdelen' }).getByRole('link')
  await expect(buttons).toHaveText([/Lijstjes\s*4 open items op 2 lijstjes/, /Takenbord\s*6 open taken, 1 wacht op jou/, /Projecten\s*2 actief/, /Ideeën\s*3 open ideeën/, /Status/, /Bronnen\s*1 gekoppeld/, /Instellingen/])
})

test('offers recipes and the wine cellar when the kitchen part is on', async ({ page }) => {
  const state = await mockApi(page)
  state.pwaParts.push('recipes')
  await page.goto('/')
  await expect(page.getByRole('link', { name: /Recepten/ })).toHaveAttribute('href', '/pwa/recepten')
  await expect(page.getByRole('link', { name: /Wijnkelder/ })).toHaveAttribute('href', '/pwa/wijn')
})

test('opens a part', async ({ page }) => {
  await mockApi(page)
  await page.goto('/')
  await page.getByRole('navigation', { name: 'Onderdelen' }).getByRole('link', { name: /Takenbord/ }).click()
  await expect(page).toHaveURL(/\/taken$/)
})
