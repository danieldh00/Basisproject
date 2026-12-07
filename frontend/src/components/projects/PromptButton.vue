<script setup lang="ts">
import { nextTick, ref } from 'vue'

import type { Project } from '@/api/projects'
import type { Task, TaskSection } from '@/api/tasks'

import { buildProjectPrompt } from './prompt'

/**
 * "Prompt genereren" (P1c): copies the project and its tasks as a Markdown prompt. When the clipboard is
 * unavailable (no permission, insecure context) the prompt appears selected in a text field to copy by hand.
 * The root uses `display: contents`, so the button sits in the parent's header row and the messages wrap below.
 */
const props = defineProps<{ project: Project; tasks: readonly Task[] | null; sections?: readonly TaskSection[] }>()

/** Result of the last copy, read out by the live region. */
const copyStatus = ref('')
const manualPrompt = ref<string | null>(null)
const manualField = ref<HTMLTextAreaElement | null>(null)

async function onCopy(): Promise<void> {
  const prompt = buildProjectPrompt(props.project, props.tasks ?? [], props.sections ?? [])
  manualPrompt.value = null
  try {
    await navigator.clipboard.writeText(prompt)
    copyStatus.value = 'Prompt gekopieerd naar het klembord.'
  } catch {
    manualPrompt.value = prompt
    copyStatus.value = 'Kopiëren lukte niet. Selecteer de tekst hieronder en kopieer hem zelf.'
    await nextTick()
    manualField.value?.focus()
    manualField.value?.select()
  }
}
</script>

<template>
  <div class="prompt-button">
    <button
      type="button"
      class="btn btn-secondary"
      :disabled="tasks === null"
      @click="onCopy"
    >
      Prompt genereren
    </button>
    <p
      class="hint status"
      role="status"
    >
      {{ copyStatus }}
    </p>
    <textarea
      v-if="manualPrompt !== null"
      ref="manualField"
      class="input manual"
      readonly
      rows="8"
      aria-label="Prompt om te kopiëren"
      :value="manualPrompt"
    />
  </div>
</template>

<style scoped>
.prompt-button {
  display: contents;
}

.btn {
  margin-left: auto;
}

.status,
.manual {
  flex-basis: 100%;
}

.status:empty {
  display: none;
}

.manual {
  min-height: 160px;
  padding: 10px 12px;
  font-size: 0.8125rem;
  resize: vertical;
}
</style>
