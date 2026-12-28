<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { createBuilderToken, listBuilderTokens, revokeBuilderToken, type BuilderToken, type CreatedBuilderToken } from '@/api/builderTokens'
import { ApiError } from '@/api/errors'
import { listUsers, type User } from '@/api/users'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

import BuilderTokenCreated from './BuilderTokenCreated.vue'

/**
 * Koppelingen → Bouwtokens (ADR 0034): the owner gives a builder account (its own Claude, such as a scheduled task)
 * a long-lived token for the AI-koppeling, and revokes it. The owner's own connector in claude.ai stays as it is.
 * Every change asks for the password when the last confirmation expired (HTTP 423), then repeats itself.
 */
const emit = defineEmits<{ changed: [count: number] }>()

const tokens = ref<BuilderToken[] | null>(null)
const builders = ref<User[]>([])
const loadError = ref<string | null>(null)
const userId = ref('')
const name = ref('')
const expiresAt = ref('')
const created = ref<CreatedBuilderToken | null>(null)
const confirmingRevoke = ref<string | null>(null)
const saving = useSubmit()
/** The action waiting for the password, repeated once it is confirmed. */
const pending = ref<(() => Promise<void>) | null>(null)

const activeTokens = computed(() => (tokens.value ?? []).filter((token) => token.active))
const inactiveTokens = computed(() => (tokens.value ?? []).filter((token) => !token.active))
/** Tomorrow in the browser's calendar: the earliest expiry date the server accepts. */
const minDate = computed(() => {
  // Tomorrow in Europe/Amsterdam, the zone the server reads the date in (sv-SE formats as YYYY-MM-DD).
  const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000)
  return tomorrow.toLocaleDateString('sv-SE', { timeZone: 'Europe/Amsterdam' })
})

