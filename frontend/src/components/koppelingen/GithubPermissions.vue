<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue'

import { fetchGithubApp, refreshGithubPermissions, type GithubAppStatus } from '@/api/github'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Missing read permissions of the GitHub App (ADR 0022). GitHub only lets the owner add them, in two clicks on
 * GitHub: add them in the app's settings, then accept them on the installation. "Opnieuw controleren" asks the
 * queue for a fresh token, which records what the installation may do now.
 */
const props = defineProps<{ installation: NonNullable<GithubAppStatus['installation']> }>()
const emit = defineEmits<{ changed: [status: GithubAppStatus] }>()

const POLL_MS = 2000
const POLL_TRIES = 15

const check = useSubmit()
const stillMissing = ref(false)
/** The queue did not record a new check in time (job failed or still waiting): nothing is known about GitHub. */
const noAnswer = ref(false)
const missing = computed(() => props.installation.missing_permissions)

let unmounted = false
onUnmounted(() => {
  unmounted = true
})
/** A function, so the check is re-read after every await. */
const gone = (): boolean => unmounted

/** Queues the check, then follows the status until the queue recorded the permissions (about 30 s at most). */
async function recheck(): Promise<void> {
  stillMissing.value = false
  noAnswer.value = false
  const before = props.installation.permissions_checked_at
  await check.attempt(async () => {
    await refreshGithubPermissions()
    for (let i = 0; i < POLL_TRIES; i++) {
      await new Promise((resolve) => setTimeout(resolve, POLL_MS))
      if (gone()) return
      const status = await fetchGithubApp()
      const checkedAt = status.installation?.permissions_checked_at ?? null
      if (checkedAt !== before) {
        emit('changed', status)
        stillMissing.value = (status.installation?.missing_permissions.length ?? 0) > 0
        return
      }
    }
    noAnswer.value = true
  })
}
</script>

<template>
  <div
    v-if="missing.length > 0 || installation.permissions_checked_at === null"
    class="permissions"
    role="status"
  >
    <p v-if="missing.length === 0">
      De rechten van de GitHub App zijn nog niet gecontroleerd. Klik hieronder op "Opnieuw controleren" om te zien of er
      rechten ontbreken.
    </p>
    <p v-else>
      <strong>De GitHub App mist leesrechten</strong> voor {{ missing.map((permission) => permission.purpose).join(', ') }}.
      Zonder die rechten toont het dashboard die onderdelen niet.
    </p>
    <ol v-if="missing.length > 0">
      <li>
        <a
          :href="installation.permissions_url"
          target="_blank"
          rel="noopener noreferrer"
        >Rechten toevoegen op GitHub</a>: zet bij <em>Repository permissions</em>
        {{ missing.map((permission) => permission.name.replace('_', ' ')).join(', ') }} op <em>Read-only</em> en sla op.
      </li>
      <li>
        <a
          v-if="installation.url !== null"
          :href="installation.url"
          target="_blank"
          rel="noopener noreferrer"
        >Accepteren bij de installatie</a><span v-else>Accepteer de nieuwe rechten bij de installatie op GitHub</span>.
      </li>
      <li>Klik hieronder op "Opnieuw controleren".</li>
    </ol>
    <p
      v-if="stillMissing && !check.busy.value"
      class="hint"
    >
      GitHub geeft deze rechten nog niet. Controleer of je ze bij de installatie hebt geaccepteerd.
    </p>
    <p
      v-if="noAnswer && !check.busy.value"
      class="hint"
    >
      Nog geen nieuwe controle ontvangen. Probeer het over een minuut opnieuw.
    </p>
    <p
      v-if="check.error.value"
      class="form-error"
      role="alert"
    >
      {{ check.error.value }}
    </p>
    <button
      type="button"
      class="btn btn-secondary"
      :disabled="check.busy.value"
      @click="recheck"
    >
      {{ check.busy.value ? 'Bezig met controleren…' : 'Opnieuw controleren' }}
    </button>
  </div>
</template>

<style scoped>
.permissions {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--color-bg);
}

p,
ol {
  margin: 0;
}

ol {
  padding-left: 20px;
}
</style>
