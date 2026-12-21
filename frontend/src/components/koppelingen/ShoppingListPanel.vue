<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchShoppingListStatus, fetchShoppingLists, removeShoppingList, saveShoppingList, type ShoppingListStatus } from '@/api/shoppingList'
import ListsImport from '@/components/koppelingen/ListsImport.vue'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Koppelingen → Boodschappenlijst (ADR 0063): address and token of the list app, so a recipe can send its ingredients
 * to a list. The token is stored encrypted and never shown again. Saving and removing ask for the password when the
 * last confirmation expired (HTTP 423), then repeat themselves.
 */
const emit = defineEmits<{ changed: [configured: boolean] }>()

const status = ref<ShoppingListStatus | null>(null)
const loadError = ref<string | null>(null)
const url = ref('')
const token = ref('')
const testResult = ref<string | null>(null)
const confirmingRemove = ref(false)
const saving = useSubmit()
const testing = useSubmit()
const pending = ref<(() => Promise<void>) | null>(null)

onMounted(async () => {
  try {
    status.value = await fetchShoppingListStatus()
    url.value = status.value.url ?? ''
    emit('changed', status.value.configured)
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

async function save(): Promise<void> {
  await guarded(async () => {
    status.value = await saveShoppingList({ url: url.value.trim(), token: token.value.trim() === '' ? null : token.value.trim() })
    token.value = ''
    testResult.value = null
    emit('changed', status.value.configured)
  })
}

async function remove(): Promise<void> {
  await guarded(async () => {
    status.value = await removeShoppingList()
    url.value = ''
    token.value = ''
    confirmingRemove.value = false
    testResult.value = null
    emit('changed', false)
  })
}

async function test(): Promise<void> {
  testResult.value = null
  await testing.run(async () => {
    const lists = await fetchShoppingLists()
    testResult.value = lists.length === 0 ? 'Verbinding werkt, maar er zijn geen lijsten.' : `Verbinding werkt: ${lists.map((list) => list.name).join(', ')}.`
  })
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="boodschappenlijst-titel"
  >
    <div class="panel-head">
      <h2 id="boodschappenlijst-titel">
        Boodschappenlijst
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
      Koppel de lijstenapp, dan kun je bij een recept de ingrediënten naar een lijst sturen. Vul het adres in zoals de
      app het laat zien (bijvoorbeeld <code>http://192.168.1.10:3100</code>) en het token uit de instellingen van de app.
    </p>
    <p
      class="warning"
      role="note"
    >
      Houd dit adres alleen in je thuisnetwerk. Staat de poort ook open via een tunnel, blokkeer dan het pad
      <code>/api/integration/</code> daar, anders kan iedereen met het token er van buiten bij.
    </p>

    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Instellingen laden mislukt: {{ loadError }}
    </p>

    <form
      v-if="status !== null"
      class="form"
      novalidate
      @submit.prevent="save"
    >
      <label for="lijst-adres">Adres</label>
      <input
        id="lijst-adres"
        v-model="url"
        class="input"
        type="url"
        maxlength="300"
        autocomplete="off"
        placeholder="http://192.168.1.10:3100"
        required
        :aria-invalid="saving.fieldError('url') ? 'true' : undefined"
      >
      <p
        v-if="saving.fieldError('url')"
        class="form-error"
      >
        {{ saving.fieldError('url') }}
      </p>

      <label for="lijst-token">Token</label>
      <input
        id="lijst-token"
        v-model="token"
        class="input"
        type="password"
        maxlength="200"
        autocomplete="off"
        :placeholder="status.configured ? `Opgeslagen (…${status.token_hint ?? ''}); leeg laten om te houden` : ''"
        :required="!status.configured"
        :aria-invalid="saving.fieldError('token') ? 'true' : undefined"
      >
      <p
        v-if="saving.fieldError('token')"
        class="form-error"
      >
        {{ saving.fieldError('token') }}
      </p>

      <p
        v-if="saving.error.value && !saving.fieldError('url') && !saving.fieldError('token')"
        class="form-error"
        role="alert"
      >
        {{ saving.error.value }}
      </p>

      <div class="buttons">
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="saving.busy.value || url.trim() === '' || (!status.configured && token.trim() === '')"
        >
          Opslaan
        </button>
        <button
          v-if="status.configured"
          type="button"
          class="btn"
          :disabled="testing.busy.value"
          @click="test"
        >
          Verbinding testen
        </button>
      </div>
      <p
        v-if="testResult"
        class="status"
        role="status"
      >
        {{ testResult }}
      </p>
      <p
        v-if="testing.error.value"
        class="form-error"
        role="alert"
      >
        {{ testing.error.value }}
      </p>
    </form>

    <section
      v-if="status?.configured"
      class="confirm"
    >
      <button
        v-if="!confirmingRemove"
        type="button"
        class="btn"
        @click="confirmingRemove = true"
      >
        Koppeling verwijderen
      </button>
      <template v-else>
        <p class="hint">
          Het adres en het token worden gewist. Recepten kunnen daarna niet meer naar de lijst.
        </p>
        <div class="buttons">
          <button
            type="button"
            class="btn btn-danger"
            :disabled="saving.busy.value"
            @click="remove"
          >
            Ja, verwijderen
          </button>
          <button
            type="button"
            class="btn"
            @click="confirmingRemove = false"
          >
            Annuleren
          </button>
        </div>
      </template>
    </section>

    <PasswordConfirm
      v-if="pending"
      @confirmed="onConfirmed"
      @cancel="pending = null"
    />
    <ListsImport />
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: 1.125rem;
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

.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.warning {
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--radius-sm);
  background: #fff7ed;
  border: 1px solid var(--color-highlight);
  font-size: 0.9rem;
}

.hint {
  margin: 0;
}
</style>
