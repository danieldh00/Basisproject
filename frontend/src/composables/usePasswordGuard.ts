import { ref, type Ref } from 'vue'

import { ApiError } from '@/api/errors'

import type { useSubmit } from './useSubmit'

/** Runs an action that needs a recent password: on 423 it asks for the password and repeats the action afterwards. */
export function usePasswordGuard(action: ReturnType<typeof useSubmit>): { asking: Ref<boolean>; guarded: (run: () => Promise<void>) => Promise<void>; confirmed: () => Promise<void> } {
  const asking = ref(false)
  let afterwards: (() => Promise<void>) | null = null

  async function guarded(run: () => Promise<void>): Promise<void> {
    const state = { expired: false }
    await action.run(async () => {
      try {
        await run()
      } catch (e) {
        if (!(e instanceof ApiError && e.status === 423)) throw e
        state.expired = true
      }
    })
    if (state.expired) {
      afterwards = () => guarded(run)
      asking.value = true
    }
  }

  async function confirmed(): Promise<void> {
    asking.value = false
    const repeat = afterwards
    afterwards = null
    if (repeat) await repeat()
  }

  return { asking, guarded, confirmed }
}
