<script setup lang="ts">
import { nextTick, ref } from 'vue'

import type { Project } from '@/api/projects'
import type { Task, TaskSection } from '@/api/tasks'

import { buildProjectPrompt } from './prompt'

/**
 * "Prompt genereren" (P1c): builds the project and its tasks as a Markdown prompt, shows it in a text field and copies
 * it. The field always appears, so it is visible that something happened, and copying by hand stays possible when
 * the browser refuses the clipboard (no permission, document not focused, older Safari); `execCommand('copy')` on the
 * selected field is a best-effort second try (browsers that demand a user gesture, such as Safari, may refuse it after
 * the await; the selected field remains the fallback). Without a task list (it failed to load) the prompt says so instead of listing no tasks.
 * The root uses `display: contents`, so the button sits in the parent's header row and the rest wraps below.
 */
const props = defineProps<{ project: Project; tasks: readonly Task[] | null; sections?: readonly TaskSection[]; loading?: boolean }>()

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

/**
 * Waits for a clipboard write that already started (or null when none could start) and falls back to the selected
 * field. The write must start inside the click handler itself: Safari refuses it after an await.
 */
async function finishCopy(write: Promise<void> | null): Promise<void> {
  let copied = false
  try {
    if (write === null) throw new Error('no clipboard')
    await write
    copied = true
  } catch {
    await nextTick()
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

/** Starts the Clipboard API write right away; null when there is none (insecure context) or it throws at once. */
function startWrite(text: string): Promise<void> | null {
  try {
    return navigator.clipboard.writeText(text)
  } catch {
    return null
  }
}

async function onGenerate(): Promise<void> {
  const text = buildProjectPrompt(props.project, props.tasks, props.sections ?? [])
  const write = startWrite(text)
  prompt.value = text
  await finishCopy(write)
}

async function onCopyAgain(): Promise<void> {
  if (prompt.value !== null) await finishCopy(startWrite(prompt.value))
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
