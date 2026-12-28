<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchRecipesForWine, fetchWine, impressionLabels, impressions, openBottle, rateWine, uploadWinePhoto, verdictLabels, verdicts, wineKindLabels, type Impression, type Verdict, type Wine } from '@/api/wines'

import { clientFor } from '../client'
import { reloadAll, useLive } from '../live'
import { shrinkPhoto } from '../recipes/photo'
import { offline } from '../state'
import TraitBars from '../wine/TraitBars.vue'
import { drinkText, euros, matchReason, searchUrl } from '../wine/text'

/**
 * One wine (ADR 0066): the taste profile in plain words, the owner's verdict with one tap, "Fles openen" and the recipes
 * that fit. The verdict is the base of "Mijn smaak".
 */
const props = defineProps<{ id: string }>()
const client = clientFor('recipes')
const wine = useLive(() => fetchWine(props.id, client))
const recipes = useLive(() => fetchRecipesForWine(props.id, client))

const error = ref<string | null>(null)
const confirming = ref(false)
const saved = ref<Wine | null>(null)

/** The wine as shown: what we just saved wins until a newer load arrives. */
const shown = computed<Wine | null>(() => {
  const fresh = wine.data.value
  const mine = saved.value
  return mine !== null && (fresh === null || mine.updated_at >= fresh.updated_at) ? mine : fresh
})

async function run(action: () => Promise<Wine>, failure: string): Promise<void> {
  error.value = null
  try {
    saved.value = await action()
    void reloadAll()
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : failure
  }
}

const photoBusy = ref(false)

/** A photo from the camera or library, shrunk on the phone; it replaces the old photo of this wine. */
async function choosePhoto(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file === undefined) return
  photoBusy.value = true
  try {
    const image = await shrinkPhoto(file)
    await run(() => uploadWinePhoto(props.id, image, client), 'Foto opslaan mislukt.')
  } catch {
    error.value = 'Deze foto kon niet worden gelezen. Kies een jpg, png of webp.'
  } finally {
    photoBusy.value = false
    input.value = ''
  }
}

function choose(verdict: Verdict): Promise<void> {
  const loaded = shown.value
  return run(() => rateWine(props.id, { verdict, would_rebuy: loaded?.would_rebuy ?? null, impressions: loaded?.impressions ?? [] }, client), 'Opslaan mislukt.')
}

function toggleRebuy(): Promise<void> {
  const loaded = shown.value
  if (loaded === null || loaded.verdict === null) return Promise.resolve()
  return run(() => rateWine(props.id, { verdict: loaded.verdict ?? 'ok', would_rebuy: loaded.would_rebuy !== true, impressions: loaded.impressions }, client), 'Opslaan mislukt.')
}

function toggleImpression(word: Impression): Promise<void> {
  const loaded = shown.value
  if (loaded === null || loaded.verdict === null) return Promise.resolve()
  const next = loaded.impressions.includes(word) ? loaded.impressions.filter((candidate) => candidate !== word) : [...loaded.impressions, word]
  return run(() => rateWine(props.id, { verdict: loaded.verdict ?? 'ok', would_rebuy: loaded.would_rebuy, impressions: next }, client), 'Opslaan mislukt.')
}

/** The site a source link points to; the link itself is https only (the server checks it). */
function host(source: string): string {
  try {
    return new URL(source).hostname
  } catch {
    return source
  }
}

async function open(): Promise<void> {
  if (!confirming.value) {
    confirming.value = true
    return
  }
  confirming.value = false
  await run(() => openBottle(props.id, client), 'Fles openen mislukt.')
}
</script>

