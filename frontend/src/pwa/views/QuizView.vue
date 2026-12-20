<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchQuiz, saveQuiz, type QuizAnswers } from '@/api/wines'

import { clientFor } from '../client'
import { useLive } from '../live'
import { offline } from '../state'

/**
 * The taste quiz (ADR 0068): eight short questions about food and drink he knows, no wine words. The answers give a
 * starting profile on "Mijn smaak" until enough wines have a verdict.
 */
const client = clientFor('recipes')
const router = useRouter()
const quiz = useLive(() => fetchQuiz(client))
const answers = ref<QuizAnswers>({})
const saving = ref(false)
const error = ref<string | null>(null)

// The saved answers fill the form once, so doing the quiz again starts from the last time.
watch(
  () => quiz.data.value,
  (loaded, before) => {
    if (loaded !== null && before === null && loaded.answers !== null) answers.value = { ...loaded.answers }
  },
  { immediate: true },
)

const answered = computed(() => Object.values(answers.value).filter((value) => value.length !== 0).length)

function chosen(id: string, option: string): boolean {
  const value = answers.value[id]
  return Array.isArray(value) ? value.includes(option) : value === option
}

function choose(id: string, option: string, multiple: boolean): void {
  const current = answers.value[id]
  if (!multiple) {
    answers.value = { ...answers.value, [id]: option }
    return
  }
  const list = Array.isArray(current) ? current : []
  answers.value = { ...answers.value, [id]: list.includes(option) ? list.filter((item) => item !== option) : [...list, option] }
}

async function save(): Promise<void> {
  saving.value = true
  error.value = null
  try {
    const clean = Object.fromEntries(Object.entries(answers.value).filter(([, value]) => value.length !== 0))
    await saveQuiz(clean, client)
    await router.push({ name: 'taste' })
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.message : 'Opslaan lukte niet. Probeer het opnieuw.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <main class="page">
    <h1>Smaakquiz</h1>
    <p class="hint">
      Acht korte vragen over eten en drinken. Geen wijnkennis nodig: er is geen goed of fout.
    </p>
    <p
      v-if="quiz.error.value && quiz.data.value === null"
      class="form-error"
      role="alert"
    >
      {{ quiz.error.value }}
    </p>
    <p
      v-else-if="quiz.data.value === null"
      class="hint"
    >
      Laden…
    </p>
    <template v-else>
      <section
        v-for="question in quiz.data.value.questions"
        :key="question.id"
        class="card"
      >
        <h2>{{ question.text }}</h2>
        <div
          class="options"
          role="group"
          :aria-label="question.text"
        >
          <button
            v-for="option in question.options"
            :key="option.id"
            type="button"
            class="btn option"
            :class="{ chosen: chosen(question.id, option.id) }"
            :aria-pressed="chosen(question.id, option.id)"
            @click="choose(question.id, option.id, question.multiple)"
          >
            {{ option.label }}
          </button>
        </div>
      </section>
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
          :disabled="offline || saving || answered === 0"
          @click="save"
        >
          {{ saving ? 'Opslaan…' : `Opslaan (${answered} van ${quiz.data.value.questions.length} beantwoord)` }}
        </button>
      </div>
    </template>
  </main>
</template>

<style scoped>
.options {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.option {
  justify-content: flex-start;
  text-align: left;
}

.option.chosen {
  background: var(--color-highlight);
  border-color: var(--color-accent);
}
</style>
