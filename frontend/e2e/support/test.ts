import { test as base } from '@playwright/test'

export { expect } from '@playwright/test'

/**
 * `vite preview` sends the security policy of production. A page that breaks it still works in part, so a test would pass
 * while a picture or a colour is missing for real; here every violation fails the test.
 */
export const test = base.extend<{ policy: undefined }>({
  policy: [
    async ({ page }, use) => {
      const refused: string[] = []
      page.on('console', (message) => {
        if (message.type() === 'error' && /content security policy/i.test(message.text())) refused.push(message.text())
      })
      await use(undefined)
      base.expect(refused, 'refused by the security policy').toEqual([])
    },
    { auto: true },
  ],
})
