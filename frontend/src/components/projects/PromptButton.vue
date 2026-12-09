<script setup lang="ts">
import { nextTick, ref } from 'vue'

import type { Project } from '@/api/projects'
import type { Task } from '@/api/tasks'

import { buildProjectPrompt } from './prompt'

/**
 * "Prompt genereren" (P1c): builds the project and its tasks as a Markdown prompt, shows it in a text field and copies
 * it. The field always appears, so it is visible that something happened, and copying by hand stays possible when
 * the browser refuses the clipboard (no permission, document not focused, older Safari); `execCommand('copy')` on the
 * selected field is the second try. Without a task list (it failed to load) the prompt is built without tasks.
 * The root uses `display: contents`, so the button sits in the parent's header row and the rest wraps below.
 */
const props = defineProps<{ project: Project; tasks: readonly Task[] | null; loading?: boolean }>()

/** Result of the last copy, read out by the live region. */
const copyStatus = ref('')
const prompt = ref<string | null>(null)
const field = ref<HTMLTextAreaElement | null>(null)

/** Copies via the field's selection; works in more browsers than the Clipboard API, needs the user's click. */
function copySelection(): boolean {
  const element = field.value
  if (element === null) return false
  element.focus()
  element.select()
  try {
    // Deprecated, but still the only copy that works where the Clipboard API is refused; it is the fallback only.
    // eslint-disable-next-line @typescript-eslint/no-deprecated
    return document.execCommand('copy')
  } catch {
    return false
  }
}

async function copy(text: string): Promise<void> {
  let copied = false
  try {
    // Without a Clipboard API (insecure context) this throws a TypeError, which lands in the fallback too.
    await navigator.clipboard.writeText(text)
    copied = true
  } catch {
    copied = copySelection()
  }
  copyStatus.value = copied
    ? 'Prompt gekopieerd naar het klembord.'
    : 'Kopiëren lukte niet. De tekst hieronder is geselecteerd: kopieer hem zelf (Ctrl+C of Cmd+C).'
  if (!copied) {
    field.value?.focus()
    field.value?.select()
  }
}

async function onGenerate(): Promise<void> {
  const text = buildProjectPrompt(props.project, props.tasks ?? [])
  prompt.value = text
  await nextTick()
  await copy(text)
}

async function onCopyAgain(): Promise<void> {
  if (prompt.value !== null) await copy(prompt.value)
}

function onClose(): void {
  prompt.value = null
  copyStatus.value = ''
}
</script>

<template>
  <div class="prompt-button">
    <button
      type="button"
      class="btn btn-secondary"
      :disabled="loading"
      @click="onGenerate"
    >
      Prompt genereren
    </button>
    <p
      class="hint status"
      role="status"
    >
      {{ copyStatus }}
    </p>
    <div
      v-if="prompt !== null"
      class="manual"
    >
      <textarea
        ref="field"
        class="input"
        readonly
        rows="8"
        aria-label="Gegenereerde prompt"
        :value="prompt"
      />
      <div class="manual-actions">
        <button
          type="button"
          class="btn btn-secondary"
          @click="onCopyAgain"
        >
          Opnieuw kopiëren
        </button>
        <button
          type="button"
          class="btn btn-link"
          @click="onClose"
        >
          Sluiten
        </button>
      </div>
    </div>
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
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.manual .input {
  min-height: 160px;
  padding: 10px 12px;
  font-size: 0.8125rem;
  resize: vertical;
}

.manual-actions {
  display: flex;
  gap: 8px;
}

.manual-actions .btn {
  margin-left: 0;
}
</style>
