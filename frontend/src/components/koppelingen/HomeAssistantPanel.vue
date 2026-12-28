<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchHouseConnection, houseErrorLabel, removeHouseConnection, saveHouseConnection, type HouseConnection } from '@/api/house'
import HouseModelForm from '@/components/koppelingen/HouseModelForm.vue'
import HouseRoomForm from '@/components/koppelingen/HouseRoomForm.vue'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * Koppelingen → Home Assistant (ADR 0077): the address (also the only site that may embed /huis), a long-lived token
 * and the sensor of the test page. The server tries the connection right after saving; this panel follows the outcome.
 */
const emit = defineEmits<{ saved: [connection: HouseConnection | null] }>()

const POLL_MS = 2000
const POLL_ATTEMPTS = 15

const heading = useTemplateRef<HTMLHeadingElement>('heading')
const loaded = ref(false)
const loadError = ref<string | null>(null)
const connection = ref<HouseConnection | null>(null)
const address = ref('')
const entity = ref('')
const token = ref('')
const askPassword = ref(false)
const confirmRemove = ref(false)
const gaveUp = ref(false)
const action = useSubmit()
/** The action waiting for the password, repeated once it is confirmed. */
let afterConfirm: (() => Promise<void>) | null = null
let timer: ReturnType<typeof setTimeout> | null = null
let closed = false

const outcome = computed(() => {
  if (connection.value === null) return null
  if (connection.value.checked_at === null) return gaveUp.value ? 'Nog geen antwoord van de server. Kijk later opnieuw.' : 'Verbinding wordt getest…'
  return connection.value.error === null ? `Verbinding werkt. Laatst gelezen ${formatDateTime(connection.value.checked_at)}.` : null
})

function apply(next: HouseConnection | null): void {
  connection.value = next
  emit('saved', next)
}

function stopPolling(): void {
  if (timer !== null) clearTimeout(timer)
  timer = null
}

/** Follows the first read after saving, or gives up after half a minute. */
function follow(attemptsLeft: number): void {
  stopPolling()
  if (closed || connection.value === null || connection.value.checked_at !== null) return
  if (attemptsLeft === 0) {
    gaveUp.value = true
    return
  }
  timer = setTimeout(() => {
    void (async () => {
      try {
        apply(await fetchHouseConnection())
      } catch {
        // A missed round is not a failed connection: the next one tells more.
      }
      follow(attemptsLeft - 1)
    })()
  }, POLL_MS)
}

onMounted(async () => {
  heading.value?.focus()
  try {
    apply(await fetchHouseConnection())
    address.value = connection.value?.base_url ?? ''
    entity.value = connection.value?.entity_id ?? ''
    loaded.value = true
    follow(POLL_ATTEMPTS)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})
onBeforeUnmount(() => {
  closed = true
  stopPolling()
})

/** Runs an action; on 423 (password confirmation expired) asks for the password and repeats it afterwards. */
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
    afterConfirm = () => guarded(run)
    askPassword.value = true
  }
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

const save = (): Promise<void> =>
  guarded(async () => {
    apply(await saveHouseConnection({ base_url: address.value.trim(), entity_id: entity.value.trim(), token: token.value.trim() }))
    address.value = connection.value?.base_url ?? ''
    token.value = ''
    gaveUp.value = false
    follow(POLL_ATTEMPTS)
  })

async function remove(): Promise<void> {
  confirmRemove.value = false
  await guarded(async () => {
    apply(await removeHouseConnection())
    stopPolling()
    address.value = ''
    entity.value = ''
    token.value = ''
  })
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="home-assistant-titel"
  >
    <div class="panel-head">
      <h2
        id="home-assistant-titel"
        ref="heading"
        tabindex="-1"
      >
        Home Assistant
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

    <PasswordConfirm
      v-if="askPassword"
      @confirmed="onPasswordConfirmed"
      @cancel="onPasswordCancel"
    />
    <p
      v-else-if="!loaded && !loadError"
      class="hint"
    >
      Laden…
    </p>

    <template v-else-if="loaded">
      <p
        v-if="connection?.error"
        class="form-error"
        role="alert"
      >
        {{ houseErrorLabel(connection.error) }}
      </p>
      <p
        v-else-if="outcome !== null"
        class="status"
        role="status"
      >
        {{ outcome }}
      </p>

      <form
        class="form"
        novalidate
        @submit.prevent="save"
      >
        <label for="ha-adres">Adres</label>
        <input
          id="ha-adres"
          v-model="address"
          class="input"
          type="url"
          autocomplete="off"
          placeholder="https://…"
          aria-describedby="ha-adres-uitleg"
          required
        >
        <p
          v-if="action.fieldError('base_url')"
          class="field-error"
        >
          {{ action.fieldError('base_url') }}
        </p>
        <p
          id="ha-adres-uitleg"
          class="hint"
        >
          Het https-adres waarmee je Home Assistant opent. Alleen dit adres mag de huispagina tonen.
        </p>

        <label for="ha-token">Token</label>
        <input
          id="ha-token"
          v-model="token"
          class="input"
          type="password"
          autocomplete="off"
          aria-describedby="ha-token-uitleg"
        >
        <p
          v-if="action.fieldError('token')"
          class="field-error"
        >
          {{ action.fieldError('token') }}
        </p>
        <p
          id="ha-token-uitleg"
          class="hint"
        >
          <template v-if="connection !== null">
            Er is een token opgeslagen dat eindigt op {{ connection.token_hint }}. Laat leeg om het te houden.
          </template>
          <template v-else>
            Maak in Home Assistant een aparte gebruiker zonder beheerdersrechten. Log als die gebruiker in en maak in het
            profiel, onder Beveiliging, een token met lange levensduur.
          </template>
        </p>

        <label for="ha-sensor">Sensor voor de huispagina</label>
        <input
          id="ha-sensor"
          v-model="entity"
          class="input"
          type="text"
          autocomplete="off"
          autocapitalize="none"
          spellcheck="false"
          placeholder="sensor.…"
          required
        >
        <p
          v-if="action.fieldError('entity_id')"
          class="field-error"
        >
          {{ action.fieldError('entity_id') }}
        </p>

        <button
          type="submit"
          class="btn btn-primary"
          :disabled="action.busy.value || address.trim() === '' || entity.trim() === ''"
        >
          Opslaan en testen
        </button>
      </form>

      <template v-if="connection !== null">
        <a
          href="/huis/"
          target="_blank"
          rel="noopener"
          class="btn-link open"
        >Huispagina openen</a>
        <div
          v-if="confirmRemove"
          class="confirm"
        >
          <span>Het token verdwijnt uit het dashboard en de huispagina stopt. De bewaarde dagen blijven staan. Verwijder het token daarna ook in Home Assistant.</span>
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
      <HouseModelForm />
      <HouseRoomForm />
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

.status {
  margin: 0;
}

.open {
  display: inline-flex;
  align-items: center;
}

.form {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 8px;
  align-self: stretch;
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
