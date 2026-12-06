<script setup lang="ts">
import { nextTick, ref } from 'vue'

import { createIdea, type Idea } from '@/api/ideas'
import { useSubmit } from '@/composables/useSubmit'

/** One field to capture an idea with just a title (design "Ideeën A"); details come later in the panel. */
const emit = defineEmits<{ created: [idea: Idea] }>()

const title = ref('')
const input = ref<HTMLInputElement | null>(null)
const { attempt, busy, error, fieldError } = useSubmit()

async function onSubmit(): Promise<void> {
  const value = title.value.trim()
  if (value === '') return
  const created = await attempt(() => createIdea({ title: value }))
  if (created === null) return
  title.value = ''
  emit('created', created)
  // Stay in the field: capturing several ideas in a row is the common case.
  await nextTick()
  input.value?.focus()
}
</script>

<template>
  <form
    class="capture card"
    novalidate
    @submit.prevent="onSubmit"
  >
    <input
      id="idea-capture"
      ref="input"
      v-model="title"
      class="input"
      type="text"
      maxlength="200"
      autocomplete="off"
      aria-label="Nieuw idee"
      placeholder="Idee vastleggen…"
      :aria-invalid="fieldError('title') ? 'true' : undefined"
      :aria-describedby="fieldError('title') || error ? 'idea-capture-error' : undefined"
    >
    <button
      type="submit"
      class="btn btn-primary"
      :disabled="busy || title.trim() === ''"
    >
      Vastleggen
    </button>
    <p
      v-if="fieldError('title') || error"
      id="idea-capture-error"
      class="form-error"
      role="alert"
    >
      {{ fieldError('title') ?? error }}
    </p>
  </form>
</template>

<style scoped>
.capture {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  padding: 12px;
}

.capture .input {
  flex: 1 1 240px;
  min-width: 0;
}

.capture .form-error {
  flex-basis: 100%;
  margin: 0;
}
</style>
