<script setup lang="ts">
import { onUnmounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchProject, githubSyncErrorLabels, startGithubSync, type Project } from '@/api/projects'
import { formatDateTime } from '@/format'

/**
 * Linked repository, last sync and its error, and "Nu synchroniseren" (P1d, ADR 0017).
 * The queue runs the sync, so after starting one this reloads the project until its last attempt changes
 * (set by every run, also a failed one) and then emits `synced`. Stops after about 30 seconds; the scheduler
 * syncs every 5 minutes anyway.
 */
const props = defineProps<{ project: Project & { github_repo: string } }>()
const emit = defineEmits<{ synced: [] }>()

const POLL_MS = 2000
const POLL_TRIES = 15
const syncing = ref(false)
const message = ref<string | null>(null)

/** Stops a running poll when the panel closes or switches project. */
let unmounted = false
onUnmounted(() => {
  unmounted = true
})
/** A function, so the check is re-read after every await (a plain flag would look constant to the type checker). */
const gone = (): boolean => unmounted

async function onSync(): Promise<void> {
  if (syncing.value) return
  syncing.value = true
  message.value = null
  const before = props.project
  try {
    await startGithubSync(before.id)
    for (let i = 0; i < POLL_TRIES; i++) {
      await new Promise((resolve) => setTimeout(resolve, POLL_MS))
      if (gone()) return
      const now = await fetchProject(before.id)
      if (gone()) return
      if (now.github_sync_attempted_at !== before.github_sync_attempted_at) {
        emit('synced')
        return
      }
    }
    message.value = 'De synchronisatie loopt nog. De lijst werkt zichzelf bij binnen 5 minuten.'
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    message.value = `Synchroniseren mislukt: ${e.userMessage}`
  } finally {
    syncing.value = false
  }
}
</script>

<template>
  <div class="github">
    <p class="hint">
      GitHub: <a
        :href="`https://github.com/${project.github_repo}/issues`"
        target="_blank"
        rel="noopener noreferrer"
      >{{ project.github_repo }}</a>
      <template v-if="project.github_synced_at">
        · bijgewerkt {{ formatDateTime(project.github_synced_at) }}
      </template>
      <template v-else-if="!project.github_sync_error">
        · nog niet gesynchroniseerd
      </template>
    </p>
    <p
      v-if="project.github_sync_error"
      class="form-error"
    >
      {{ githubSyncErrorLabels[project.github_sync_error] }}
    </p>
    <p
      v-if="message"
      class="form-error"
      role="alert"
    >
      {{ message }}
    </p>
    <button
      type="button"
      class="btn-link"
      :disabled="syncing"
      @click="onSync"
    >
      {{ syncing ? 'Bezig met synchroniseren…' : 'Nu synchroniseren' }}
    </button>
  </div>
</template>

<style scoped>
.github {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0 12px;
}

.github a {
  color: inherit;
}
</style>
