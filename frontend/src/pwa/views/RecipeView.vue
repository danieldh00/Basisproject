<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter, RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { applianceLabels, archiveRecipe, fetchRecipe, heatSourceLabels } from '@/api/recipes'

import { clientFor } from '../client'
import { useLive } from '../live'
import { amountStep, factor, formatAmount, formatMinutes, ingredientAmount } from '../recipes/scale'
import { offline } from '../state'
import ShoppingSheet from '../components/ShoppingSheet.vue'
import WinePicks from '../wine/WinePicks.vue'
import { searchUrl } from '../wine/text'

/**
 * One recipe (ADR 0054): the amount stepper (kg of meat or servings) that scales every ingredient, the ingredients and
 * a short list of the steps. "Start koken" opens the cook view with the chosen amount.
 */
const props = defineProps<{ id: string }>()
const route = useRoute()
const router = useRouter()
const client = clientFor('recipes')
const recipe = useLive(() => fetchRecipe(props.id, client))

const amount = ref<number | null>(null)
const confirming = ref(false)
const error = ref<string | null>(null)

/** The amount comes from the address (`n`), so a reload or a return from the cook view keeps it. */
watch(
  () => recipe.data.value,
  (loaded) => {
    if (loaded === null || amount.value !== null) return
    const fromQuery = Number(route.query.n)
    amount.value = Number.isFinite(fromQuery) && fromQuery > 0 ? fromQuery : loaded.scale_amount
  },
  { immediate: true },
)

const scaleFactor = computed(() => (recipe.data.value === null || amount.value === null ? 1 : factor(amount.value, recipe.data.value.scale_amount)))
const changed = computed(() => recipe.data.value !== null && amount.value !== recipe.data.value.scale_amount)

function adjust(direction: 1 | -1): void {
  const loaded = recipe.data.value
  if (loaded === null || amount.value === null) return
  const step = amountStep(loaded.scale_by, amount.value)
  amount.value = Math.max(step, amount.value + direction * step)
  void router.replace({ query: { ...route.query, n: String(amount.value) } })
}

function reset(): void {
  if (recipe.data.value === null) return
  amount.value = recipe.data.value.scale_amount
  void router.replace({ query: { ...route.query, n: undefined } })
}

async function archive(): Promise<void> {
  if (!confirming.value) {
    confirming.value = true
    return
  }
  error.value = null
  try {
    await archiveRecipe(props.id, client)
    await router.replace({ name: 'recipes' })
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Archiveren mislukt.'
  }
}
</script>

