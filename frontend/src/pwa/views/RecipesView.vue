<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import { appliances, applianceLabels, listRecipes } from '@/api/recipes'

import { clientFor } from '../client'
import { useLive } from '../live'
import { artUrl } from '../recipes/scenes'

/** Recepten (ADR 0054): one tile per cooking device, and one for sauces, with the number of recipes. */
const client = clientFor('recipes')
const recipes = useLive(() => listRecipes(null, client))

const counts = computed(() => {
  const result: Record<string, number> = {}
  for (const recipe of recipes.data.value ?? []) result[recipe.appliance] = (result[recipe.appliance] ?? 0) + 1
  return result
})
</script>

<template>
  <main class="page wide">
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
    <p
      v-else
      class="hint"
    >
      {{ recipes.data.value?.length ?? 0 }} recepten
    </p>
    <div class="actions">
      <RouterLink
        :to="{ name: 'recipe-new' }"
        class="btn primary"
      >
        + Nieuw recept
      </RouterLink>
      <RouterLink
        :to="{ name: 'wines' }"
        class="btn"
      >
        Wijnkelder
      </RouterLink>
    </div>
    <ul class="list">
      <li
        v-for="appliance in appliances"
        :key="appliance"
      >
        <RouterLink
          :to="{ name: 'recipe-list', params: { appliance } }"
          class="card appliance"
        >
          <img
            class="art"
            :src="artUrl(`tile-${appliance}`) ?? undefined"
            alt=""
          >
          <span class="line">
            <span class="title">{{ applianceLabels[appliance] }}</span>
            <span class="meta">{{ counts[appliance] ?? 0 }} recepten</span>
          </span>
        </RouterLink>
      </li>
    </ul>
  </main>
</template>

<style scoped>
.actions {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.appliance {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 8px;
  color: inherit;
  text-decoration: none;
}

.art {
  display: block;
  width: 100%;
  height: 124px;
  border-radius: var(--radius-sm);
  object-fit: cover;
}

.line {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  padding: 0 6px 2px;
}

.title {
  font-weight: 600;
}

.meta {
  color: var(--color-text-muted);
  font-size: 0.85rem;
}

@media (width >= 744px) and (height >= 600px) {
  .actions {
    flex-direction: row;
  }

  .art {
    height: 210px;
  }
}
</style>
