import type { Page } from '@playwright/test'

/** Default API answers for screens; tests override single routes where they need another state. */
export async function mockApi(page: Page): Promise<void> {
  await page.route('**/api/status', (route) => route.fulfill({ json: { status: 'ok', version: '0.0.0-e2e' } }))
}
