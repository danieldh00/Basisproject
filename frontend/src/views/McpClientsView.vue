<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { listConnectedClients, revokeConnectedClient, type ConnectedClient } from '@/api/mcpClients'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * AI-koppeling (ADR 0019, part of Instellingen, ADR 0025): the AI apps that may use the dashboard on the owner's
 * behalf, with revoking per app. Connecting itself starts in the AI app (for Claude: a connector in claude.ai).
 */
const clients = ref<ConnectedClient[] | null>(null)
const loadError = ref<string | null>(null)
/** The card that asks "really revoke?", and the one that waits for the password. */
const confirming = ref<string | null>(null)
const askPassword = ref<string | null>(null)
const revoking = useSubmit()

onMounted(async () => {
  try {
    clients.value = await listConnectedClients()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

async function revoke(id: string): Promise<void> {
  const outcome = { expired: false }
  const ok = await revoking.run(async () => {
    try {
      await revokeConnectedClient(id)
    } catch (e) {
      // Already revoked elsewhere (another tab): the outcome the owner wanted, so drop the card.
      if (e instanceof ApiError && e.status === 404) return
      // A 423 means the password confirmation expired: ask for it, then try again.
      if (!(e instanceof ApiError && e.status === 423)) throw e
      outcome.expired = true
    }
  })
  if (outcome.expired) {
    askPassword.value = id
    return
  }
  if (!ok) return
  confirming.value = null
  clients.value = (clients.value ?? []).filter((item) => item.id !== id)
}

function startConfirm(id: string): void {
  revoking.error.value = null
  askPassword.value = null
  confirming.value = id
}

async function onPasswordConfirmed(id: string): Promise<void> {
  askPassword.value = null
  await revoke(id)
}
</script>

<template>
  <div class="head">
    <h1>AI-koppeling</h1>
  </div>
  <p class="hint intro">
    AI-apps die namens jou in het dashboard mogen lezen en schrijven. Koppelen start je in de app zelf (bij Claude:
    een connector toevoegen in claude.ai). Intrekken werkt meteen; daarna moet de app opnieuw toestemming vragen.
  </p>

  <p
    v-if="loadError"
    class="form-error"
    role="alert"
  >
    AI-koppelingen laden mislukt: {{ loadError }}
  </p>
  <p
    v-else-if="clients === null"
    class="hint"
  >
    AI-koppelingen laden…
  </p>
  <p
    v-else-if="clients.length === 0"
    class="hint"
  >
    Er is nu geen AI-app gekoppeld.
  </p>
  <ul
    v-else
    class="cards"
  >
    <li
      v-for="item in clients"
      :key="item.id"
      class="card-item"
      :class="{ selected: confirming === item.id }"
    >
      <div class="card-head">
        <h2>{{ item.name }}</h2>
        <button
          v-if="confirming !== item.id"
          type="button"
          class="btn-link"
          :aria-label="`Toegang van ${item.name} intrekken`"
          @click="startConfirm(item.id)"
        >
          Intrekken
        </button>
      </div>
      <p class="hint">
        <template v-if="item.redirect_host !== null">
          Via {{ item.redirect_host }} ·
        </template>
        voor het eerst gekoppeld {{ formatDateTime(item.connected_at) }} · laatst vernieuwd {{ formatDateTime(item.last_token_at) }}
      </p>
      <div
        v-if="confirming === item.id"
        class="confirm"
      >
        <PasswordConfirm
          v-if="askPassword === item.id"
          @confirmed="onPasswordConfirmed(item.id)"
          @cancel="askPassword = null"
        />
        <template v-else>
          <span>{{ item.name }} kan daarna niets meer in het dashboard lezen of wijzigen.</span>
          <p
            v-if="revoking.error.value"
            class="form-error"
            role="alert"
          >
            {{ revoking.error.value }}
          </p>
          <span class="buttons">
            <button
              type="button"
              class="btn btn-primary"
              :disabled="revoking.busy.value"
              @click="revoke(item.id)"
            >
              Toegang intrekken
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirming = null"
            >
              Annuleren
            </button>
          </span>
        </template>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 24px;
}

.intro {
  max-width: 70ch;
  margin: 0 0 16px;
}

.cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.card-item {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}

.card-item.selected {
  outline: 2px solid var(--color-accent);
}

.card-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: 1.0625rem;
  overflow-wrap: anywhere;
}

.hint {
  margin: 0;
}

.confirm {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}
</style>
