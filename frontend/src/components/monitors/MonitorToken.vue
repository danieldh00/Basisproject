<script setup lang="ts">
import { reactive, ref, watch } from 'vue'

import { isPasswordConfirmed } from '@/api/auth'
import { ApiError } from '@/api/errors'
import { deleteMonitorToken, setMonitorToken, type Monitor } from '@/api/monitors'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * "Toegang" of a health API in the side panel (ADR 0071): set, replace or remove the bearer token. The token never
 * comes back from the server; the panel shows when it was set and its last four characters. Changes need a recent
 * password confirmation, asked here when the server has none.
 */
const props = defineProps<{ monitor: Monitor }>()
const emit = defineEmits<{ saved: [monitor: Monitor]; removed: [] }>()

const form = reactive({ token: '', access_client_id: '', access_client_secret: '' })
const editing = ref(props.monitor.token === null || props.monitor.token === undefined)
const askPassword = ref(false)
const confirmRemove = ref(false)
const notice = ref<string | null>(null)
const saving = useSubmit()
const removing = useSubmit()
let afterConfirm: (() => Promise<void>) | null = null

// A new address drops the token on the server: ask for the new one right away.
watch(() => props.monitor.token, (token) => {
  if (token !== null && token !== undefined) return
  editing.value = true
  notice.value = null
})

function clear(): void {
  form.token = ''
  form.access_client_id = ''
  form.access_client_secret = ''
}

async function withConfirmedPassword(action: () => Promise<void>): Promise<void> {
  if (await isPasswordConfirmed()) {
    await action()
    return
  }
  afterConfirm = action
  askPassword.value = true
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

/** A 423 means the confirmation expired between the check and the change: ask again once. */
function expired(error: unknown): boolean {
  return error instanceof ApiError && error.status === 423
}

async function save(): Promise<void> {
  const input = {
    token: form.token.trim(),
    access_client_id: form.access_client_id.trim() || null,
    access_client_secret: form.access_client_secret.trim() || null,
  }
  const outcome = { expired: false }
  const saved = await saving.attempt(async () => {
    try {
      return await setMonitorToken(props.monitor.id, input)
    } catch (e) {
      if (!expired(e)) throw e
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
  clear()
  editing.value = false
  notice.value = 'Token opgeslagen. Een controle staat klaar; ververs het paneel over een halve minuut voor de uitkomst.'
  emit('saved', saved)
}

async function remove(): Promise<void> {
  const outcome = { expired: false }
  const ok = await removing.run(async () => {
    try {
      await deleteMonitorToken(props.monitor.id)
    } catch (e) {
      if (!expired(e)) throw e
      outcome.expired = true
    }
  })
  if (outcome.expired) {
    afterConfirm = remove
    askPassword.value = true
    return
  }
  if (!ok) return
  confirmRemove.value = false
  editing.value = true
  notice.value = null
  emit('removed')
}
</script>

<template>
  <section
    class="access"
    aria-labelledby="monitor-toegang"
  >
    <h3 id="monitor-toegang">
      Toegang
    </h3>
    <PasswordConfirm
      v-if="askPassword"
      @confirmed="onPasswordConfirmed"
      @cancel="onPasswordCancel"
    />
    <template v-else>
      <p
        v-if="monitor.token && !editing"
        class="hint"
      >
        Token ingesteld (eindigt op {{ monitor.token.hint }}), {{ formatDateTime(monitor.token.updated_at) }}.
      </p>
      <form
        v-if="editing"
        class="token-form"
        novalidate
        @submit.prevent="withConfirmedPassword(save)"
      >
        <div class="form">
          <label for="monitor-token">Token van de health-API</label>
          <input
            id="monitor-token"
            v-model="form.token"
            class="input"
            type="password"
            autocomplete="off"
            maxlength="500"
            required
            :aria-invalid="saving.fieldError('token') ? 'true' : undefined"
          >
          <p
            v-if="saving.fieldError('token')"
            class="field-error"
          >
            {{ saving.fieldError('token') }}
          </p>
          <p class="hint">
            Minstens 32 tekens, alleen bedoeld om te lezen. Het dashboard stuurt het als Bearer-token.
          </p>
        </div>
        <details>
          <summary>Cloudflare Access service token (optioneel)</summary>
          <div class="form">
            <label for="monitor-access-id">Client ID</label>
            <input
              id="monitor-access-id"
              v-model="form.access_client_id"
              class="input"
              type="text"
              autocomplete="off"
              maxlength="200"
            >
            <label for="monitor-access-secret">Client secret</label>
            <input
              id="monitor-access-secret"
              v-model="form.access_client_secret"
              class="input"
              type="password"
              autocomplete="off"
              maxlength="500"
            >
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
            :disabled="saving.busy.value || form.token.trim() === ''"
          >
            Token opslaan
          </button>
          <button
            v-if="monitor.token"
            type="button"
            class="btn btn-secondary"
            @click="editing = false; clear()"
          >
            Annuleren
          </button>
        </div>
      </form>
      <div
        v-else
        class="buttons"
      >
        <button
          type="button"
          class="btn btn-secondary"
          @click="editing = true"
        >
          Token vervangen
        </button>
        <button
          v-if="!confirmRemove"
          type="button"
          class="btn-link"
          @click="confirmRemove = true"
        >
          Token verwijderen
        </button>
      </div>
      <div
        v-if="confirmRemove"
        class="confirm"
        role="alert"
      >
        <p>Zonder token kan het dashboard de health-API niet meer controleren.</p>
        <div class="buttons">
          <button
            type="button"
            class="btn btn-danger"
            :disabled="removing.busy.value"
            @click="withConfirmedPassword(remove)"
          >
            Verwijderen
          </button>
          <button
            type="button"
            class="btn btn-secondary"
            @click="confirmRemove = false"
          >
            Annuleren
          </button>
        </div>
        <p
          v-if="removing.error.value"
          class="form-error"
        >
          {{ removing.error.value }}
        </p>
      </div>
      <p
        v-if="notice"
        class="hint"
        role="status"
      >
        {{ notice }}
      </p>
    </template>
  </section>
</template>

<style scoped>
.access {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 10px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
}

.token-form {
  display: flex;
  flex-direction: column;
  gap: 12px;
  align-self: stretch;
}

summary {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  color: var(--color-text-muted);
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
</style>
