<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, shallowRef } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchHouseDevices, fetchHouseModel } from '@/api/house'

import HouseStage from './HouseStage.vue'
import LiveHouse from './LiveHouse.vue'
import LiveValue from './LiveValue.vue'
import { foundDevicesSchema, type HouseDevices } from './model/devices'
import { placeDevices } from './model/place'
import type { HouseModel } from './model/schema'
import { dashboardSource, type HouseSource } from './source'

/** The live house (ADR 0077 to 0080): loads the private house file and the devices of Home Assistant, or the invented example. */
const props = defineProps<{ example?: boolean }>()

type State = { kind: 'loading' } | { kind: 'none' } | { kind: 'failed'; message: string } | { kind: 'house'; model: HouseModel; file: HouseDevices | null; source: HouseSource }
const state = shallowRef<State>({ kind: 'loading' })
/** Another list of devices builds the scene again. */
const fileKey = computed(() => (house.value?.file == null ? '' : JSON.stringify(house.value.file)))
const house = computed(() => (state.value.kind === 'house' ? state.value : null))

/** The list as text, to see whether it changed. */
let known: string | null = null
let timer: ReturnType<typeof setTimeout> | null = null
let gone = false
const SOON_MS = 2000
const LATER_MS = 60_000

const placed = (model: HouseModel): HouseDevices | null => (known === null ? null : placeDevices(foundDevicesSchema.parse(JSON.parse(known)), model))

/** Asks for the devices again and again: a new device or another room in Home Assistant shows up by itself. */
async function list(): Promise<void> {
  if (timer !== null) clearTimeout(timer)
  const before = known
  try {
    if (document.visibilityState === 'visible') {
      const answer = await fetchHouseDevices()
      known = answer?.devices == null ? known : JSON.stringify(answer.devices)
    }
  } catch {
    // The house itself still shows; the live values tell what is wrong.
  }
  if (gone) return
  if (known !== before && state.value.kind === 'house') state.value = { ...state.value, file: placed(state.value.model) }
  timer = setTimeout(() => void list(), known === null ? SOON_MS : LATER_MS)
}

async function load(): Promise<void> {
  state.value = { kind: 'loading' }
  try {
    if (props.example) {
      const { exampleDevices, exampleHouse, exampleSource } = await import('./demo/example')
      state.value = { kind: 'house', model: exampleHouse(), file: exampleDevices(), source: exampleSource() }
      return
    }
    const [stored] = await Promise.all([fetchHouseModel(), list()])
    state.value = stored === null ? { kind: 'none' } : { kind: 'house', model: stored.model, file: placed(stored.model), source: dashboardSource }
  } catch (e) {
    state.value = { kind: 'failed', message: e instanceof ApiError ? e.userMessage : 'Laden mislukt.' }
  }
}
onMounted(load)
onBeforeUnmount(() => {
  gone = true
  if (timer !== null) clearTimeout(timer)
})
</script>

<template>
  <LiveHouse
    v-if="house !== null && house.file !== null"
    :key="fileKey"
    :model="house.model"
    :file="house.file"
    :source="house.source"
    :example="example"
  />
  <HouseStage
    v-else-if="house !== null"
    :model="house.model"
  >
    <LiveValue />
  </HouseStage>
  <section
    v-else
    class="card message"
  >
    <h1>Huis</h1>
    <p
      v-if="state.kind === 'loading'"
      role="status"
    >
      Laden…
    </p>
    <template v-else-if="state.kind === 'none'">
      <p>Er staat nog geen huisbestand in het dashboard. Kies het bestand bij de koppeling met Home Assistant.</p>
      <p class="links">
        <a
          class="btn btn-primary"
          href="/instellingen/koppelingen/home-assistant"
          target="_blank"
          rel="noopener"
        >Huisbestand kiezen</a>
        <RouterLink
          class="btn-link"
          :to="{ name: 'example' }"
        >
          Voorbeeldhuis bekijken
        </RouterLink>
      </p>
      <LiveValue />
    </template>
    <template v-else-if="state.kind === 'failed'">
      <p
        class="form-error"
        role="alert"
      >
        {{ state.message }}
      </p>
      <button
        type="button"
        class="btn btn-secondary"
        @click="load"
      >
        Opnieuw proberen
      </button>
    </template>
  </section>
</template>

<style scoped>
.message {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 12px;
  justify-self: center;
  width: 100%;
  max-width: 460px;
}

p {
  margin: 0;
}

.links {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 16px;
}
</style>
