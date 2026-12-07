/**
 * Leaving the SPA for another site (such as GitHub) in one place, so tests can replace it.
 */
export const leave = {
  to(url: string): void {
    window.location.assign(url)
  },
}
