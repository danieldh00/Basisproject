<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { listWines, verdictLabels, wineKindLabels, wineKinds, type WineKind } from '@/api/wines'

import { clientFor } from '../client'
import { useLive } from '../live'
import { drinkText } from '../wine/text'

/** Wijnkelder (ADR 0066): the wines in the cellar, filtered by kind, with the owner's verdict. */
const client = clientFor('recipes')
const wines = useLive(() => listWines(client))
const kind = ref<WineKind | null>(null)
/** What is in the cellar now, or the wines he drank or scanned (no bottle left). */
const scope = ref<'cellar' | 'history'>('cellar')

const kinds = computed(() => wineKinds.filter((candidate) => inScope.value.some((wine) => wine.kind === candidate)))
const inCellar = computed(() => (wines.data.value ?? []).filter((wine) => wine.bottles > 0))
const history = computed(() => (wines.data.value ?? []).filter((wine) => wine.bottles === 0))
const inScope = computed(() => (scope.value === 'cellar' ? inCellar.value : history.value))
const shown = computed(() => inScope.value.filter((wine) => kind.value === null || wine.kind === kind.value))
const bottles = computed(() => inCellar.value.reduce((total, wine) => total + wine.bottles, 0))
</script>

<template>
  <main class="page">
    <h1>Wijnkelder</h1>
    <p
      v-if="wines.error.value && wines.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ wines.error.value }}
    </p>
    <p
      v-else-if="wines.loading.value"
      class="hint"
    >
      Laden…
    </p>
    <p
      v-else
      class="hint"
    >
      {{ inCellar.length }} wijnen in de kelder, {{ bottles }} flessen
    </p>
    <RouterLink
      :to="{ name: 'taste' }"
      class="btn primary"
    >
      Mijn smaak
    </RouterLink>
    <div
      class="segmented"
      role="group"
      aria-label="Kelder of geschiedenis"
    >
      <button
        type="button"
        :aria-pressed="scope === 'cellar'"
        @click="scope = 'cellar'; kind = null"
      >
        In de kelder ({{ inCellar.length }})
      </button>
      <button
        type="button"
        :aria-pressed="scope === 'history'"
        @click="scope = 'history'; kind = null"
      >
        Gedronken en gescand ({{ history.length }})
      </button>
    </div>
    <div
      v-if="kinds.length > 1"
      class="segmented"
      role="group"
      aria-label="Soort wijn"
    >
      <button
        type="button"
        :aria-pressed="kind === null"
        @click="kind = null"
      >
        Alle
      </button>
      <button
        v-for="candidate in kinds"
        :key="candidate"
        type="button"
        :aria-pressed="kind === candidate"
        @click="kind = candidate"
      >
        {{ wineKindLabels[candidate] }}
      </button>
    </div>
    <ul class="list">
      <li
        v-for="wine in shown"
        :key="wine.id"
      >
        <RouterLink
          :to="{ name: 'wine', params: { id: wine.id } }"
          class="row"
        >
          <img
            v-if="wine.image.status === 'ready'"
            class="thumb"
            :src="`/api/wines/${wine.id}/image?v=${encodeURIComponent(wine.updated_at)}`"
            alt=""
            loading="lazy"
          >
          <span class="grow">
            <span class="title">{{ wine.name }}{{ wine.vintage === null ? '' : ` ${wine.vintage}` }}</span>
            <span class="meta">{{ [wine.producer, wineKindLabels[wine.kind], drinkText(wine.drink_status, wine.drink_from, wine.drink_until)].filter((part) => part).join(' · ') }}</span>
          </span>
          <span
            v-if="wine.verdict !== null"
            class="pill"
          >{{ verdictLabels[wine.verdict] }}</span>
          <span
            class="pill"
            :class="{ hot: wine.bottles > 0 }"
          >{{ wine.bottles }} fl</span>
        </RouterLink>
      </li>
    </ul>
    <p
      v-if="wines.data.value !== null && shown.length === 0 && scope === 'history' && history.length === 0"
      class="hint"
    >
      Nog geen gedronken of gescande wijnen.
    </p>
    <p
      v-if="wines.data.value !== null && inCellar.length === 0 && scope === 'cellar'"
      class="hint"
    >
      Geen wijnen met een fles in de kelder. Gedronken en gescande wijnen staan onder het andere tabblad. Stuur Claude een foto van een etiket of je Vivino-export (cellar.csv), dan zoekt Claude alles op en zet de wijn hier.
    </p>
  </main>
</template>

<style scoped>
.thumb {
  flex: none;
  width: 36px;
  height: 52px;
  object-fit: contain;
  border-radius: 6px;
}
</style>
