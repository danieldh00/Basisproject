<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { z } from 'zod'

import { ApiError } from '@/api/errors'
import { listProjects, type Project } from '@/api/projects'
import { createReport, type ReportDetail, type ReportInput } from '@/api/reports'
import { useKeptDraft } from '@/composables/useKeptDraft'
import { useSubmit } from '@/composables/useSubmit'

import { imagesFromClipboard, readAsBase64, screenshotProblem } from './screenshots'

/** New report (bug or wish) for a project you can see; it starts on akkoord, like a report filed over MCP. */
const emit = defineEmits<{ created: [report: ReportDetail] }>()

const projects = ref<Project[] | null>(null)
const loadError = ref<string | null>(null)
const files = ref<File[]>([])
const fileError = ref<string | null>(null)
const form = reactive<Omit<ReportInput, 'screenshots'>>({
  project: '',
  type: 'bug',
  priority: 'normal',
  title: '',
  body: '',
  page: null,
  device: null,
})
const { busy, error, fieldError, attempt } = useSubmit()

const keptSchema = z.object({
  project: z.string(),
  type: z.enum(['bug', 'wish']),
  priority: z.enum(['low', 'normal', 'high']),
  title: z.string(),
  body: z.string(),
  page: z.string().nullable(),
  device: z.enum(['phone', 'pc']).nullable(),
  /** Files cannot be kept, so the screen asks for them again. */
  files: z.number(),
})
const lostFiles = ref(0)
const restored = useKeptDraft(() => 'new-report', keptSchema, {
  read: () => (form.title.trim() === '' && form.body.trim() === '' ? null : { ...form, files: files.value.length }),
  write: ({ files: count, ...kept }) => {
    Object.assign(form, kept)
    lostFiles.value = count
  },
})

onMounted(async () => {
  try {
    projects.value = await listProjects()
    if (projects.value.length === 1) form.project = projects.value[0]?.id ?? ''
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})

function onFiles(event: Event): void {
  const input = event.target instanceof HTMLInputElement ? event.target : null
  files.value = Array.from(input?.files ?? [])
  fileError.value = screenshotProblem(files.value)
}

/** Ctrl+V of a screenshot in the form adds it to the chosen files; a text paste goes through as usual (ADR 0040). */
function onPaste(event: ClipboardEvent): void {
  const images = imagesFromClipboard(event)
  if (images.length === 0) return
  event.preventDefault()
  files.value = [...files.value, ...images]
  fileError.value = screenshotProblem(files.value)
}

async function onSubmit(): Promise<void> {
  if (fileError.value !== null) return
  let screenshots: string[]
  try {
    screenshots = await Promise.all(files.value.map((file) => readAsBase64(file)))
  } catch {
    // The file was moved or cannot be read any more: say so instead of failing silently.
    fileError.value = 'Een schermafbeelding kon niet worden gelezen. Kies hem opnieuw.'
    return
  }
  const created = await attempt(() => createReport({ ...form, page: form.page?.trim() || null, screenshots }))
  if (created !== null) emit('created', created)
}
</script>

<template>
  <section
    class="card new-report"
    aria-labelledby="new-report-heading"
  >
    <div class="panel-head">
      <h2 id="new-report-heading">
        Nieuwe melding
      </h2>
      <RouterLink
        :to="{ name: 'reports' }"
        class="close"
        aria-label="Nieuwe melding sluiten"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="20"
          height="20"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
        ><path d="M6 6l12 12M18 6L6 18" /></svg>
      </RouterLink>
    </div>
    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Projecten laden mislukt: {{ loadError }}
    </p>
    <p
      v-if="restored"
      class="hint"
      role="status"
    >
      Je tekst van voor het uitloggen staat er weer.<template v-if="lostFiles > 0">
        Kies de schermafbeeldingen opnieuw.
      </template>
    </p>
    <form
      v-if="!loadError"
      class="fields"
      @submit.prevent="onSubmit"
      @paste="onPaste"
    >
      <div class="form">
        <label for="report-project">Project</label>
        <select
          id="report-project"
          v-model="form.project"
          class="input"
          required
        >
          <option
            value=""
            disabled
          >
            Kies een project
          </option>
          <option
            v-for="project in projects ?? []"
            :key="project.id"
            :value="project.id"
          >
            {{ project.code }} {{ project.name }}
          </option>
        </select>
        <p
          v-if="fieldError('project')"
          class="field-error"
        >
          {{ fieldError('project') }}
        </p>
      </div>
      <div class="row">
        <div class="form">
          <label for="report-type">Soort</label>
          <select
            id="report-type"
            v-model="form.type"
            class="input"
          >
            <option value="bug">
              Bug
            </option>
            <option value="wish">
              Wens
            </option>
          </select>
        </div>
        <div class="form">
          <label for="report-priority">Prioriteit</label>
          <select
            id="report-priority"
            v-model="form.priority"
            class="input"
          >
            <option value="low">
              Laag
            </option>
            <option value="normal">
              Normaal
            </option>
            <option value="high">
              Hoog
            </option>
          </select>
        </div>
        <div class="form">
          <label for="report-device">Apparaat</label>
          <select
            id="report-device"
            v-model="form.device"
            class="input"
          >
            <option :value="null">
              Niet van belang
            </option>
            <option value="phone">
              Telefoon
            </option>
            <option value="pc">
              Pc
            </option>
          </select>
        </div>
      </div>
      <div class="form">
        <label for="report-title">Titel</label>
        <input
          id="report-title"
          v-model="form.title"
          class="input"
          maxlength="200"
          required
        >
        <p
          v-if="fieldError('title')"
          class="field-error"
        >
          {{ fieldError('title') }}
        </p>
      </div>
      <div class="form">
        <label for="report-body">Wat gebeurt er, en wat verwacht je?</label>
        <textarea
          id="report-body"
          v-model="form.body"
          class="input"
          rows="5"
          maxlength="10000"
          required
        />
        <p
          v-if="fieldError('body')"
          class="field-error"
        >
          {{ fieldError('body') }}
        </p>
      </div>
      <div class="form">
        <label for="report-page">Pagina of scherm (optioneel)</label>
        <input
          id="report-page"
          v-model="form.page"
          class="input"
          maxlength="200"
        >
      </div>
      <div class="form">
        <label for="report-screenshots">Schermafbeeldingen (png/jpg/webp, samen max. 5 MB; plakken met Ctrl+V kan ook)</label>
        <input
          id="report-screenshots"
          type="file"
          accept="image/png,image/jpeg,image/webp"
          multiple
          class="file"
          @change="onFiles"
        >
        <p
          v-if="files.length > 0"
          class="hint"
        >
          {{ files.length }} gekozen: {{ files.map((file) => file.name || 'geplakte afbeelding').join(', ') }}
        </p>
        <p
          v-if="fileError"
          class="field-error"
        >
          {{ fileError }}
        </p>
      </div>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <div>
        <button
          type="submit"
          class="btn btn-primary"
          :disabled="busy || fileError !== null"
        >
          Melding versturen
        </button>
      </div>
    </form>
  </section>
</template>

<style scoped>
.new-report {
  display: flex;
  flex-direction: column;
  gap: 16px;
  padding: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
}

.close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
  text-decoration: none;
}

.fields {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 14px;
}

textarea.input {
  padding: 10px 12px;
  resize: vertical;
}

.file {
  min-height: var(--target-min);
}
</style>
