<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { addScreenshot, type ReportDetail } from '@/api/reports'
import { useSubmit } from '@/composables/useSubmit'

import { imagesFromClipboard, MAX_TOTAL_BYTES, readAsBase64, screenshotProblem } from './screenshots'

/**
 * Adds a screenshot to an open report (ADR 0040): choose a file, or paste one with Ctrl+V anywhere on the report. A
 * short description says what is on it. Shown to the reporter and the owner while the report is not closed.
 */
const props = defineProps<{ reportId: string; remaining: number }>()
const emit = defineEmits<{ changed: [report: ReportDetail] }>()

const file = ref<File | null>(null)
const preview = ref<string | null>(null)
const description = ref('')
const fileError = ref<string | null>(null)
const input = ref<HTMLInputElement | null>(null)
const { busy, error, fieldError, attempt } = useSubmit()

const fileName = computed(() => (file.value === null ? null : file.value.name || 'Geplakte afbeelding'))

function choose(chosen: File | null): void {
  if (preview.value !== null) URL.revokeObjectURL(preview.value)
  file.value = chosen
  preview.value = chosen === null ? null : URL.createObjectURL(chosen)
  fileError.value = chosen === null ? null : screenshotProblem([chosen])
  if (chosen !== null && fileError.value === null && chosen.size > MAX_TOTAL_BYTES) fileError.value = 'Hoogstens 5 MB.'
}

function onFile(event: Event): void {
  const target = event.target instanceof HTMLInputElement ? event.target : null
  choose(target?.files?.[0] ?? null)
}

/** Ctrl+V of an image anywhere on the page while the report is open; a text paste goes through as usual. */
function onPaste(event: ClipboardEvent): void {
  const images = imagesFromClipboard(event)
  if (images.length === 0) return
  event.preventDefault()
  choose(images[0] ?? null)
}

onMounted(() => {
  window.addEventListener('paste', onPaste)
})
onBeforeUnmount(() => {
  window.removeEventListener('paste', onPaste)
  if (preview.value !== null) URL.revokeObjectURL(preview.value)
})

function reset(): void {
  choose(null)
  description.value = ''
  if (input.value !== null) input.value.value = ''
}

async function onSubmit(): Promise<void> {
  if (file.value === null || fileError.value !== null) return
  let image: string
  try {
    image = await readAsBase64(file.value)
  } catch {
    fileError.value = 'De afbeelding kon niet worden gelezen. Kies hem opnieuw.'
    return
  }
  const text = description.value.trim()
  const updated = await attempt(() => addScreenshot(props.reportId, image, text === '' ? null : text))
  if (updated !== null) {
    reset()
    emit('changed', updated)
  }
}
</script>

<template>
  <form
    class="form add-shot"
    aria-labelledby="add-shot-heading"
    @submit.prevent="onSubmit"
  >
    <h3 id="add-shot-heading">
      Schermafbeelding toevoegen
    </h3>
    <p class="hint">
      Kies een bestand of plak een schermafbeelding met Ctrl+V (png, jpg of webp, max. 5 MB). Nog {{ props.remaining }} mogelijk.
    </p>
    <div class="pick">
      <label
        class="btn"
        for="add-shot-file"
      >Bestand kiezen</label>
      <input
        id="add-shot-file"
        ref="input"
        type="file"
        accept="image/png,image/jpeg,image/webp"
        class="visually-hidden"
        @change="onFile"
      >
      <span
        v-if="fileName"
        class="name"
      >{{ fileName }}</span>
    </div>
    <img
      v-if="preview"
      :src="preview"
      alt="Voorbeeld van de gekozen schermafbeelding"
      class="preview"
    >
    <p
      v-if="fileError ?? fieldError('image')"
      class="field-error"
      role="alert"
    >
      {{ fileError ?? fieldError('image') }}
    </p>
    <template v-if="file">
      <label for="add-shot-description">Wat staat erop? (één zin)</label>
      <input
        id="add-shot-description"
        v-model="description"
        class="input"
        maxlength="200"
      >
    </template>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <div v-if="file">
      <button
        type="submit"
        class="btn btn-primary"
        :disabled="busy || fileError !== null"
      >
        Toevoegen
      </button>
    </div>
  </form>
</template>

<style scoped>
h3 {
  margin: 0;
  font-size: var(--text-md);
}

.pick {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

.pick .btn {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  cursor: pointer;
}

.name {
  font-size: var(--text-md);
  overflow-wrap: anywhere;
}

.preview {
  display: block;
  max-width: 100%;
  max-height: 240px;
  border-radius: var(--radius-sm);
  object-fit: contain;
  background: var(--color-column);
}
</style>
