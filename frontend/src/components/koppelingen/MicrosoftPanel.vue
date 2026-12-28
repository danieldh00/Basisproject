<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  connectMicrosoft,
  disconnectMicrosoft,
  fetchMicrosoft,
  microsoftErrorLabel,
  retryMicrosoftMailbox,
  verifyMicrosoft,
  type MicrosoftStatus,
} from '@/api/microsoft'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * Koppelingen → Microsoft 365 (ADR 0045). One sign-in with a code creates the Entra app, the shared mailbox and the
 * restriction to that mailbox; a second sign-in (as Exchange admin) is needed for the mailbox itself, because Microsoft
 * does not allow one sign-in for both. The server does the work in the queue while this panel polls.
 */
const emit = defineEmits<{ changed: [status: MicrosoftStatus] }>()

const POLL_MS = 3000
const POLL_ATTEMPTS = 400
/** Warn when the client secret of the app expires within this many days. */
const SECRET_WARNING_DAYS = 60

const heading = useTemplateRef<HTMLHeadingElement>('heading')
const status = ref<MicrosoftStatus | null>(null)
const loadError = ref<string | null>(null)
const mailbox = ref('')
const askPassword = ref(false)
const confirmRemove = ref(false)
const action = useSubmit()
/** The action waiting for the password, repeated once it is confirmed. */
let afterConfirm: (() => Promise<void>) | null = null
let pollTimer: ReturnType<typeof setTimeout> | null = null

const step = computed(() => status.value?.flow.step ?? null)
const waitingForLogin = computed(() => step.value === 'graph_login' || step.value === 'exchange_login')
const stage = computed(() => status.value?.connection?.stage ?? null)
const errorText = computed(() => {
  const state = status.value
  if (state === null) return null
  return microsoftErrorLabel(state.flow.error ?? state.connection?.error ?? null)
})
const errorDetail = computed(() => status.value?.flow.detail ?? status.value?.connection?.error_detail ?? null)
const secretWarning = computed(() => {
  const expires = status.value?.connection?.secret_expires_at
  if (expires === null || expires === undefined) return null
  const days = Math.floor((new Date(expires).getTime() - Date.now()) / 86_400_000)
  return days <= SECRET_WARNING_DAYS ? `Het clientgeheim van de app verloopt ${formatDateTime(expires)}. Ontkoppel en verbind daarna opnieuw.` : null
})
const busyText = computed(() => {
  switch (step.value) {
    case 'graph_busy':
      return 'De Entra-app wordt gemaakt…'
    case 'exchange_busy':
      return 'Het gedeelde postvak en de beperking worden gemaakt…'
    case 'verifying':
      return 'De beperking wordt gecontroleerd. Exchange kan er een half uur over doen…'
    default:
      return null
  }
})

function stopPolling(): void {
  if (pollTimer !== null) clearTimeout(pollTimer)
  pollTimer = null
}

function apply(next: MicrosoftStatus): void {
  status.value = next
  emit('changed', next)
  if (next.flow.step !== null) poll(POLL_ATTEMPTS)
}

/** Follows the queue until the step is done (or gives up). */
function poll(attemptsLeft: number): void {
  stopPolling()
  pollTimer = setTimeout(() => {
    void (async () => {
      const latest = await action.attempt(() => fetchMicrosoft())
      if (latest === null) return
      status.value = latest
      emit('changed', latest)
      if (latest.flow.step !== null && attemptsLeft > 1) poll(attemptsLeft - 1)
    })()
  }, POLL_MS)
}

