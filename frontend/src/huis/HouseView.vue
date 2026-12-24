<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchHouseDevices, fetchHouseModel } from '@/api/house'

import { answerTo } from './ahead'
import HouseStage from './HouseStage.vue'
import LiveHouse from './LiveHouse.vue'
import LiveValue from './LiveValue.vue'
import { foundDevicesSchema, type HouseDevices } from './model/devices'
import { lastPicture, loadPicture } from './picture'
import { placeDevices } from './model/place'
import type { HouseModel } from './model/schema'
import { dashboardSource, type HouseSource } from './source'
import { useArrange } from './useArrange'
import { useFresh } from './useFresh'

/** The live house (ADR 0077 to 0080): loads the private house file and the devices of Home Assistant, or the invented example. */
const props = defineProps<{ example?: boolean }>()

type State = { kind: 'loading' } | { kind: 'none' } | { kind: 'failed'; message: string } | { kind: 'house'; model: HouseModel; source: HouseSource; at: string }
const state = shallowRef<State>({ kind: 'loading' })
const house = computed(() => (state.value.kind === 'house' ? state.value : null))
/** The list as text: the same list again changes nothing. */
const known = ref<string | null>(null)
const found = computed(() => (known.value === null ? null : foundDevicesSchema.parse(JSON.parse(known.value))))
const arrange = useArrange(() => house.value?.source.place ?? null)
const file = computed<HouseDevices | null>(() => (house.value === null || found.value === null ? null : placeDevices(found.value, house.value.model, arrange.layout.value)))
let timer: ReturnType<typeof setTimeout> | null = null
let gone = false
const SOON_MS = 2000
const LATER_MS = 60_000
const VERSION_MS = 300_000
const fresh = useFresh()
let checked = performance.now()

/** A page that stays open takes a new house file and a new version by itself, once nobody is using it. */
async function renew(at: string | null | undefined): Promise<void> {
  const shown = house.value
  if (shown === null || !fresh.idle()) return
  let stuck = false
  if (typeof at === 'string' && at !== shown.at) {
    try {
      const stored = await fetchHouseModel()
      if (stored !== null && !gone && fresh.idle()) state.value = { ...shown, model: stored.model, at: stored.uploaded_at }
    } catch {
      // The new file can hold things that only a newer version of this page can draw. The house in view stays.
      stuck = true
    }
  }
  if (!stuck && performance.now() - checked < VERSION_MS) return
  checked = performance.now()
  if ((await fresh.outdated()) && !gone && fresh.idle()) window.location.reload()
}

/** Asks for the devices again and again: a new device or another room in Home Assistant shows up by itself. */
async function list(): Promise<void> {
  if (timer !== null) clearTimeout(timer)
  try {
    if (document.visibilityState === 'visible') {
      const answer = await answerTo('devices', fetchHouseDevices)
      if (answer?.devices != null) known.value = JSON.stringify(answer.devices)
      if (answer !== null) arrange.receive(answer.layout)
      await renew(answer?.house_at)
    }
  } catch {
    // The house itself still shows; the live values tell what is wrong.
  }
  if (gone) return
  timer = setTimeout(() => void list(), known.value === null ? SOON_MS : LATER_MS)
}

async function load(): Promise<void> {
  state.value = { kind: 'loading' }
  try {
    if (props.example) {
      const { exampleHouse, exampleList, exampleSource } = await import('./demo/example')
      known.value = JSON.stringify(exampleList())
      state.value = { kind: 'house', model: exampleHouse(), source: exampleSource(), at: '' }
      return
    }
    const [stored] = await Promise.all([answerTo('model', fetchHouseModel), list()])
    state.value = stored === null ? { kind: 'none' } : { kind: 'house', model: stored.model, source: dashboardSource, at: stored.uploaded_at }
  } catch (e) {
    state.value = { kind: 'failed', message: e instanceof ApiError ? e.userMessage : 'Laden mislukt.' }
  }
}
onMounted(() => {
  if (!props.example) void loadPicture()
  return load()
})
onBeforeUnmount(() => {
  gone = true
  if (timer !== null) clearTimeout(timer)
})
</script>

<template>
  <LiveHouse
    v-if="house !== null && file !== null"
    :key="house.at"
    :model="house.model"
    :file="file"
    :arrange="arrange"
    :source="house.source"
    :example="example"
  />
  <HouseStage
    v-else-if="house !== null"
    :model="house.model"
  >
    <LiveValue />
  </HouseStage>
  <img
    v-else-if="state.kind === 'loading' && lastPicture !== null && example !== true"
    class="last"
    :src="lastPicture"
    alt="Huis wordt geladen"
  >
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
/* The house of the last visit, until the live one is there. */
.last {
  position: fixed;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}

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