<template>
  <main class="page wide with-actionbar recipe">
    <p
      v-if="recipe.error.value && recipe.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ recipe.error.value }}
    </p>
    <p
      v-else-if="recipe.data.value === null"
      class="hint"
    >
      Laden…
    </p>
    <template v-else-if="amount !== null">
      <div class="side">
        <img
          v-if="recipe.data.value.has_image"
          class="hero"
          :src="`/api/recipes/${recipe.data.value.id}/image?v=${encodeURIComponent(recipe.data.value.updated_at)}`"
          :alt="`Foto van ${recipe.data.value.title}`"
        >
        <h1>{{ recipe.data.value.title }}</h1>
        <p>
          <a
            class="btn"
            :href="searchUrl([recipe.data.value.title, 'recept'])"
            target="_blank"
            rel="noopener noreferrer"
          >Zoek online</a>
        </p>
        <p
          v-if="recipe.data.value.summary"
          class="hint"
        >
          {{ recipe.data.value.summary }}
        </p>
        <div class="chips">
          <span class="pill">{{ applianceLabels[recipe.data.value.appliance] }}</span>
          <span
            v-if="recipe.data.value.total_minutes !== null"
            class="pill"
          >{{ formatMinutes(recipe.data.value.total_minutes * (recipe.data.value.scale_by === 'weight' ? Math.sqrt(scaleFactor) : 1)) }}</span>
          <span
            v-if="recipe.data.value.temperature_c !== null"
            class="pill"
          >{{ recipe.data.value.temperature_c }} °C</span>
          <span
            v-if="recipe.data.value.heat_source !== null"
            class="pill"
          >{{ heatSourceLabels[recipe.data.value.heat_source] }}</span>
        </div>

        <section
          class="card scaler"
          :class="{ changed }"
          aria-label="Hoeveelheid"
        >
          <div class="top">
            <strong>{{ recipe.data.value.scale_by === 'weight' ? (recipe.data.value.scale_label ?? 'Hoeveelheid') : 'Porties' }}</strong>
            <button
              v-if="changed"
              type="button"
              class="link"
              @click="reset"
            >
              × {{ new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 2 }).format(scaleFactor) }} · terug naar {{ formatAmount(recipe.data.value.scale_by, recipe.data.value.scale_amount) }}
            </button>
          </div>
          <div class="stepper">
            <button
              type="button"
              class="btn"
              aria-label="Minder"
              @click="adjust(-1)"
            >
              −
            </button>
            <output class="amount">{{ formatAmount(recipe.data.value.scale_by, amount) }}</output>
            <button
              type="button"
              class="btn"
              aria-label="Meer"
              @click="adjust(1)"
            >
              +
            </button>
          </div>
          <p class="hint">
            Ingrediënten en tijden rekenen mee. Tijden groeien met de wortel van de factor (vuistregel).
          </p>
        </section>

        <section class="card">
          <h2>Ingrediënten</h2>
          <ul class="ingredients">
            <li
              v-for="(line, index) in recipe.data.value.ingredients"
              :key="index"
            >
              <span>{{ line.name }}<small v-if="line.note"> · {{ line.note }}</small></span>
              <span
                class="qty"
                :class="{ grown: changed && line.scales && line.quantity !== null }"
              >{{ line.quantity === null ? 'naar smaak' : ingredientAmount(line, scaleFactor) }}</span>
            </li>
          </ul>
        </section>

        <WinePicks
          :recipe-id="recipe.data.value.id"
        />
      </div>
      <div class="side">
        <section class="card">
          <h2>Stappen</h2>
          <ol class="steps">
            <li
              v-for="step in recipe.data.value.steps"
              :key="step.position"
            >
              {{ step.body }}
            </li>
          </ol>
        </section>

        <p
          v-if="recipe.data.value.notes"
          class="hint"
        >
          {{ recipe.data.value.notes }}
        </p>
        <p
          v-if="error"
          class="form-error"
          role="alert"
        >
          {{ error }}
        </p>
        <ShoppingSheet
          :recipe="recipe.data.value"
          :scale-factor="scaleFactor"
        />
        <button
          type="button"
          class="btn"
          :disabled="offline"
          @click="archive"
        >
          {{ confirming ? 'Zeker? Tik nogmaals om te archiveren' : 'Archiveren' }}
        </button>
      </div>
      <div class="actionbar">
        <RouterLink
          :to="{ name: 'cook', params: { id: recipe.data.value.id }, query: { n: String(amount) } }"
          class="btn primary grow"
        >
          Start koken
        </RouterLink>
      </div>
    </template>
  </main>
</template>

<style scoped>
/* On a phone the two halves are one column; the order is the same. */
.side {
  display: contents;
}

.hero {
  display: block;
  width: 100%;
  max-height: 260px;
  object-fit: cover;
  border-radius: var(--radius-sm);
  margin-bottom: 12px;
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.scaler.changed {
  background: var(--tone-orange-bg);
  border-color: var(--color-highlight);
}

.top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px;
}

.link {
  border: 0;
  background: none;
  padding: 0;
  color: var(--color-accent);
  font: inherit;
  font-size: var(--text-sm);
  text-align: right;
}

.stepper {
  display: grid;
  grid-template-columns: 56px 1fr 56px;
  align-items: center;
  gap: 8px;
  margin: 10px 0 6px;
}

.stepper .btn {
  font-size: var(--text-2xl);
}

.amount {
  text-align: center;
  font-size: var(--text-2xl);
  font-weight: 700;
}

.ingredients {
  display: flex;
  flex-direction: column;
  margin: 8px 0 0;
  padding: 0;
  list-style: none;
}

.ingredients li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  min-height: 40px;
  align-items: center;
  border-bottom: 1px solid var(--color-border);
}

.ingredients li:last-child {
  border-bottom: 0;
}

.qty {
  flex: none;
  font-weight: 600;
}

.qty.grown {
  color: var(--color-accent);
}

.steps {
  margin: 8px 0 0;
  padding-left: 20px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.grow {
  flex: 1 1 auto;
}

@media (width >= 744px) and (height >= 600px) {
  .recipe {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: start;
    gap: 24px;
  }

  .side {
    display: flex;
    flex-direction: column;
    gap: 14px;
  }

  .hero {
    max-height: 380px;
    margin-bottom: 0;
  }

  .steps {
    gap: 14px;
    font-size: var(--text-lg);
  }
}
</style>
