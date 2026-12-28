<script setup lang="ts">
import { onBeforeUnmount, reactive, ref, watch } from 'vue'

import { isPasswordConfirmed } from '@/api/auth'
import { ApiError } from '@/api/errors'
import {
  deleteSourceCredentials,
  fetchSource,
  setSourceCredentials,
  sourceErrorLabel,
  startSourceSync,
  type ExternalSource,
} from '@/api/externalSources'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * "Toegang" in the side panel of a source (ADR 0020): set, replace or remove its token and test the connection.
 * The token never comes back from the server; the panel only shows when it was set and its last four characters.
 * Changes need a recent password confirmation, asked here when the server has none.
 */
const props = defineProps<{ source: ExternalSource }>()
const emit = defineEmits<{ saved: [source: ExternalSource] }>()

const form = reactive({ token: '', access_client_id: '', access_client_secret: '' })
const editing = ref(false)
const confirmRemove = ref(false)
const askPassword = ref(false)
const notice = ref<string | null>(null)
const testResult = ref<{ ok: boolean; text: string } | null>(null)
const saving = useSubmit()
const removing = useSubmit()
const testing = useSubmit()
let afterConfirm: (() => Promise<void>) | null = null
let pollTimer: ReturnType<typeof setTimeout> | null = null
// Each follow-up gets a number; stopping bumps it and wakes the waiting loop so it ends instead of hanging.
let pollRun = 0
let wakePoll: (() => void) | null = null

/** How long the panel waits for the queued sync before it says the result will follow. */
const POLL_INTERVAL_MS = 1500
const POLL_ATTEMPTS = 20

/** Closes the form and forgets anything typed, so a half-entered secret does not linger. */
function cancelEdit(): void {
  form.token = ''
  form.access_client_id = ''
  form.access_client_secret = ''
  editing.value = false
}

function reset(): void {
  form.token = ''
  form.access_client_id = ''
  form.access_client_secret = ''
  editing.value = !props.source.credentials.stored
  confirmRemove.value = false
  askPassword.value = false
  notice.value = null
  testResult.value = null
  stopPolling()
}

watch(() => props.source.id, reset, { immediate: true })
// The form is open exactly when no token is stored; follows saves and deletes once the parent passes the new source.
watch(() => props.source.credentials.stored, (stored) => {
  editing.value = !stored
})
onBeforeUnmount(stopPolling)

/** Runs `action` now when the password was confirmed recently, otherwise after the password step. */
async function withConfirmedPassword(submit: ReturnType<typeof useSubmit>, action: () => Promise<void>): Promise<void> {
  const status = { confirmed: false }
  const ok = await submit.run(async () => {
    status.confirmed = await isPasswordConfirmed()
  })
  if (!ok) return
  if (status.confirmed) {
    await action()
  } else {
    afterConfirm = action
    askPassword.value = true
  }
}

async function onPasswordConfirmed(): Promise<void> {
  askPassword.value = false
  const action = afterConfirm
  afterConfirm = null
  if (action) await action()
}

function onPasswordCancel(): void {
  askPassword.value = false
  afterConfirm = null
}

/** A 423 means the confirmation expired between the check and the change: ask again and retry once. */
function needsPassword(error: unknown): boolean {
  return error instanceof ApiError && error.status === 423
}

async function save(): Promise<void> {
  const sourceId = props.source.id
  // The run queued by the save may already be done in its answer: compare with the state from before.
  const attemptedBefore = props.source.sync_attempted_at
  const input = {
    token: form.token.trim(),
    access_client_id: form.access_client_id.trim() || null,
    access_client_secret: form.access_client_secret.trim() || null,
  }
  const outcome = { expired: false }
  const saved = await saving.attempt(async () => {
    try {
      return await setSourceCredentials(sourceId, input)
    } catch (e) {
      if (!needsPassword(e)) throw e
      outcome.expired = true
      return null
    }
  })
  if (outcome.expired) {
    afterConfirm = save
    askPassword.value = true
    return
  }
  if (saved === null) return
  reset()
  editing.value = !saved.credentials.stored
  emit('saved', saved)
  if (!saved.enabled) {
    notice.value = 'Token opgeslagen. De bron staat uit, dus er wordt niet gesynchroniseerd.'
    return
  }
  notice.value = 'Token opgeslagen. De verbinding wordt getest…'
  await followSync(saved, attemptedBefore)
}

