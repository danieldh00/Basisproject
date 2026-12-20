<script setup lang="ts">
import { RouterLink } from 'vue-router'

import { fetchWinesForRecipe } from '@/api/wines'

import { clientFor } from '../client'
import { useLive } from '../live'
import { matchReason } from './text'

/** "Wijn erbij" on a recipe (ADR 0066): the three best wines in stock, with a short reason. */
const props = defineProps<{ recipeId: string }>()
const client = clientFor('recipes')
const picks = useLive(() => fetchWinesForRecipe(props.recipeId, client))
</script>

<template>
  <section
    v-if="picks.data.value !== null"
    class="card"
  >
    <h2>Wijn erbij</h2>
    <p
      v-if="picks.data.value.recipe.pairing === null"
      class="hint"
    >
      Dit recept heeft nog geen wijnprofiel. Vraag Claude het toe te voegen.
    </p>
    <p
      v-else-if="picks.data.value.matches.length === 0"
      class="hint"
    >
      Geen wijn met smaakprofiel op voorraad. Vraag Claude je wijnen aan te vullen.
    </p>
    <ul
      v-else
      class="list"
    >
      <li
        v-for="pick in picks.data.value.matches.slice(0, 3)"
        :key="pick.wine.id"
      >
        <RouterLink
          :to="{ name: 'wine', params: { id: pick.wine.id } }"
          class="row"
        >
          <span class="grow">
            <span class="title">{{ pick.wine.name }}{{ pick.wine.vintage === null ? '' : ` ${pick.wine.vintage}` }}</span>
            <span class="meta">{{ matchReason(pick.match) || pick.wine.producer }}</span>
          </span>
          <span class="pill hot">{{ pick.match.score }}%</span>
        </RouterLink>
      </li>
    </ul>
    <p
      v-if="picks.data.value.recipe.pairing?.hint"
      class="hint"
    >
      {{ picks.data.value.recipe.pairing.hint }}
    </p>
  </section>
</template>
