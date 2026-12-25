<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import type { Recipe } from '@/api/recipes'
import { fetchLists, sendIngredients, type IngredientsResult } from '@/api/lists'

import { clientFor } from '../client'
import { purchaseAmount } from '../recipes/purchase'
import { ingredientAmount } from '../recipes/scale'
import { offline } from '../state'

/**
 * "Naar lijstje" (ADR 0073): a bottom sheet on the recipe page that puts the ingredients, in the chosen amount, on one
 * of the lists in this app. Staples (salt, oil, ...) and "to taste" lines start unchecked. The button only shows when
 * the account can use the lists and has at least one.
 */
const props = defineProps<{ recipe: Recipe; scaleFactor: number }>()

const client = clientFor('recipes')
const available = ref(false)
const open = ref(false)
interface Choice {
  id: string
  name: string
  open_count: number
}

const lists = ref<Choice[]>([])
const list = ref<string | null>(null)
const picked = ref<boolean[]>([])
const loading = ref(false)
const sending = ref(false)
const error = ref<string | null>(null)
const result = ref<IngredientsResult | null>(null)

const STAPLES = /^(zout|peper|olie|olijfolie|zonnebloemolie|boter|suiker|water|bloem|zwarte peper|zeezout)\b/i

async function load(): Promise<void> {
  const snapshot = await fetchLists(client)
  lists.value = snapshot.lists.map((item) => ({ id: item.id, name: item.name, open_count: item.open_count }))
  if (list.value === null || !lists.value.some((item) => item.id === list.value)) list.value = lists.value[0]?.id ?? null
}

onMounted(async () => {
  try {
    await load()
    available.value = lists.value.length > 0
  } catch {
    available.value = false
  }
})

const lines = computed(() =>
  props.recipe.ingredients.map((line) => ({
    name: line.name,
    amount: line.quantity === null ? 'naar smaak' : ingredientAmount(line, props.scaleFactor),
    quantity: line.quantity === null ? null : line.scales ? line.quantity * props.scaleFactor : line.quantity,
    unit: line.unit,
  })),
)
const chosen = computed(() => picked.value.filter(Boolean).length)

async function show(): Promise<void> {
  open.value = true
  result.value = null
  error.value = null
  picked.value = lines.value.map((line) => line.quantity !== null && !STAPLES.test(line.name.trim()))
  loading.value = true
  try {
    await load()
    if (lists.value.length === 0) error.value = 'Er zijn nog geen lijsten.'
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Lijsten ophalen mislukt.'
  } finally {
    loading.value = false
  }
}

async function send(): Promise<void> {
  if (list.value === null || chosen.value === 0) return
  sending.value = true
  error.value = null
  try {
    const items = lines.value
      .filter((_, index) => picked.value[index])
      .map((line) => ({ name: line.name, ...purchaseAmount(line.name, line.quantity === null ? null : Math.round(line.quantity * 1000) / 1000, line.unit) }))
    result.value = await sendIngredients(list.value, items, props.recipe.title, client)
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Versturen mislukt.'
  } finally {
    sending.value = false
  }
}

function skipped(done: IngredientsResult): number {
  return done.skipped.length
}

/** "Nettorama 3 · Slager 1": how many of the new lines went to each shop. */
function shops(done: IngredientsResult): string {
  const counts = new Map<string, number>()
  for (const shop of Object.values(done.stores)) counts.set(shop, (counts.get(shop) ?? 0) + 1)
  return [...counts].map(([shop, count]) => `${shop} ${String(count)}`).join(' · ')
}
</script>

<template>
  <template v-if="available">
    <button
      type="button"
      class="btn"
      :disabled="offline"
      @click="show"
    >
      Naar lijstje
    </button>

    <div
      v-if="open"
      class="backdrop"
      @click.self="open = false"
    >
      <section
        class="sheet"
        role="dialog"
        aria-modal="true"
        aria-labelledby="lijstje-titel"
      >
        <header>
          <h2 id="lijstje-titel">
            Naar lijstje
          </h2>
          <button
            type="button"
            class="close"
            aria-label="Sluiten"
            @click="open = false"
          >
            ×
          </button>
        </header>

        <p
          v-if="loading"
          class="hint"
        >
          Lijsten laden…
        </p>

        <template v-if="result === null && lists.length > 0">
          <div
            class="chips"
            role="radiogroup"
            aria-label="Lijst"
          >
            <button
              v-for="choice in lists"
              :key="choice.id"
              type="button"
              class="pill"
              role="radio"
              :aria-checked="list === choice.id"
              :class="{ on: list === choice.id }"
              @click="list = choice.id"
            >
              {{ choice.name }} · {{ choice.open_count }}
            </button>
          </div>

          <ul class="lines">
            <li
              v-for="(line, index) in lines"
              :key="index"
            >
              <label>
                <input
                  v-model="picked[index]"
                  type="checkbox"
                >
                <span>{{ line.name }}</span>
                <span class="qty">{{ line.amount }}</span>
              </label>
            </li>
          </ul>
          <p class="hint">
            Zout, olie en "naar smaak" staan standaard uit. Wat al op het lijstje staat, wordt niet dubbel gezet.
          </p>
        </template>

        <p
          v-if="result !== null"
          class="done"
          role="status"
        >
          {{ result.added.length + result.reopened.length }} toegevoegd{{ skipped(result) > 0 ? `, ${skipped(result)} stonden er al` : '' }}.
        </p>
        <p
          v-if="result !== null && shops(result) !== ''"
          class="hint shops"
        >
          {{ shops(result) }}
        </p>
        <p
          v-if="error"
          class="form-error"
          role="alert"
        >
          {{ error }}
        </p>

        <div class="actions">
          <button
            v-if="result === null"
            type="button"
            class="btn primary grow"
            :disabled="sending || offline || list === null || chosen === 0"
            @click="send"
          >
            {{ sending ? 'Versturen…' : `${chosen} naar lijstje` }}
          </button>
          <button
            v-else
            type="button"
            class="btn primary grow"
            @click="open = false"
          >
            Klaar
          </button>
        </div>
      </section>
    </div>
  </template>
</template>

<style scoped>
.backdrop {
  position: fixed;
  inset: 0;
  z-index: 70;
  display: flex;
  align-items: flex-end;
  background: rgb(0 0 0 / 60%);
}

.sheet {
  width: 100%;
  max-height: 85vh;
  overflow-y: auto;
  padding: 16px 16px calc(16px + env(safe-area-inset-bottom));
  border-radius: 16px 16px 0 0;
  background: var(--color-surface);
}

header {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.close {
  min-width: 44px;
  min-height: 44px;
  border: 0;
  background: none;
  color: inherit;
  font-size: 1.6rem;
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 8px 0 12px;
}

.pill.on {
  background: var(--color-accent);
  color: var(--color-accent-text);
}

.lines {
  margin: 0;
  padding: 0;
  list-style: none;
}

.lines label {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
}

.lines .qty {
  margin-left: auto;
  color: var(--color-text-muted);
}

.done {
  font-weight: 600;
}

.actions {
  display: flex;
  margin-top: 12px;
}

@media (width >= 744px) and (height >= 600px) {
  .backdrop {
    align-items: center;
    justify-content: center;
  }

  .sheet {
    max-width: 560px;
    padding-bottom: 16px;
    border-radius: 16px;
  }
}
</style>
