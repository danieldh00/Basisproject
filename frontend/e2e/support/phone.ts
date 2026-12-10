import type { Locator, Page, TestInfo } from '@playwright/test'

/**
 * Helpers for flows that run at both widths. On a phone (ADR 0032) the main menu is folded behind a button,
 * the board shows one column at a time and an open panel replaces the list.
 */
export function isPhone(testInfo: TestInfo): boolean {
  return testInfo.project.name === 'mobile-375'
}

/** The main menu, unfolded first when it sits behind the "Menu" button. */
export async function mainMenu(page: Page): Promise<Locator> {
  const toggle = page.getByRole('button', { name: /^Menu/ })
  if ((await toggle.isVisible()) && (await toggle.getAttribute('aria-expanded')) === 'false') await toggle.click()
  return page.getByRole('navigation', { name: 'Hoofdmenu' })
}

/** Brings a board column into view: on a phone via the status buttons, on a wide screen it already is. */
export async function showColumn(page: Page, status: string): Promise<void> {
  // The picker is in the DOM at every width once the board has loaded (hidden by CSS on a wide screen); wait for that
  // first, so a board that is still loading is not mistaken for a wide screen.
  const picker = page.locator('[role="group"][aria-label="Kolom tonen"]')
  await picker.waitFor({ state: 'attached' })
  if (await picker.isVisible()) await picker.getByRole('button', { name: new RegExp(`^${status}`) }).click()
}

/** On a phone, closes the open panel so the list is visible again; on a wide screen the list is already there. */
export async function showList(page: Page, testInfo: TestInfo): Promise<void> {
  if (isPhone(testInfo)) await page.getByRole('link', { name: 'Paneel sluiten' }).click()
}
