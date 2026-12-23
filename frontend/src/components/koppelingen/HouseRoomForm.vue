<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchStoredRoom, MAX_ROOM_BYTES, readRoomFile, removeRoom, saveRoom, type RoomFile, type StoredRoom } from '@/api/houseRoom'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { usePasswordGuard } from '@/composables/usePasswordGuard'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/** The lifelike room of the 3D page (ADR 0092): choose, replace or remove. It stays in the dashboard's own database. */
const picker = useTemplateRef<HTMLInputElement>('picker')
const loaded = ref(false)
const stored = ref<StoredRoom>(null)
const problem = ref<string | null>(null)
const confirmRemove = ref(false)
const action = useSubmit()
const { asking, guarded, confirmed } = usePasswordGuard(action)

onMounted(async () => {
  try {
    stored.value = await fetchStoredRoom()
  } catch (e) {
    problem.value = e instanceof ApiError ? e.userMessage : 'Laden mislukt.'
  }
  loaded.value = true
})

async function choose(): Promise<void> {
  const file = picker.value?.files?.[0]
  if (file === undefined) return
  problem.value = null
  let room: RoomFile
  try {
    if (file.size > MAX_ROOM_BYTES) throw new Error('Too large')
    room = await readRoomFile(new Uint8Array(await file.arrayBuffer()))
  } catch {
    problem.value = 'Dit is geen kamerbestand. Kies het .kamer-bestand. Er is niets gewijzigd.'
    return
  } finally {
    if (picker.value) picker.value.value = ''
  }
  await guarded(async () => {
    stored.value = await saveRoom(room)
  })
}

async function remove(): Promise<void> {
  confirmRemove.value = false
  problem.value = null
  await guarded(async () => {
    stored.value = await removeRoom()
  })
}

const megabytes = (room: NonNullable<StoredRoom>): string => (Object.values(room.bytes).reduce((a, b) => a + b, 0) / 1e6).toLocaleString('nl-NL', { maximumFractionDigits: 1 })
</script>

<template>
  <section class="model">
    <h3>Fotorealistische kamer</h3>
    <p class="hint">
      Een kamer met echte materialen en vooraf berekend licht, voor de 3D-pagina. Alleen jij kunt hem zien, na inloggen.
    </p>
    <p
      v-if="problem ?? action.error.value"
      class="form-error"
      role="alert"
    >
      {{ problem ?? action.fieldError('file') ?? action.error.value }}
    </p>
    <PasswordConfirm
      v-if="asking"
      @confirmed="confirmed"
      @cancel="asking = false"
    />
    <template v-else-if="loaded">
      <p
        class="status"
        role="status"
      >
        {{ action.busy.value ? 'Bezig met plaatsen…' : stored === null ? 'Nog geen kamerbestand.' : `${megabytes(stored)} MB${stored.uploaded_at === null ? '' : `, geplaatst ${formatDateTime(stored.uploaded_at)}`}.` }}
      </p>
      <label
        class="btn btn-secondary file"
        :class="{ busy: action.busy.value }"
      >
        {{ stored === null ? 'Kamerbestand kiezen' : 'Ander kamerbestand kiezen' }}
        <input
          ref="picker"
          type="file"
          accept=".kamer"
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
            Kamerbestand verwijderen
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
          Kamerbestand verwijderen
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
