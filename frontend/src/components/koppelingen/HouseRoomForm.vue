<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchStoredRooms, MAX_ROOM_BYTES, readRoomFile, removeRoom, saveRoom, type RoomFile, type StoredRoom } from '@/api/houseRoom'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { usePasswordGuard } from '@/composables/usePasswordGuard'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/** The lifelike rooms of the 3D page (ADR 0092, ADR 0095): add, replace or remove. They stay in the dashboard's own database. */
const picker = useTemplateRef<HTMLInputElement>('picker')
const loaded = ref(false)
const stored = ref<StoredRoom[]>([])
const problem = ref<string | null>(null)
const confirmRemove = ref<string | null>(null)
const action = useSubmit()
const { asking, guarded, confirmed } = usePasswordGuard(action)

onMounted(async () => {
  try {
    stored.value = await fetchStoredRooms()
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

async function remove(room: string): Promise<void> {
  confirmRemove.value = null
  problem.value = null
  await guarded(async () => {
    stored.value = await removeRoom(room)
  })
}

const megabytes = (room: StoredRoom): string => (Object.values(room.bytes).reduce((a, b) => a + b, 0) / 1e6).toLocaleString('nl-NL', { maximumFractionDigits: 1 })
const named = (room: string): string => room.charAt(0).toUpperCase() + room.slice(1).replace(/-/g, ' ')
</script>

<template>
  <section class="model">
    <h3>Fotorealistische kamers</h3>
    <p class="hint">
      Kamers met echte materialen en vooraf berekend licht, voor de 3D-pagina. Alleen jij kunt ze zien, na inloggen.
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
        v-if="action.busy.value || stored.length === 0"
        class="status"
        role="status"
      >
        {{ action.busy.value ? 'Bezig met plaatsen…' : 'Nog geen kamerbestand.' }}
      </p>
      <ul
        v-if="stored.length > 0"
        class="rooms"
      >
        <li
          v-for="room in stored"
          :key="room.room"
        >
          <span>{{ named(room.room) }}: {{ megabytes(room) }} MB{{ room.uploaded_at === null ? '' : `, geplaatst ${formatDateTime(room.uploaded_at)}` }}.</span>
          <span
            v-if="confirmRemove === room.room"
            class="buttons"
          >
            <button
              type="button"
              class="btn btn-primary"
              @click="remove(room.room)"
            >
              Kamer verwijderen
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirmRemove = null"
            >
              Annuleren
            </button>
          </span>
          <button
            v-else
            type="button"
            class="btn-link"
            :aria-label="`${named(room.room)} verwijderen`"
            @click="confirmRemove = room.room"
          >
            Verwijderen
          </button>
        </li>
      </ul>
      <label
        class="btn btn-secondary file"
        :class="{ busy: action.busy.value }"
      >
        Kamerbestand kiezen
        <input
          ref="picker"
          type="file"
          accept=".kamer"
          class="visually-hidden"
          :disabled="action.busy.value"
          @change="choose"
        >
      </label>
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
  font-size: var(--text-base);
}

.rooms {
  display: flex;
  flex-direction: column;
  gap: 8px;
  align-self: stretch;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rooms li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 4px 12px;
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