<template>
  <main class="page with-actionbar">
    <p
      v-if="wine.error.value && shown === null"
      class="form-error"
      role="alert"
    >
      {{ wine.error.value }}
    </p>
    <p
      v-else-if="shown === null"
      class="hint"
    >
      Laden…
    </p>
    <template v-else>
          <img
            v-if="shown.image.status === 'ready'"
            class="bottle"
            :src="`/api/wines/${shown.id}/image?v=${encodeURIComponent(shown.updated_at)}`"
            :alt="`Fles ${shown.name}`"
          >
          <h1>{{ shown.name }}{{ shown.vintage === null ? '' : ` ${shown.vintage}` }}</h1>
          <p class="hint">
            {{ [shown.producer, [shown.region, shown.country].filter((part) => part).join(', '), shown.grapes.join(', ')].filter((part) => part).join(' · ') }}
          </p>
          <div class="chips">
            <span class="pill">{{ wineKindLabels[shown.kind] }}</span>
            <span
              class="pill"
              :class="{ hot: shown.bottles > 0 }"
            >{{ shown.bottles }} {{ shown.bottles === 1 ? 'fles' : 'flessen' }}</span>
            <span
              v-if="shown.alcohol_pct !== null"
              class="pill"
            >{{ String(shown.alcohol_pct).replace('.', ',') }}%</span>
            <span
              v-if="shown.price_cents !== null"
              class="pill"
            >{{ euros(shown.price_cents) }} per fles{{ shown.estimated.includes('price_cents') ? ' (geschat)' : '' }}</span>
            <span
              v-if="shown.price_cents !== null && shown.bottles > 1"
              class="pill"
            >{{ euros(shown.price_cents * shown.bottles) }} samen</span>
            <span
              v-if="shown.serving_temp_c !== null"
              class="pill"
            >{{ shown.serving_temp_c }} °C</span>
            <span
              v-if="shown.location"
              class="pill"
            >{{ shown.location }}</span>
          </div>
          <p
            v-if="drinkText(shown.drink_status, shown.drink_from, shown.drink_until)"
            class="hint"
          >
            {{ drinkText(shown.drink_status, shown.drink_from, shown.drink_until) }}{{ shown.estimated.includes('drink_until') || shown.estimated.includes('drink_from') ? ' (geschat)' : '' }}
          </p>

          <section class="card">
            <h2>Hoe vond je hem?</h2>
            <div
              class="segmented"
              role="group"
              aria-label="Oordeel"
            >
              <button
                v-for="verdict in verdicts"
                :key="verdict"
                type="button"
                :aria-pressed="shown.verdict === verdict"
                :disabled="offline"
                @click="choose(verdict)"
              >
                {{ verdictLabels[verdict] }}
              </button>
            </div>
            <template v-if="shown.verdict !== null">
              <div class="chips pad">
                <button
                  type="button"
                  class="chip"
                  :aria-pressed="shown.would_rebuy === true"
                  :disabled="offline"
                  @click="toggleRebuy"
                >
                  Zou ik weer kopen
                </button>
                <button
                  v-for="word in impressions"
                  :key="word"
                  type="button"
                  class="chip"
                  :aria-pressed="shown.impressions.includes(word)"
                  :disabled="offline"
                  @click="toggleImpression(word)"
                >
                  {{ impressionLabels[word] }}
                </button>
              </div>
              <p class="hint">
                Kies de woorden die kloppen, mag leeg.
              </p>
            </template>
          </section>

          <section class="card">
            <h2>Smaak</h2>
            <TraitBars :wine="shown" />
            <p
              v-if="shown.aromas.length > 0"
              class="hint pad"
            >
              Je ruikt of proeft: {{ shown.aromas.join(', ') }}.
            </p>
            <p
              v-if="shown.tasting_notes"
              class="hint"
            >
              {{ shown.tasting_notes }}
            </p>
          </section>

          <section
            v-if="shown.pairs_with || (recipes.data.value?.matches.length ?? 0) > 0"
            class="card"
          >
            <h2>Past bij</h2>
            <p
              v-if="shown.pairs_with"
              class="hint"
            >
              {{ shown.pairs_with }}
            </p>
            <ul class="list">
              <li
                v-for="pick in recipes.data.value?.matches.slice(0, 5) ?? []"
                :key="pick.recipe.id"
              >
                <RouterLink
                  :to="{ name: 'recipe', params: { id: pick.recipe.id } }"
                  class="row"
                >
                  <span class="grow">
                    <span class="title">{{ pick.recipe.title }}</span>
                    <span class="meta">{{ matchReason(pick.match) }}</span>
                  </span>
                  <span class="pill hot">{{ pick.match.score }}%</span>
                </RouterLink>
              </li>
            </ul>
          </section>

          <p
            v-if="shown.notes"
            class="hint"
          >
            {{ shown.notes }}
          </p>
          <ul
            v-if="shown.sources.length > 0"
            class="sources"
          >
            <li
              v-for="source in shown.sources"
              :key="source"
            >
              <a
                :href="source"
                target="_blank"
                rel="noopener noreferrer"
              >{{ host(source) }}</a>
            </li>
          </ul>
          <p
            v-if="error"
            class="form-error"
            role="alert"
          >
            {{ error }}
          </p>

          <div class="actionbar">
            <label
              class="btn"
              :class="{ disabled: offline || photoBusy }"
              for="wine-photo"
            >{{ photoBusy ? 'Foto opslaan…' : shown.image.status === 'ready' ? 'Andere foto' : '+ Foto' }}</label>
            <input
              id="wine-photo"
              class="sr"
              data-layout-ignore
              type="file"
              accept="image/jpeg,image/png,image/webp,image/heic"
              :disabled="offline || photoBusy"
              @change="choosePhoto"
            >
            <a
              class="btn"
              :href="searchUrl([shown.name, shown.vintage, shown.producer, 'wijn'])"
              target="_blank"
              rel="noopener noreferrer"
            >Zoek online</a>
            <button
              type="button"
              class="btn primary grow"
              :disabled="offline || shown.bottles === 0"
              @click="open"
            >
              {{ shown.bottles === 0 ? 'Geen fles meer' : confirming ? 'Zeker? Tik nogmaals om te openen' : 'Fles openen' }}
            </button>
          </div>
    </template>
  </main>
</template>

<style scoped>
.sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}

.btn.disabled {
  opacity: 0.5;
  pointer-events: none;
}

.bottle {
  display: block;
  max-width: 100%;
  max-height: 220px;
  margin: 0 auto 12px;
  object-fit: contain;
  border-radius: var(--radius-sm);
}

.chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.pad {
  margin-top: 10px;
}

.chip {
  min-height: 36px;
  padding: 0 12px;
  border: 1px solid var(--color-border-strong);
  border-radius: var(--radius-pill);
  background: var(--color-surface);
  color: var(--color-text);
  font: inherit;
  font-size: var(--text-sm);
}

.chip[aria-pressed='true'] {
  background: var(--color-highlight);
  border-color: var(--color-highlight);
  font-weight: 600;
}

.sources {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  margin: 0;
  padding: 0;
  list-style: none;
  font-size: var(--text-sm);
}

.btn.grow {
  flex: 1 1 auto;
}
</style>
