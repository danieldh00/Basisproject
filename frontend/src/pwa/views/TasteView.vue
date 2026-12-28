<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchTaste, wineKindLabels, wineKinds, type WineKind } from '@/api/wines'

import { clientFor } from '../client'
import { useLive } from '../live'
import { euros, quizSentences, tasteSentences } from '../wine/text'

/**
 * "Mijn smaak" (ADR 0066): what the liked and disliked wines say about the owner's taste, in plain words, with short lists
 * to read in a shop. Cached by the service worker, so it also works without reception.
 */
const client = clientFor('recipes')
const taste = useLive(() => fetchTaste(client))
const quizText = computed(() => (taste.data.value?.quiz ? quizSentences(taste.data.value.quiz) : null))
const sentences = computed(() => (taste.data.value === null ? null : tasteSentences(taste.data.value)))

function kindName(value: string): string {
  return (wineKinds as readonly string[]).includes(value) ? wineKindLabels[value as WineKind] : value
}
</script>

<template>
  <main class="page wide cards">
    <h1>Mijn smaak</h1>
    <p
      v-if="taste.error.value && taste.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ taste.error.value }}
    </p>
    <p
      v-else-if="taste.data.value === null"
      class="hint"
    >
      Laden…
    </p>
    <template v-else>
      <section class="card">
        <p
          v-if="taste.data.value.confidence === 'none'"
          class="hint"
        >
          Er zijn nog te weinig wijnen beoordeeld ({{ taste.data.value.based_on }}). Geef minstens 3 wijnen een oordeel, dan begint je profiel.
        </p>
        <template v-else>
          <p
            v-if="sentences?.likes"
            class="lead"
          >
            {{ sentences.likes }}
          </p>
          <p v-if="sentences?.avoids">
            {{ sentences.avoids }}
          </p>
          <p
            v-if="!sentences?.likes && !sentences?.avoids"
            class="hint"
          >
            Je lekkere wijnen lijken nog niet op elkaar. Dat kan kloppen: er is nog geen duidelijke lijn.
          </p>
          <p
            v-if="taste.data.value.confidence === 'preliminary'"
            class="hint"
          >
            Voorlopig: gebaseerd op {{ taste.data.value.based_on }} wijnen. Vanaf 8 wordt het betrouwbaarder.
          </p>
          <p
            v-else
            class="hint"
          >
            Gebaseerd op {{ taste.data.value.based_on }} wijnen: {{ taste.data.value.liked }} lekker, {{ taste.data.value.ok }} gaat wel, {{ taste.data.value.disliked }} niet lekker.
          </p>
        </template>
      </section>

      <section class="card">
        <h2>Smaakquiz</h2>
        <template v-if="taste.data.value.quiz">
          <p v-if="quizText">
            Uit je quiz: {{ quizText }}
          </p>
          <p v-if="taste.data.value.quiz.kinds.length > 0">
            Soorten die je lekker vond: {{ taste.data.value.quiz.kinds.map(kindName).join(', ') }}.
          </p>
          <p
            v-if="taste.data.value.confidence !== 'reliable'"
            class="hint"
          >
            Dit is je startprofiel. Zodra je meer wijnen een oordeel geeft, wegen die zwaarder.
          </p>
        </template>
        <p
          v-else
          class="hint"
        >
          Nog geen wijnen beoordeeld? Beantwoord acht korte vragen over eten en drinken, dan heb je meteen een startprofiel.
        </p>
        <RouterLink
          :to="{ name: 'quiz' }"
          class="btn"
        >
          {{ taste.data.value.quiz ? 'Quiz opnieuw doen' : 'Doe de quiz' }}
        </RouterLink>
      </section>

      <section
        v-if="taste.data.value.confidence !== 'none'"
        class="card"
      >
        <h2>In de winkel</h2>
        <dl>
          <template v-if="taste.data.value.kinds.like.length > 0">
            <dt>Soort</dt>
            <dd>{{ taste.data.value.kinds.like.map(kindName).join(', ') }}</dd>
          </template>
          <template v-if="taste.data.value.grapes.like.length > 0">
            <dt>Druiven die je lekker vindt</dt>
            <dd>{{ taste.data.value.grapes.like.join(', ') }}</dd>
          </template>
          <template v-if="taste.data.value.grapes.avoid.length > 0">
            <dt>Druiven die je liet staan</dt>
            <dd>{{ taste.data.value.grapes.avoid.join(', ') }}</dd>
          </template>
          <template v-if="taste.data.value.regions.like.length > 0">
            <dt>Streken en landen</dt>
            <dd>{{ taste.data.value.regions.like.join(', ') }}</dd>
          </template>
          <template v-if="taste.data.value.regions.avoid.length > 0">
            <dt>Minder goed</dt>
            <dd>{{ taste.data.value.regions.avoid.join(', ') }}</dd>
          </template>
          <template v-if="taste.data.value.aromas.like.length > 0">
            <dt>Geuren en smaken</dt>
            <dd>{{ taste.data.value.aromas.like.join(', ') }}</dd>
          </template>
          <template v-if="taste.data.value.price.typical_cents !== null">
            <dt>Prijs</dt>
            <dd>meestal rond {{ euros(taste.data.value.price.typical_cents) }}, tot {{ euros(taste.data.value.price.max_cents) }}</dd>
          </template>
        </dl>
        <p class="hint">
          Zie je een fles in de winkel? Stuur een foto naar Claude, die zegt of hij bij je past.
        </p>
      </section>

      <section
        v-if="taste.data.value.buy.length > 0"
        class="card"
      >
        <h2>Opnieuw kopen</h2>
        <ul class="list">
          <li
            v-for="wine in taste.data.value.buy"
            :key="wine.id"
          >
            <RouterLink
              :to="{ name: 'wine', params: { id: wine.id } }"
              class="row"
            >
              <span class="grow">
                <span class="title">{{ wine.name }}{{ wine.vintage === null ? '' : ` ${wine.vintage}` }}</span>
                <span class="meta">{{ wine.producer }}</span>
              </span>
            </RouterLink>
          </li>
        </ul>
      </section>

      <section
        v-if="taste.data.value.skip.length > 0"
        class="card"
      >
        <h2>Laten staan</h2>
        <ul class="list">
          <li
            v-for="wine in taste.data.value.skip"
            :key="wine.id"
          >
            <RouterLink
              :to="{ name: 'wine', params: { id: wine.id } }"
              class="row"
            >
              <span class="grow">
                <span class="title">{{ wine.name }}{{ wine.vintage === null ? '' : ` ${wine.vintage}` }}</span>
                <span class="meta">{{ wine.producer }}</span>
              </span>
            </RouterLink>
          </li>
        </ul>
      </section>
    </template>
  </main>
</template>

<style scoped>
.lead {
  margin: 0 0 8px;
  font-size: var(--text-lg);
  font-weight: 600;
}

dl {
  margin: 0;
}

dt {
  margin-top: 8px;
  color: var(--color-text-muted);
  font-size: var(--text-sm);
}

dd {
  margin: 0;
  font-weight: 500;
}
</style>