async function remove(): Promise<void> {
  const sourceId = props.source.id
  const outcome = { expired: false }
  const saved = await removing.attempt(async () => {
    try {
      return await deleteSourceCredentials(sourceId)
    } catch (e) {
      if (!needsPassword(e)) throw e
      outcome.expired = true
      return null
    }
  })
  if (outcome.expired) {
    afterConfirm = remove
    askPassword.value = true
    return
  }
  if (saved === null) return
  reset()
  editing.value = !saved.credentials.stored
  emit('saved', saved)
  notice.value = 'Token verwijderd.'
}

async function onSubmit(): Promise<void> {
  await withConfirmedPassword(saving, save)
}

async function onRemove(): Promise<void> {
  await withConfirmedPassword(removing, remove)
}

async function onTest(): Promise<void> {
  testResult.value = null
  const attemptedBefore = props.source.sync_attempted_at
  const started = await testing.attempt(() => startSourceSync(props.source.id))
  if (started !== null) await followSync(started, attemptedBefore)
}

function stopPolling(): void {
  pollRun++
  if (pollTimer !== null) clearTimeout(pollTimer)
  pollTimer = null
  const wake = wakePoll
  wakePoll = null
  wake?.()
}

/** Whether `current` shows a sync run newer than `attemptedBefore`; then the outcome is shown. */
function showOutcome(current: ExternalSource, attemptedBefore: string | null): boolean {
  if (current.sync_attempted_at === null || current.sync_attempted_at === attemptedBefore) return false
  emit('saved', current)
  notice.value = null
  testResult.value = current.sync_error === null
    ? { ok: true, text: `Verbinding werkt${current.app_name ? ` (${current.app_name} ${current.app_version ?? ''})`.trimEnd() : ''}.` }
    : { ok: false, text: sourceErrorLabel(current.sync_error) ?? 'De verbinding werkt niet.' }
  return true
}

/** Reloads the source until its sync_attempted_at moves past `attemptedBefore`, then shows the outcome. */
async function followSync(latest: ExternalSource, attemptedBefore: string | null): Promise<void> {
  stopPolling()
  testResult.value = { ok: true, text: 'Verbinding testen…' }
  if (showOutcome(latest, attemptedBefore)) return
  const sourceId = latest.id
  const run = pollRun
  for (let attempt = 0; attempt < POLL_ATTEMPTS; attempt++) {
    await new Promise<void>((resolve) => {
      wakePoll = resolve
      pollTimer = setTimeout(resolve, POLL_INTERVAL_MS)
    })
    wakePoll = null
    if (run !== pollRun || props.source.id !== sourceId) return
    try {
      if (showOutcome(await fetchSource(sourceId), attemptedBefore)) return
    } catch {
      // A failed reload is retried on the next round.
    }
  }
  notice.value = null
  testResult.value = { ok: true, text: 'De test staat in de wachtrij; de uitkomst verschijnt straks bij de bron.' }
}
</script>

