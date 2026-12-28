<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { appliances, applianceLabels, createRecipe, heatSources, heatSourceLabels } from '@/api/recipes'
import { useSubmit } from '@/composables/useSubmit'

import { clientFor } from '../client'
import { emptyDraft, emptyIngredient, emptyStep, problems, toPayload, wizardSteps } from '../recipes/draft'
import { shrinkPhoto } from '../recipes/photo'
import { scrollToTop } from '../scroll'
import { offline, useDirty } from '../state'

/**
 * A recipe written by hand, in four steps (Basis, Ingrediënten, Stappen, Foto). Owner only: the recipes account has no
 * link to this screen and the server refuses the call. The photo is shrunk on the phone and uploaded, or given as a link.
 */
const client = clientFor('recipes')
const router = useRouter()
const draft = ref(emptyDraft())
const step = ref(0)
const tried = ref(false)
const photoBusy = ref(false)
const photoError = ref<string | null>(null)
const { busy, error, fieldError, attempt } = useSubmit()

const issues = computed(() => problems(draft.value))
const last = wizardSteps.length - 1
const preview = computed(() => (draft.value.photo === null ? null : `data:image/jpeg;base64,${draft.value.photo}`))
const touched = computed(() => draft.value.title.trim() !== '' || draft.value.ingredients.some((line) => line.name.trim() !== '') || draft.value.steps.some((line) => line.body.trim() !== ''))
useDirty(() => touched.value)

function next(): void {
  tried.value = true
  if ((issues.value[step.value]?.length ?? 0) > 0) return
  tried.value = false
  step.value = Math.min(last, step.value + 1)
  scrollToTop()
}

function previous(): void {
  tried.value = false
  step.value = Math.max(0, step.value - 1)
  scrollToTop()
}

async function choosePhoto(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (file === undefined) return
  photoBusy.value = true
  photoError.value = null
  try {
    draft.value.photo = await shrinkPhoto(file)
  } catch {
    draft.value.photo = null
    photoError.value = 'Deze foto kon niet worden gelezen. Kies een jpg, png of webp.'
  } finally {
    photoBusy.value = false
    input.value = ''
  }
}

async function save(): Promise<void> {
  tried.value = true
  const firstProblem = issues.value.findIndex((list) => list.length > 0)
  if (firstProblem !== -1) {
    step.value = firstProblem
    return
  }
  const recipe = await attempt(() => createRecipe(toPayload(draft.value), client))
  if (recipe === null) return
  draft.value = emptyDraft()
  await router.replace({ name: 'recipe', params: { id: recipe.id } })
}
</script>

