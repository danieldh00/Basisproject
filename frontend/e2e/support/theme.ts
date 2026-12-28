import type { Page } from '@playwright/test'

/** Opens the page in the light mode (ADR 0109), as when the user switched on this device before. */
export async function useLight(page: Page): Promise<void> {
  await page.addInitScript(() => {
    localStorage.setItem('theme', 'light')
  })
}