onMounted(async () => {
  heading.value?.focus()
  try {
    apply(await fetchMicrosoft())
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})
onBeforeUnmount(stopPolling)

/** Runs an action; on 423 (password confirmation expired) asks for the password and repeats it afterwards. */
async function guarded(run: () => Promise<MicrosoftStatus>): Promise<void> {
  const outcome = { expired: false }
  const next = await action.attempt(async () => {
    try {
      return await run()
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      outcome.expired = true
      return null
    }
  })
  if (outcome.expired) {
    afterConfirm = () => guarded(run)
    askPassword.value = true
    return
  }
  if (next !== null) apply(next)
}

async function onPasswordConfirmed(): Promise<void> {
  askPassword.value = false
  const repeat = afterConfirm
  afterConfirm = null
  if (repeat) await repeat()
}

function onPasswordCancel(): void {
  askPassword.value = false
  afterConfirm = null
}

const connect = (): Promise<void> => guarded(() => connectMicrosoft(mailbox.value.trim()))
const retryMailbox = (): Promise<void> => guarded(() => retryMicrosoftMailbox())
const verify = (): Promise<void> => guarded(() => verifyMicrosoft())

async function remove(): Promise<void> {
  confirmRemove.value = false
  await guarded(() => disconnectMicrosoft())
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="microsoft-titel"
  >
    <div class="panel-head">
      <h2
        id="microsoft-titel"
        ref="heading"
        tabindex="-1"
      >
        Microsoft 365
      </h2>
      <RouterLink
        :to="{ name: 'koppelingen' }"
        class="close"
        aria-label="Paneel sluiten"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="20"
          height="20"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
        ><path d="M6 6l12 12M18 6L6 18" /></svg>
      </RouterLink>
    </div>

    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Laden mislukt: {{ loadError }}
    </p>
    <p
      v-if="action.error.value"
      class="form-error"
      role="alert"
    >
      {{ action.error.value }}
    </p>
    <p
      v-if="action.fieldError('mailbox')"
      class="form-error"
      role="alert"
    >
      {{ action.fieldError('mailbox') }}
    </p>
    <p
      v-if="action.fieldError('connection')"
      class="form-error"
      role="alert"
    >
      {{ action.fieldError('connection') }}
    </p>

    <PasswordConfirm
      v-if="askPassword"
      @confirmed="onPasswordConfirmed"
      @cancel="onPasswordCancel"
    />

    <p
      v-else-if="status === null && !loadError"
      class="hint"
    >
      Laden…
    </p>

    <template v-else-if="status !== null">
      <!-- Waiting for the owner to sign in with a code -->
      <template v-if="waitingForLogin">
        <p
          v-if="status.flow.user_code === null"
          class="status"
          role="status"
        >
          Een code bij Microsoft aanvragen…
        </p>
        <template v-else>
          <p class="hint">
            {{ step === 'graph_login'
              ? 'Stap 1 van 2: de Entra-app.'
              : 'Stap 2 van 2: het gedeelde postvak. Microsoft staat geen gezamenlijke inlog toe voor de app en Exchange, dus je logt nog een keer in.' }}
          </p>
          <ol class="steps">
            <li>
              Open
              <a
                :href="status.flow.verification_uri ?? undefined"
                target="_blank"
                rel="noopener noreferrer"
              >{{ status.flow.verification_uri }}</a>
            </li>
            <li>Typ de code: <strong class="code">{{ status.flow.user_code }}</strong></li>
            <li>Log in met een Global admin-account.</li>
          </ol>
          <p
            class="status"
            role="status"
          >
            Wachten op je inlog…
          </p>
        </template>
      </template>

      <p
        v-else-if="busyText !== null"
        class="status"
        role="status"
      >
        {{ busyText }}
      </p>

      <template v-else>
        <p
          v-if="errorText !== null"
          class="form-error"
          role="alert"
        >
          {{ errorText }}<template v-if="errorDetail"> ({{ errorDetail }})</template>
        </p>
        <p
          v-if="secretWarning !== null"
          class="form-error"
          role="alert"
        >
          {{ secretWarning }}
        </p>

        <!-- Nothing connected yet -->
        <template v-if="status.connection === null">
          <ol class="steps">
            <li>Je logt eenmalig in bij Microsoft met een code.</li>
            <li>Het dashboard maakt de Entra-app en het gedeelde postvak en beperkt de app tot alleen dat postvak.</li>
            <li>Mail van het dashboard gaat vanaf dat postvak. Een antwoord per mail komt als reactie bij de melding.</li>
          </ol>
          <p class="hint">
            Alleen antwoorden vanaf het e-mailadres van je dashboardaccount (of dat van een lid) tellen mee, en alleen als
            Microsoft de afzender bevestigt.
          </p>
          <form
            class="form"
            novalidate
            @submit.prevent="connect"
          >
            <label for="microsoft-postvak">E-mailadres van het gedeelde postvak</label>
            <input
              id="microsoft-postvak"
              v-model="mailbox"
              class="input"
              type="email"
              autocomplete="off"
              required
            >
            <p class="hint">
              Bestaat het postvak al, dan wordt het gebruikt. Anders wordt het gemaakt.
            </p>
            <button
              type="submit"
              class="btn btn-primary"
              :disabled="action.busy.value || mailbox.trim() === ''"
            >
              Verbinden met Microsoft
            </button>
          </form>
        </template>

        <!-- Connected (or half way) -->
        <template v-else>
          <dl class="facts">
            <dt>Postvak</dt>
            <dd>{{ status.connection.mailbox }}</dd>
            <dt>Stand</dt>
            <dd>
              {{ stage === 'verified' ? 'Actief'
                : stage === 'mailbox' ? 'Postvak gemaakt, beperking nog niet bevestigd'
                : 'App gemaakt, postvak nog niet ingericht' }}
            </dd>
            <template v-if="status.connection.verified_at !== null">
              <dt>Gecontroleerd</dt>
              <dd>{{ formatDateTime(status.connection.verified_at) }}</dd>
            </template>
            <template v-if="status.connection.last_polled_at !== null">
              <dt>Laatst gelezen</dt>
              <dd>{{ formatDateTime(status.connection.last_polled_at) }}</dd>
            </template>
            <template v-if="stage === 'verified'">
              <dt>Laatste 7 dagen</dt>
              <dd>{{ status.inbound.accepted }} antwoord(en) verwerkt, {{ status.inbound.ignored }} genegeerd</dd>
            </template>
          </dl>

          <div class="buttons">
            <button
              v-if="stage === 'graph'"
              type="button"
              class="btn btn-primary"
              :disabled="action.busy.value"
              @click="retryMailbox"
            >
              Postvak inrichten (nog een inlog)
            </button>
            <button
              v-if="stage === 'mailbox'"
              type="button"
              class="btn btn-primary"
              :disabled="action.busy.value"
              @click="verify"
            >
              Opnieuw controleren
            </button>
            <button
              v-if="stage === 'mailbox'"
              type="button"
              class="btn btn-secondary"
              :disabled="action.busy.value"
              @click="retryMailbox"
            >
              Postvak opnieuw inrichten
            </button>
            <button
              v-if="stage === 'verified'"
              type="button"
              class="btn btn-secondary"
              :disabled="action.busy.value"
              @click="verify"
            >
              Beperking opnieuw controleren
            </button>
          </div>

          <div
            v-if="confirmRemove"
            class="confirm"
          >
            <span>De opgeslagen sleutel verdwijnt. Mail gaat daarna weer via de serverinstelling (of niet). Het postvak
              en de app blijven bestaan in Microsoft; verwijder de app
              <a
                :href="status.connection.app_url"
                target="_blank"
                rel="noopener noreferrer"
              >in Entra</a>
              om ook de sleutel daar ongeldig te maken.</span>
            <span class="buttons">
              <button
                type="button"
                class="btn btn-primary"
                :disabled="action.busy.value"
                @click="remove"
              >
                Koppeling verwijderen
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
          <button
            v-else
            type="button"
            class="btn-link"
            @click="confirmRemove = true"
          >
            Koppeling verwijderen
          </button>
        </template>
      </template>
    </template>
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 16px;
  padding: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  align-self: stretch;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
}

h2:focus {
  outline: none;
}

.close {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
}

.status,
.steps,
.facts {
  margin: 0;
}

.steps {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding-left: 20px;
}

.code {
  font-family: ui-monospace, monospace;
  font-size: var(--text-xl);
  letter-spacing: 0.08em;
  overflow-wrap: anywhere;
}

.form {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 8px;
  align-self: stretch;
}

.facts {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 4px 12px;
}

.facts dt {
  color: var(--color-text-muted);
}

.facts dd {
  margin: 0;
  overflow-wrap: anywhere;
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