<template>
  <main class="page with-actionbar">
    <div
      class="progress"
      role="img"
      :aria-label="`Stap ${step + 1} van ${wizardSteps.length}`"
    >
      <i
        v-for="(name, index) in wizardSteps"
        :key="name"
        :class="{ on: index <= step }"
      />
    </div>
    <h1>{{ wizardSteps[step] }}</h1>

    <form
      class="form"
      novalidate
      @submit.prevent="step === last ? save() : next()"
    >
      <template v-if="step === 0">
        <div>
          <label for="r-title">Titel</label>
          <input
            id="r-title"
            v-model="draft.title"
            class="input"
            maxlength="200"
          >
          <p
            v-if="fieldError('title')"
            class="form-error"
          >
            {{ fieldError('title') }}
          </p>
        </div>
        <div>
          <label for="r-appliance">Apparaat</label>
          <select
            id="r-appliance"
            v-model="draft.appliance"
            class="input"
          >
            <option
              v-for="appliance in appliances"
              :key="appliance"
              :value="appliance"
            >
              {{ applianceLabels[appliance] }}
            </option>
          </select>
        </div>
        <div
          class="segmented"
          role="group"
          aria-label="Rekenen op"
        >
          <button
            type="button"
            :aria-pressed="draft.scaleBy === 'servings'"
            @click="draft.scaleBy = 'servings'"
          >
            Porties
          </button>
          <button
            type="button"
            :aria-pressed="draft.scaleBy === 'weight'"
            @click="draft.scaleBy = 'weight'"
          >
            Gewicht vlees
          </button>
        </div>
        <div class="two">
          <div>
            <label for="r-amount">{{ draft.scaleBy === 'weight' ? 'Gewicht (gram)' : 'Porties' }}</label>
            <input
              id="r-amount"
              v-model="draft.scaleAmount"
              class="input"
              inputmode="numeric"
            >
          </div>
          <div v-if="draft.scaleBy === 'weight'">
            <label for="r-label">Waarvan</label>
            <input
              id="r-label"
              v-model="draft.scaleLabel"
              class="input"
              maxlength="100"
              placeholder="varkensschouder"
            >
          </div>
        </div>
        <div class="two">
          <div>
            <label for="r-minutes">Totale tijd (min)</label>
            <input
              id="r-minutes"
              v-model="draft.totalMinutes"
              class="input"
              inputmode="numeric"
            >
          </div>
          <div>
            <label for="r-temp">Temperatuur (°C)</label>
            <input
              id="r-temp"
              v-model="draft.temperature"
              class="input"
              inputmode="numeric"
            >
          </div>
        </div>
        <div>
          <label for="r-heat">Warmtebron (optioneel)</label>
          <select
            id="r-heat"
            v-model="draft.heatSource"
            class="input"
          >
            <option value="">
              Geen
            </option>
            <option
              v-for="source in heatSources"
              :key="source"
              :value="source"
            >
              {{ heatSourceLabels[source] }}
            </option>
          </select>
        </div>
        <div>
          <label for="r-summary">Korte omschrijving (optioneel)</label>
          <textarea
            id="r-summary"
            v-model="draft.summary"
            class="input"
            maxlength="2000"
          />
        </div>
      </template>

      <template v-else-if="step === 1">
        <p class="hint">
          Hoeveelheden voor {{ draft.scaleBy === 'weight' ? `${draft.scaleAmount} g ${draft.scaleLabel}` : `${draft.scaleAmount} porties` }}. De app rekent ze om.
        </p>
        <fieldset
          v-for="(line, index) in draft.ingredients"
          :key="index"
          class="card line"
        >
          <legend class="sr">
            Ingrediënt {{ index + 1 }}
          </legend>
          <input
            v-model="line.name"
            class="input"
            maxlength="200"
            placeholder="Naam"
            :aria-label="`Naam ingrediënt ${index + 1}`"
          >
          <div class="three">
            <input
              v-model="line.quantity"
              class="input"
              inputmode="decimal"
              placeholder="Hoeveelheid"
              :aria-label="`Hoeveelheid ingrediënt ${index + 1}`"
            >
            <input
              v-model="line.unit"
              class="input"
              maxlength="20"
              placeholder="g, el, ..."
              :aria-label="`Eenheid ingrediënt ${index + 1}`"
            >
            <input
              v-model="line.step"
              class="input"
              inputmode="numeric"
              placeholder="Bij stap"
              :aria-label="`Gebruikt in stap, ingrediënt ${index + 1}`"
            >
          </div>
          <button
            v-if="draft.ingredients.length > 1"
            type="button"
            class="link"
            @click="draft.ingredients.splice(index, 1)"
          >
            Verwijder
          </button>
        </fieldset>
        <button
          type="button"
          class="btn"
          @click="draft.ingredients.push(emptyIngredient())"
        >
          + Ingrediënt
        </button>
      </template>

      <template v-else-if="step === 2">
        <p class="hint">
          Eén stap per kaart. Timer, vuurstand en "klaar als" zijn optioneel. Zonder tekening toont de app een icoon.
        </p>
        <fieldset
          v-for="(line, index) in draft.steps"
          :key="index"
          class="card line"
        >
          <legend class="num">
            {{ index + 1 }}
          </legend>
          <textarea
            v-model="line.body"
            class="input"
            maxlength="3000"
            placeholder="Wat doe je?"
            :aria-label="`Tekst stap ${index + 1}`"
          />
          <div class="three">
            <input
              v-model="line.timerMinutes"
              class="input"
              inputmode="decimal"
              placeholder="Timer (min)"
              :aria-label="`Timer in minuten stap ${index + 1}`"
            >
            <input
              v-model="line.heatLevel"
              class="input"
              inputmode="numeric"
              placeholder="Stand 1-9"
              :aria-label="`Vuurstand stap ${index + 1}`"
            >
            <input
              v-model="line.temperature"
              class="input"
              inputmode="numeric"
              placeholder="°C"
              :aria-label="`Temperatuur stap ${index + 1}`"
            >
          </div>
          <input
            v-model="line.doneWhen"
            class="input"
            maxlength="300"
            placeholder="Klaar als… (optioneel)"
            :aria-label="`Klaar als stap ${index + 1}`"
          >
          <button
            v-if="draft.steps.length > 1"
            type="button"
            class="link"
            @click="draft.steps.splice(index, 1)"
          >
            Verwijder
          </button>
        </fieldset>
        <button
          type="button"
          class="btn"
          @click="draft.steps.push(emptyStep())"
        >
          + Stap
        </button>
      </template>

      <template v-else>
        <div
          class="segmented"
          role="group"
          aria-label="Foto"
        >
          <button
            type="button"
            :aria-pressed="draft.photoMode === 'upload'"
            @click="draft.photoMode = 'upload'"
          >
            Foto kiezen
          </button>
          <button
            type="button"
            :aria-pressed="draft.photoMode === 'link'"
            @click="draft.photoMode = 'link'"
          >
            Link plakken
          </button>
        </div>
        <div v-if="draft.photoMode === 'upload'">
          <img
            v-if="preview"
            class="hero"
            :src="preview"
            alt="Gekozen foto"
          >
          <label
            class="btn photo-pick"
            for="r-photo"
          >{{ photoBusy ? 'Foto verkleinen…' : preview ? 'Andere foto' : 'Maak of kies een foto' }}</label>
          <input
            id="r-photo"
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
        </div>
        <div v-else>
          <label for="r-url">Link naar de foto (https)</label>
          <input
            id="r-url"
            v-model="draft.photoUrl"
            class="input"
            type="url"
            inputmode="url"
            placeholder="https://"
          >
          <p class="hint">
            De server haalt de foto op; dat duurt even.
          </p>
        </div>

        <section class="card">
          <h2>Controle</h2>
          <p><strong>{{ draft.title }}</strong> · {{ applianceLabels[draft.appliance] }}</p>
          <p class="hint">
            {{ draft.ingredients.filter((line) => line.name.trim() !== '').length }} ingrediënten · {{ draft.steps.filter((line) => line.body.trim() !== '').length }} stappen
          </p>
        </section>
      </template>

      <ul
        v-if="tried && (issues[step]?.length ?? 0) > 0"
        class="problems"
        role="alert"
      >
        <li
          v-for="issue in issues[step]"
          :key="issue"
        >
          {{ issue }}
        </li>
      </ul>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="offline"
        class="hint"
      >
        Je bent offline. Opslaan kan pas met verbinding.
      </p>
    </form>

    <div class="actionbar">
      <button
        v-if="step > 0"
        type="button"
        class="btn"
        @click="previous"
      >
        Terug
      </button>
      <button
        v-if="step < last"
        type="button"
        class="btn primary grow"
        @click="next"
      >
        Volgende: {{ (wizardSteps[step + 1] ?? '').toLowerCase() }}
      </button>
      <button
        v-else
        type="button"
        class="btn primary grow"
        :disabled="busy || offline || photoBusy"
        @click="save"
      >
        Recept opslaan
      </button>
    </div>
  </main>
</template>

<style scoped>
.progress {
  display: flex;
  gap: 6px;
}

.progress i {
  flex: 1;
  height: 5px;
  border-radius: 3px;
  background: var(--color-border-strong);
}

.progress i.on {
  background: var(--color-accent);
}

.two {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.three {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 6px;
}

.line {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
}

.num {
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  padding: 0;
  border-radius: 50%;
  background: var(--color-highlight);
  font-size: var(--text-sm);
  font-weight: 700;
}

.grow {
  flex: 1 1 auto;
}

.link {
  align-self: flex-start;
  min-height: 44px;
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-accent);
  font: inherit;
  font-weight: 600;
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

.problems {
  margin: 0;
  padding: 10px 14px 10px 30px;
  border-radius: var(--radius-sm);
  background: var(--color-highlight);
  font-size: var(--text-md);
}
</style>