<template>
  <section
    class="section"
    aria-labelledby="bron-toegang"
  >
    <h3 id="bron-toegang">
      Toegang
    </h3>
    <p class="hint">
      <template v-if="source.credentials.stored">
        Token ingesteld op {{ formatDateTime(source.credentials.updated_at ?? '') }}, eindigt op …{{ source.credentials.hint }}<template v-if="source.credentials.access">
          · met Cloudflare Access-servicetoken
        </template>
      </template>
      <template v-else>
        Nog geen token in het dashboard<template v-if="source.secret_ref">
          (het geheim-bestand "{{ source.secret_ref }}" op de server werkt als terugval)
        </template>.
      </template>
    </p>

    <PasswordConfirm
      v-if="askPassword"
      @confirmed="onPasswordConfirmed"
      @cancel="onPasswordCancel"
    />

    <form
      v-else-if="editing"
      class="access-form"
      novalidate
      @submit.prevent="onSubmit"
    >
      <div class="form">
        <label for="bron-token">Token van de bron</label>
        <input
          id="bron-token"
          v-model="form.token"
          class="input"
          type="password"
          required
          maxlength="2000"
          autocomplete="off"
          spellcheck="false"
          :aria-invalid="saving.fieldError('token') ? 'true' : undefined"
          aria-describedby="bron-token-hint bron-token-error"
        >
        <p
          id="bron-token-hint"
          class="hint"
        >
          Het schrijftoken van de admin-API van de app. Wordt versleuteld bewaard en is daarna niet meer te zien.
        </p>
        <p
          id="bron-token-error"
          class="field-error"
        >
          {{ saving.fieldError('token') }}
        </p>
      </div>
      <details class="access">
        <summary>Cloudflare Access (optioneel)</summary>
        <div class="form">
          <label for="bron-access-id">Client-id</label>
          <input
            id="bron-access-id"
            v-model="form.access_client_id"
            class="input"
            type="text"
            maxlength="200"
            autocomplete="off"
            spellcheck="false"
            :aria-invalid="saving.fieldError('access_client_id') ? 'true' : undefined"
            aria-describedby="bron-access-id-error"
          >
          <p
            id="bron-access-id-error"
            class="field-error"
          >
            {{ saving.fieldError('access_client_id') }}
          </p>
        </div>
        <div class="form">
          <label for="bron-access-secret">Client-secret</label>
          <input
            id="bron-access-secret"
            v-model="form.access_client_secret"
            class="input"
            type="password"
            maxlength="500"
            autocomplete="off"
            :aria-invalid="saving.fieldError('access_client_secret') ? 'true' : undefined"
            aria-describedby="bron-access-secret-hint bron-access-secret-error"
          >
          <p
            id="bron-access-secret-hint"
            class="hint"
          >
            Alleen als de app achter Cloudflare Access staat: een service token uit Zero Trust. Beide velden of geen.
          </p>
          <p
            id="bron-access-secret-error"
            class="field-error"
          >
            {{ saving.fieldError('access_client_secret') }}
          </p>
        </div>
      </details>
      <p
        v-if="saving.error.value"
        class="form-error"
        role="alert"
      >
        {{ saving.error.value }}
      </p>
      <div class="buttons">
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="saving.busy.value"
        >
          Token opslaan
        </button>
        <button
          v-if="source.credentials.stored"
          type="button"
          class="btn btn-secondary"
          @click="cancelEdit"
        >
          Annuleren
        </button>
      </div>
    </form>

    <template v-else>
      <div
        v-if="!confirmRemove"
        class="buttons"
      >
        <button
          type="button"
          class="btn btn-secondary"
          @click="editing = true"
        >
          Vervangen
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          @click="confirmRemove = true"
        >
          Verwijderen
        </button>
      </div>
      <div
        v-else
        class="confirm"
      >
        <span>Het token verdwijnt uit het dashboard. Zonder geheim-bestand op de server stopt de synchronisatie.</span>
        <span class="buttons">
          <button
            type="button"
            class="btn btn-primary"
            :disabled="removing.busy.value"
            @click="onRemove"
          >
            Token verwijderen
          </button>
          <button
            type="button"
            class="btn btn-secondary"
            @click="confirmRemove = false"
          >
            Annuleren
          </button>
        </span>
      </div>
      <p
        v-if="removing.error.value"
        class="form-error"
        role="alert"
      >
        Verwijderen mislukt: {{ removing.error.value }}
      </p>
    </template>

    <button
      v-if="!askPassword"
      type="button"
      class="btn-link"
      :disabled="testing.busy.value || !source.enabled"
      @click="onTest"
    >
      Verbinding testen
    </button>
    <p
      v-if="testing.error.value"
      class="form-error"
      role="alert"
    >
      {{ testing.error.value }}
    </p>
    <p
      class="hint"
      role="status"
    >
      {{ notice }}
    </p>
    <p
      v-if="testResult"
      :class="testResult.ok ? 'hint' : 'form-error'"
      role="status"
    >
      {{ testResult.text }}
    </p>
  </section>
</template>

<style scoped>
.section {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
}

.access-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
  align-self: stretch;
}

.access {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.access summary {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
  align-self: stretch;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--tone-red-bg);
}

.field-error:empty,
.hint:empty {
  display: none;
}
</style>
