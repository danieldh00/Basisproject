<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchHouseModel, removeHouseModel, saveHouseModel, type StoredHouse } from '@/api/house'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { houseModelSchema } from '@/huis/model/schema'

/** The house file of the 3D page (ADR 0078): choose, replace or remove. It stays in the dashboard's own database. */
const MAX_BYTES = 500 * 1024

const picker = useTemplateRef<HTMLInputElement>('picker')
const loaded = ref(false)
const stored = ref<StoredHouse>(null)
const problem = ref<string | null>(null)
const askPassword = ref(false)
const confirmRemove = ref(false)
const action = useSubmit()
let afterConfirm: (() => Promise<void>) | null = null

onMounted(async () => {
  try {
    stored.value = await fetchHouseModel()
  } catch (e) {
    problem.value = e instanceof ApiError ? e.userMessage : 'Laden mislukt.'
  }
  loaded.value = true
})

/** Runs an action; on 423 (password confirmation expired) asks for the password and repeats it afterwards. */
async function guarded(run: () => Promise<void>): Promise<void> {
  const state = { expired: false }
  problem.value = null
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

async function confirmed(): Promise<void> {
  askPassword.value = false
  const repeat = afterConfirm
  afterConfirm = null
  if (repeat) await repeat()
}

async function choose(): Promise<void> {
  const file = picker.value?.files?.[0]
  if (file === undefined) return
  problem.value = null
  const text = file.size > MAX_BYTES ? '' : await file.text()
  if (picker.value) picker.value.value = ''
  let data: unknown
  try {
    data = JSON.parse(text)
  } catch {
    problem.value = 'Dit is geen huisbestand. Kies het .json-bestand van je huis.'
    return
  }
  const checked = houseModelSchema.safeParse(data)
  if (!checked.success) {
    const issue = checked.error.issues[0]
    problem.value = `Dit huisbestand klopt niet${issue === undefined ? '' : ` bij "${issue.path.join('.')}"`}. Er is niets gewijzigd.`
    return
  }
  await guarded(async () => {
    stored.value = await saveHouseModel(checked.data)
  })
}

async function remove(): Promise<void> {
  confirmRemove.value = false
  await guarded(async () => {
    stored.value = await removeHouseModel()
  })
}
</script>

<template>
  <section class="model">
    <h3>Huisbestand</h3>
    <p class="hint">
      De maten van je huis voor de 3D-pagina. Alleen jij kunt ze zien, na inloggen.
    </p>
    <p
      v-if="problem ?? action.error.value"
      class="form-error"
      role="alert"
    >
      {{ problem ?? action.fieldError('model') ?? action.error.value }}
    </p>
    <PasswordConfirm
      v-if="askPassword"
      @confirmed="confirmed"
      @cancel="askPassword = false"
    />
    <template v-else-if="loaded">
      <p
        class="status"
        role="status"
      >
        {{ stored === null ? 'Nog geen huisbestand.' : `${stored.model.name}, geplaatst ${formatDateTime(stored.uploaded_at)}.` }}
      </p>
      <label
        class="btn btn-secondary file"
        :class="{ busy: action.busy.value }"
      >
        {{ stored === null ? 'Huisbestand kiezen' : 'Ander huisbestand kiezen' }}
        <input
          ref="picker"
          type="file"
          accept=".json,application/json"
          class="visually-hidden"
          :disabled="action.busy.value"
          @change="choose"
        >
      </label>
      <template v-if="stored !== null">
        <span
          v-if="confirmRemove"
          class="buttons"
        >
          <button
            type="button"
            class="btn btn-primary"
            @click="remove"
          >
            Huisbestand verwijderen
          </button>
          <button
            type="button"
            class="btn btn-secondary"
            @click="confirmRemove = false"
          >
            Annuleren
          </button>
        </span>
        <button
          v-else
          type="button"
          class="btn-link"
          @click="confirmRemove = true"
        >
          Huisbestand verwijderen
        </button>
      </template>
    </template>
  </section>
</template>

<style scoped>
.model {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  align-self: stretch;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3,
p {
  margin: 0;
}

h3 {
  font-size: 1rem;
}

.file {
  position: relative;
  cursor: pointer;
}

.file:focus-within {
  outline: 2px solid var(--color-accent);
  outline-offset: 2px;
}

.file.busy {
  opacity: 0.6;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
</style>
