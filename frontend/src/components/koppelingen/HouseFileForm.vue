<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchHouseDevices, fetchHouseModel, removeHouseDevices, removeHouseModel, saveHouseDevices, saveHouseModel } from '@/api/house'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { houseDevicesSchema } from '@/huis/model/devices'
import { houseModelSchema } from '@/huis/model/schema'

/**
 * A private file of the 3D page: the house (ADR 0078) or the devices in it (ADR 0079). Choose, replace or remove; it
 * stays in the dashboard's own database.
 */
const props = defineProps<{ kind: 'model' | 'devices' }>()

interface Stored {
  name: string
  uploadedAt: string
}
interface FileKind {
  title: string
  word: string
  hint: string
  load: () => Promise<Stored | null>
  /** Checks the content; the result saves it. */
  check: (data: unknown) => { save: () => Promise<Stored | null> } | { wrong: string }
  remove: () => Promise<unknown>
}
/** The first thing that is wrong, as a path in the file. */
const place = (issues: { path: PropertyKey[] }[]): string => issues[0]?.path.join('.') ?? ''

const house = (stored: Awaited<ReturnType<typeof fetchHouseModel>>): Stored | null => (stored === null ? null : { name: stored.model.name, uploadedAt: stored.uploaded_at })
const devices = (stored: Awaited<ReturnType<typeof fetchHouseDevices>>): Stored | null =>
  stored === null ? null : { name: `${String(stored.devices.devices.length)} apparaten`, uploadedAt: stored.uploaded_at }
const kinds: Record<typeof props.kind, FileKind> = {
  model: {
    title: 'Huisbestand',
    word: 'huisbestand',
    hint: 'De maten van je huis voor de 3D-pagina. Alleen jij kunt ze zien, na inloggen.',
    load: async () => house(await fetchHouseModel()),
    check: (data) => {
      const checked = houseModelSchema.safeParse(data)
      return checked.success ? { save: async () => house(await saveHouseModel(checked.data)) } : { wrong: place(checked.error.issues) }
    },
    remove: () => removeHouseModel(),
  },
  devices: {
    title: 'Apparatenbestand',
    word: 'apparatenbestand',
    hint: 'Welk apparaat waar staat en welke sensoren erbij horen. Het dashboard leest alleen wat in dit bestand staat.',
    load: async () => devices(await fetchHouseDevices()),
    check: (data) => {
      const checked = houseDevicesSchema.safeParse(data)
      return checked.success ? { save: async () => devices(await saveHouseDevices(checked.data)) } : { wrong: place(checked.error.issues) }
    },
    remove: () => removeHouseDevices(),
  },
}
const kind = kinds[props.kind]
const MAX_BYTES = 500 * 1024

const picker = useTemplateRef<HTMLInputElement>('picker')
const loaded = ref(false)
const stored = ref<Stored | null>(null)
const problem = ref<string | null>(null)
const askPassword = ref(false)
const confirmRemove = ref(false)
const action = useSubmit()
let afterConfirm: (() => Promise<void>) | null = null

onMounted(async () => {
  try {
    stored.value = await kind.load()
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
    problem.value = `Dit is geen ${kind.word}. Kies het juiste .json-bestand.`
    return
  }
  const checked = kind.check(data)
  if ('wrong' in checked) {
    problem.value = `Dit ${kind.word} klopt niet${checked.wrong === '' ? '' : ` bij "${checked.wrong}"`}. Er is niets gewijzigd.`
    return
  }
  await guarded(async () => {
    stored.value = await checked.save()
  })
}

async function remove(): Promise<void> {
  confirmRemove.value = false
  await guarded(async () => {
    await kind.remove()
    stored.value = null
  })
}
</script>

<template>
  <section class="model">
    <h3>{{ kind.title }}</h3>
    <p class="hint">
      {{ kind.hint }}
    </p>
    <p
      v-if="problem ?? action.error.value"
      class="form-error"
      role="alert"
    >
      {{ problem ?? action.fieldError(props.kind) ?? action.error.value }}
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
        {{ stored === null ? `Nog geen ${kind.word}.` : `${stored.name}, geplaatst ${formatDateTime(stored.uploadedAt)}.` }}
      </p>
      <label
        class="btn btn-secondary file"
        :class="{ busy: action.busy.value }"
      >
        {{ stored === null ? `${kind.title} kiezen` : `Ander ${kind.word} kiezen` }}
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
            {{ kind.title }} verwijderen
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
          {{ kind.title }} verwijderen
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
