/** Lets the page draw and listen again. Long work that is done in pieces waits for this in between. */
export const breath = (): Promise<void> => new Promise((resolve) => setTimeout(resolve))

/** Only waits when the work since the last time took longer than `most` milliseconds. */
export function pauses(most = 6): () => Promise<void> {
  let since = performance.now()
  return async () => {
    if (performance.now() - since < most) return
    await breath()
    since = performance.now()
  }
}
