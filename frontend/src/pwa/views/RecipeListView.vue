<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { appliances, applianceLabels, listRecipes, type Appliance } from '@/api/recipes'

import { clientFor } from '../client'
import { useLive } from '../live'
import { formatMinutes } from '../recipes/scale'

/** The recipes of one cooking device (ADR 0054). An unknown device in the address shows an empty list. */
const props = defineProps<{ appliance: string }>()
const client = clientFor('recipes')
const known = computed<Appliance | null>(() => appliances.find((candidate) => candidate === props.appliance) ?? null)
const recipes = useLive(() => (known.value === null ? Promise.resolve([]) : listRecipes(known.value, client)))
</script>

<template>
  <main class="page wide">
    <h1>{{ known === null ? 'Recepten' : applianceLabels[known] }}</h1>
    <p
      v-if="recipes.error.value && recipes.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ recipes.error.value }}
    </p>
    <p
      v-else-if="recipes.loading.value"
      class="hint"
    >
      Laden…
    </p>
    <ul class="list">
      <li
        v-for="recipe in recipes.data.value ?? []"
        :key="recipe.id"
      >
        <RouterLink
          :to="{ name: 'recipe', params: { id: recipe.id } }"
          class="row"
        >
          <img
            v-if="recipe.has_image"
            class="thumb"
            :src="`/api/recipes/${recipe.id}/image?v=${encodeURIComponent(recipe.updated_at)}`"
            alt=""
            loading="lazy"
          >
          <span class="grow">
            <span class="title">{{ recipe.title }}</span>
            <span class="meta">{{ recipe.total_minutes === null ? 'Geen tijd opgegeven' : formatMinutes(recipe.total_minutes) }}</span>
          </span>
        </RouterLink>
      </li>
    </ul>
    <p
      v-if="recipes.data.value?.length === 0"
      class="hint"
    >
      Nog geen recepten. Maak er een aan of laat Claude er een inschieten via MCP.
    </p>
  </main>
</template>

<style scoped>
/* The photo is for a tablet: there the recipes stand in columns. A hidden lazy image is never fetched. */
.thumb {
  display: none;
}

@media (width >= 744px) and (height >= 600px) {
  .row {
    flex-direction: column;
    align-items: stretch;
    padding: 0 0 12px;
    overflow: hidden;
  }

  .row .grow {
    padding: 0 14px;
  }

  .row .grow:first-child {
    padding-top: 12px;
  }

  .thumb {
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
  }
}
</style>
