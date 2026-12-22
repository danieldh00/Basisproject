<script setup lang="ts">
import { computed, onMounted, shallowRef } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchHouseModel } from '@/api/house'

import HouseStage from './HouseStage.vue'
import LiveValue from './LiveValue.vue'
import type { HouseModel } from './model/schema'

/** The live house (ADR 0077 and 0078): loads the private house file, or the invented example, and shows it in 3D. */
const props = defineProps<{ example?: boolean }>()

type State = { kind: 'loading' } | { kind: 'none' } | { kind: 'failed'; message: string } | { kind: 'house'; model: HouseModel }
const state = shallowRef<State>({ kind: 'loading' })
const model = computed(() => (state.value.kind === 'house' ? state.value.model : null))

async function load(): Promise<void> {
  state.value = { kind: 'loading' }
  try {
    if (props.example) {
      const { exampleHouse } = await import('./demo/example')
      state.value = { kind: 'house', model: exampleHouse() }
      return
    }
    const stored = await fetchHouseModel()
    state.value = stored === null ? { kind: 'none' } : { kind: 'house', model: stored.model }
  } catch (e) {
    state.value = { kind: 'failed', message: e instanceof ApiError ? e.userMessage : 'Laden mislukt.' }
  }
}
onMounted(load)
</script>

<template>
  <HouseStage
    v-if="model !== null"
    :model="model"
    :example="example"
  >
    <LiveValue v-if="!example" />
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
