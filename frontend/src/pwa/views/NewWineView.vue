<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { createWine, wineKindLabels, wineKinds, type WineKind } from '@/api/wines'
import { useSubmit } from '@/composables/useSubmit'

import { clientFor } from '../client'
import { parseDutchNumber } from '../number'
import { shrinkPhoto } from '../recipes/photo'
import { offline, useDirty } from '../state'

/**
 * A wine added by hand (ADR 0070): a photo from the phone camera or library and a few facts. Claude fills in the taste
 * profile later, from sources on the internet. The photo is shrunk on the phone before it is uploaded.
 */
const client = clientFor('recipes')
const router = useRouter()
const { busy, error, fieldError, attempt } = useSubmit()

const name = ref('')
const kind = ref<WineKind | null>(null)
const vintage = ref('')
const producer = ref('')
const bottles = ref('1')
const price = ref('')
const photo = ref<string | null>(null)
const photoBusy = ref(false)
const photoError = ref<string | null>(null)
const tried = ref(false)

const preview = computed(() => (photo.value === null ? null : `data:image/jpeg;base64,${photo.value}`))
const missing = computed(() => (name.value.trim() === '' ? 'Geef de wijn een naam.' : kind.value === null ? 'Kies wat voor wijn het is.' : null))
/** A price that is not a number is said at the field; saving without it would lose it unnoticed. */
const euros = computed(() => parseDutchNumber(price.value))
const priceError = computed(() => (price.value.trim() !== '' && (euros.value === null || euros.value < 0) ? 'Vul een bedrag in, bijvoorbeeld 12,50.' : (fieldError('price_cents') ?? null)))
useDirty(() => name.value.trim() !== '' || photo.value !== null)

async function choosePhoto(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file === undefined) return
  photoBusy.value = true
  photoError.value = null
  try {
    photo.value = await shrinkPhoto(file)
  } catch {
    photo.value = null
    photoError.value = 'Deze foto kon niet worden gelezen. Kies een jpg, png of webp.'
  } finally {
    photoBusy.value = false
    input.value = ''
  }
}

/** Only what was filled in goes to the server. */
function payload(): Record<string, unknown> {
  const body: Record<string, unknown> = { name: name.value.trim(), kind: kind.value, bottles: Math.max(0, Math.round(Number(bottles.value) || 0)) }
  if (vintage.value.trim() !== '') body.vintage = Number(vintage.value)
  if (producer.value.trim() !== '') body.producer = producer.value.trim()
  if (euros.value !== null) body.price_cents = Math.round(euros.value * 100)
  if (photo.value !== null) body.image = photo.value
  return body
}

async function save(): Promise<void> {
  tried.value = true
  if (missing.value !== null || (price.value.trim() !== '' && (euros.value === null || euros.value < 0))) return
  const wine = await attempt(() => createWine(payload(), client))
  if (wine === null) return
  name.value = ''
  photo.value = null
  await router.replace({ name: 'wine', params: { id: wine.id } })
}
</script>

<template>
  <main class="page with-actionbar">
    <h1>Wijn toevoegen</h1>
    <p class="hint">
      Een foto van de fles helpt je de wijn later te herkennen. Vraag daarna aan Claude om de smaak op te zoeken.
    </p>
    <section class="card">
      <img
        v-if="preview"
        class="hero"
        :src="preview"
        alt="Gekozen foto"
      >
      <label
        class="btn photo-pick"
        for="w-photo"
      >{{ photoBusy ? 'Foto verkleinen…' : preview ? 'Andere foto' : 'Maak of kies een foto' }}</label>
      <input
        id="w-photo"
        class="sr"
        data-layout-ignore
        type="file"
        accept="image/jpeg,image/png,image/webp,image/heic"
        :disabled="photoBusy"
        @change="choosePhoto"
      >
      <p
        v-if="photoError"
        class="form-error"
        role="alert"
      >
        {{ photoError }}
      </p>
    </section>
    <section class="card">
      <div>
        <label for="w-name">Naam</label>
        <input
          id="w-name"
          v-model="name"
          class="input"
          maxlength="200"
        >
        <p
          v-if="fieldError('name')"
          class="form-error"
        >
          {{ fieldError('name') }}
        </p>
      </div>
      <div>
        <span
          id="w-kind"
          class="label"
        >Soort</span>
        <div
          class="segmented"
          role="group"
          aria-labelledby="w-kind"
        >
          <button
            v-for="option in wineKinds"
            :key="option"
            type="button"
            :aria-pressed="kind === option"
            @click="kind = option"
          >
            {{ wineKindLabels[option] }}
          </button>
        </div>
      </div>
      <div>
        <label for="w-producer">Producent (mag leeg)</label>
        <input
          id="w-producer"
          v-model="producer"
          class="input"
          maxlength="200"
        >
      </div>
      <div>
        <label for="w-vintage">Jaargang (mag leeg)</label>
        <input
          id="w-vintage"
          v-model="vintage"
          class="input"
          inputmode="numeric"
          maxlength="4"
        >
        <p
          v-if="fieldError('vintage')"
          class="form-error"
        >
          {{ fieldError('vintage') }}
        </p>
      </div>
      <div>
        <label for="w-bottles">Flessen in de kelder (0 als je hem alleen gedronken hebt)</label>
        <input
          id="w-bottles"
          v-model="bottles"
          class="input"
          inputmode="numeric"
          maxlength="3"
        >
      </div>
      <div>
        <label for="w-price">Prijs per fles in euro (mag leeg)</label>
        <input
          id="w-price"
          v-model="price"
          class="input"
          inputmode="decimal"
          maxlength="14"
          :aria-invalid="tried && priceError ? 'true' : undefined"
          :aria-describedby="tried && priceError ? 'w-price-error' : undefined"
        >
        <p
          v-if="tried && priceError"
          id="w-price-error"
          class="form-error"
        >
          {{ priceError }}
        </p>
      </div>
    </section>
    <p
      v-if="tried && missing"
      class="form-error"
      role="alert"
    >
      {{ missing }}
    </p>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <div class="actionbar">
      <button
        type="button"
        class="btn primary grow"
        :disabled="busy || offline || photoBusy"
        @click="save"
      >
        {{ busy ? 'Opslaan…' : 'Wijn opslaan' }}
      </button>
    </div>
  </main>
</template>

<style scoped>
.card > div + div {
  margin-top: 14px;
}

.hero {
  display: block;
  width: 100%;
  max-height: 240px;
  margin-bottom: 8px;
  border-radius: var(--radius-md);
  object-fit: cover;
}

.photo-pick {
  width: 100%;
}

.sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}
</style>
