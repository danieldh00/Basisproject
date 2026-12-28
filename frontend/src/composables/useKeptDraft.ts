import { onBeforeUnmount, readonly, ref, type DeepReadonly, type Ref } from 'vue'
import { z } from 'zod'

import { session } from '@/session'

const PREFIX = 'kept-draft:'

/**
 * Typed text that an expired session takes off the screen: it waits in this tab until the same person has signed in again.
 * Only then; leaving a form on purpose still throws the text away. Returns whether earlier text was put back.
 *
 * @param name  which form, read again when it closes (a reply box can move to another report)
 * @param form.read  what to keep, or null when nothing was typed
 */
export function useKeptDraft<T>(name: () => string, schema: z.ZodType<T>, form: { read: () => T | null; write: (kept: T) => void }): DeepReadonly<Ref<boolean>> {
  const restored = ref(false)
  const userId = session.user?.id
  if (userId === undefined) return readonly(restored)
  const key = (): string => `${PREFIX}${userId}:${name()}`

  const kept = take(key(), schema)
  if (kept !== null) {
    form.write(kept)
    restored.value = true
  }
  onBeforeUnmount(() => {
    const draft = session.expired ? form.read() : null
    if (draft === null) return
    try {
      sessionStorage.setItem(key(), JSON.stringify(draft))
    } catch {
      // Storage full or switched off: the text is lost, as it was before.
    }
  })
  return readonly(restored)
}

/** The same for a form that is one text box. */
export function useKeptText(name: () => string, text: Ref<string>): DeepReadonly<Ref<boolean>> {
  return useKeptDraft(name, z.string(), {
    read: () => (text.value.trim() === '' ? null : text.value),
    write: (kept) => { text.value = kept },
  })
}

/** At sign-out everything goes; when somebody signs in, what another person left in this tab. */
export function forgetKeptDrafts(exceptUserId?: string): void {
  try {
    for (const key of Object.keys(sessionStorage)) {
      if (key.startsWith(PREFIX) && (exceptUserId === undefined || !key.startsWith(`${PREFIX}${exceptUserId}:`))) sessionStorage.removeItem(key)
    }
  } catch {
    // No storage, so nothing was kept.
  }
}

/** Reads a draft once: what is on the screen again does not stay in the storage. */
function take<T>(key: string, schema: z.ZodType<T>): T | null {
  try {
    const stored = sessionStorage.getItem(key)
    if (stored === null) return null
    sessionStorage.removeItem(key)
    const parsed = schema.safeParse(JSON.parse(stored))
    return parsed.success ? parsed.data : null
  } catch {
    return null
  }
}