onMounted(async () => {
  try {
    const [list, users] = await Promise.all([listBuilderTokens(), listUsers()])
    tokens.value = list
    builders.value = users.filter((user) => user.role === 'builder' && user.blocked_at === null)
    if (builders.value.length === 1 && builders.value[0] !== undefined) userId.value = builders.value[0].id
    emit('changed', activeTokens.value.length)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

/** Runs an action; on 423 asks for the password and keeps the action to repeat. */
async function guarded(action: () => Promise<void>): Promise<void> {
  const outcome = { expired: false }
  await saving.run(async () => {
    try {
      await action()
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      outcome.expired = true
    }
  })
  pending.value = outcome.expired ? action : null
}

async function onConfirmed(): Promise<void> {
  const action = pending.value
  pending.value = null
  if (action !== null) await guarded(action)
}

async function create(): Promise<void> {
  await guarded(async () => {
    const answer = await createBuilderToken({ user_id: userId.value, name: name.value.trim(), expires_at: expiresAt.value === '' ? null : expiresAt.value })
    created.value = answer
    tokens.value = [answer.data, ...(tokens.value ?? [])]
    name.value = ''
    expiresAt.value = ''
    emit('changed', activeTokens.value.length)
  })
}

async function revoke(id: string): Promise<void> {
  await guarded(async () => {
    try {
      await revokeBuilderToken(id)
    } catch (e) {
      // Already revoked in another tab: the outcome the owner wanted.
      if (!(e instanceof ApiError && e.status === 404)) throw e
    }
    const now = new Date().toISOString()
    tokens.value = (tokens.value ?? []).map((token) => (token.id === id ? { ...token, active: false, revoked_at: token.revoked_at ?? now } : token))
    confirmingRevoke.value = null
    emit('changed', activeTokens.value.length)
  })
}

function describe(token: BuilderToken): string {
  const used = token.last_used_at === null ? 'nog niet gebruikt' : `laatst gebruikt ${formatDateTime(token.last_used_at)}`
  const expiry = token.expires_at === null ? 'verloopt niet' : `geldig tot ${formatDateTime(token.expires_at)}`
  return `${token.user_name} · …${token.hint} · ${used} · ${expiry}`
}

function inactiveLabel(token: BuilderToken): string {
  return token.revoked_at !== null ? `ingetrokken ${formatDateTime(token.revoked_at)}` : 'verlopen'
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="bouwtokens-titel"
  >
    <div class="panel-head">
      <h2 id="bouwtokens-titel">
        Bouwtokens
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
    <p class="hint">
      Een bouwtoken laat de eigen Claude van een bouwer (bijvoorbeeld een geplande taak) via de AI-koppeling werken,
      zonder in te loggen. Hij ziet alleen de projecten en meldingen van die bouwer; alles staat onder zijn naam in het
      logboek. Je eigen koppeling in claude.ai blijft zoals hij is.
    </p>

    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Bouwtokens laden mislukt: {{ loadError }}
    </p>

    <BuilderTokenCreated
      v-if="created"
      :created="created"
      @close="created = null"
    />

    <form
      v-if="tokens !== null"
      class="form"
      novalidate
      @submit.prevent="create"
    >
      <h3>Bouwtoken aanmaken</h3>
      <p
        v-if="builders.length === 0"
        class="hint"
      >
        Er is nog geen bouwer. Voeg eerst bij
        <RouterLink :to="{ name: 'users' }">
          Gebruikers
        </RouterLink>
        een gebruiker met de rol bouwer toe en vink zijn projecten aan.
      </p>
      <template v-else>
        <label for="bouwtoken-bouwer">Bouwer</label>
        <select
          id="bouwtoken-bouwer"
          v-model="userId"
          class="input"
          required
          :aria-invalid="saving.fieldError('user_id') ? 'true' : undefined"
        >
          <option
            value=""
            disabled
          >
            Kies een bouwer
          </option>
          <option
            v-for="builder in builders"
            :key="builder.id"
            :value="builder.id"
          >
            {{ builder.name }}
          </option>
        </select>
        <p
          v-if="saving.fieldError('user_id')"
          class="form-error"
        >
          {{ saving.fieldError('user_id') }}
        </p>

        <label for="bouwtoken-naam">Naam (waarvoor is dit token?)</label>
        <input
          id="bouwtoken-naam"
          v-model="name"
          class="input"
          type="text"
          maxlength="100"
          autocomplete="off"
          placeholder="Bijvoorbeeld: geplande meldingentaak"
          required
          :aria-invalid="saving.fieldError('name') ? 'true' : undefined"
        >
        <p
          v-if="saving.fieldError('name')"
          class="form-error"
        >
          {{ saving.fieldError('name') }}
        </p>

        <label for="bouwtoken-verloopt">Verloopt op (optioneel)</label>
        <input
          id="bouwtoken-verloopt"
          v-model="expiresAt"
          class="input"
          type="date"
          :min="minDate"
          :aria-invalid="saving.fieldError('expires_at') ? 'true' : undefined"
          aria-describedby="bouwtoken-verloopt-hulp"
        >
        <p
          id="bouwtoken-verloopt-hulp"
          class="hint"
        >
          Leeg laten: het token blijft werken tot je het intrekt.
        </p>
        <p
          v-if="saving.fieldError('expires_at')"
          class="form-error"
        >
          {{ saving.fieldError('expires_at') }}
        </p>

        <button
          type="submit"
          class="btn btn-primary"
          :disabled="saving.busy.value || userId === '' || name.trim() === ''"
        >
          Bouwtoken aanmaken
        </button>
      </template>
    </form>

    <PasswordConfirm
      v-if="pending"
      @confirmed="onConfirmed"
      @cancel="pending = null"
    />
    <p
      v-if="saving.error.value && !saving.fieldError('name') && !saving.fieldError('user_id') && !saving.fieldError('expires_at')"
      class="form-error"
      role="alert"
    >
      {{ saving.error.value }}
    </p>

    <section
      v-if="tokens !== null"
      class="list"
      aria-labelledby="bouwtokens-actief"
    >
      <h3 id="bouwtokens-actief">
        Actieve tokens
      </h3>
      <p
        v-if="activeTokens.length === 0"
        class="hint"
      >
        Er is nog geen actief bouwtoken.
      </p>
      <ul
        v-else
        class="tokens"
      >
        <li
          v-for="token in activeTokens"
          :key="token.id"
          class="token"
        >
          <div class="token-head">
            <strong>{{ token.name }}</strong>
            <button
              v-if="confirmingRevoke !== token.id"
              type="button"
              class="btn-link"
              :aria-label="`Bouwtoken ${token.name} intrekken`"
              @click="confirmingRevoke = token.id"
            >
              Intrekken
            </button>
          </div>
          <p class="hint">
            {{ describe(token) }}
          </p>
          <div
            v-if="confirmingRevoke === token.id"
            class="confirm"
          >
            <span>De Claude met dit token kan daarna niets meer in het dashboard.</span>
            <span class="buttons">
              <button
                type="button"
                class="btn btn-danger"
                :disabled="saving.busy.value"
                @click="revoke(token.id)"
              >
                Token intrekken
              </button>
              <button
                type="button"
                class="btn btn-secondary"
                @click="confirmingRevoke = null"
              >
                Annuleren
              </button>
            </span>
          </div>
        </li>
      </ul>

      <details
        v-if="inactiveTokens.length > 0"
        class="inactive"
      >
        <summary>Ingetrokken en verlopen ({{ inactiveTokens.length }})</summary>
        <ul class="tokens">
          <li
            v-for="token in inactiveTokens"
            :key="token.id"
            class="token"
          >
            <strong>{{ token.name }}</strong>
            <p class="hint">
              {{ token.user_name }} · …{{ token.hint }} · {{ inactiveLabel(token) }}
            </p>
          </li>
        </ul>
      </details>
    </section>
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
}

.panel-head,
.token-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

.token-head .btn-link {
  flex: none;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
}

.close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
}

.list,
.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.tokens {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.token {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding-top: 10px;
  border-top: 1px solid var(--color-border);
  overflow-wrap: anywhere;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.inactive summary {
  min-height: var(--target-min);
  cursor: pointer;
}

.hint {
  margin: 0;
}
</style>
