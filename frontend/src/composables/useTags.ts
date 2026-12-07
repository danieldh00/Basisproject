import { ref } from 'vue'

import { ApiError } from '@/api/errors'
import { listTags, type TagUsage } from '@/api/tags'

/**
 * The known tags, shared by every screen (suggestions in the tag input, the tag filter, tag management).
 * Loaded once and refreshed after a save that may have made or changed a tag. A failed load leaves the list
 * as it was and sets `error`; the tag input only loses its suggestions, and the next screen tries again.
 */
const tags = ref<TagUsage[]>([])
const loaded = ref(false)
const error = ref<string | null>(null)
let loading: Promise<void> | null = null

export function useTags() {
  function refresh(): Promise<void> {
    loading = listTags()
      .then((list) => {
        tags.value = list
        loaded.value = true
        error.value = null
      })
      .catch((e: unknown) => {
        error.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
        // Let the next screen that needs the tags try again.
        loading = null
      })
    return loading
  }
  if (loading === null) void refresh()
  return { tags, loaded, error, refresh }
}

/** For tests: forget the loaded list. */
export function resetTagsForTest(): void {
  tags.value = []
  loaded.value = false
  error.value = null
  loading = null
}
