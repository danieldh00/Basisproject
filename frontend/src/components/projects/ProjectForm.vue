<script setup lang="ts">
import { computed, reactive, ref } from 'vue'

import {
  createProject,
  normalizeGithubRepo,
  projectPriorities,
  projectPriorityLabels,
  projectStatuses,
  projectStatusLabels,
  updateProject,
  type Project,
  type ProjectInput,
} from '@/api/projects'
import TagInput from '@/components/tags/TagInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useTags } from '@/composables/useTags'

/** Create or edit form. Limits mirror the backend FormRequests; the server stays the authority (422). */
const props = defineProps<{ project: Project | null }>()
const emit = defineEmits<{ saved: [project: Project] }>()

const form = reactive<Required<Omit<ProjectInput, 'github_repo'>> & { github_repo: string }>({
  name: props.project?.name ?? '',
  description: props.project?.description ?? '',
  status: props.project?.status ?? 'planned',
  status_auto: props.project?.status_auto ?? true,
  priority: props.project?.priority ?? 'normal',
  // The hand-set value, also while tasks drive progress, so it survives until the tasks are gone.
  progress: props.project?.manual_progress ?? 0,
  github_repo: props.project?.github_repo ?? '',
  tags: props.project?.tags.map((tag) => tag.name) ?? [],
})
/** Another or no repository: say what happens to the tasks that came from the old one, before it is saved. */
const leavesRepo = computed(() => {
  const current = props.project?.github_repo ?? null
  return current !== null && normalizeGithubRepo(form.github_repo)?.toLowerCase() !== current.toLowerCase()
})
const { attempt, busy, error, fieldError } = useSubmit()
/** Exposed by TagInput: adds the text still in the field, false when it is not a valid tag. */
const tagInput = ref<{ add: () => boolean } | null>(null)
const { refresh: refreshTags } = useTags()

async function onSubmit(): Promise<void> {
  // A tag still in the field counts; an invalid one stops the save with its message.
  if (tagInput.value?.add() === false) return
  const { progress, status, ...rest } = form
  const input: ProjectInput = {
    ...rest,
    // Automatic: the server picks the status from the activity, so none is sent.
    ...(form.status_auto ? {} : { status }),
    // With tasks the server computes progress; keep the hand-set value as fallback for when they are gone.
    ...(props.project?.progress_from_tasks === true ? {} : { progress }),
    name: form.name.trim(),
    description: form.description?.trim() === '' ? null : (form.description?.trim() ?? null),
    github_repo: normalizeGithubRepo(form.github_repo),
  }
  const existing = props.project
  const saved = await attempt(() => (existing === null ? createProject(input) : updateProject(existing.id, input)))
  if (saved !== null) {
    emit('saved', saved)
    void refreshTags()
  }
}
</script>

<template>
  <form
    class="project-form"
    novalidate
    @submit.prevent="onSubmit"
  >
    <div class="form">
      <label for="project-name">Naam</label>
      <input
        id="project-name"
        v-model="form.name"
        class="input"
        type="text"
        required
        maxlength="200"
        autocomplete="off"
        :aria-invalid="fieldError('name') ? 'true' : undefined"
        :aria-describedby="fieldError('name') ? 'project-name-error' : undefined"
      >
      <p
        v-if="fieldError('name')"
        id="project-name-error"
        class="field-error"
      >
        {{ fieldError('name') }}
      </p>
    </div>

    <div class="form">
      <label for="project-description">Omschrijving</label>
      <textarea
        id="project-description"
        v-model="form.description"
        class="input textarea"
        rows="4"
        maxlength="10000"
        :aria-invalid="fieldError('description') ? 'true' : undefined"
        :aria-describedby="fieldError('description') ? 'project-description-error' : undefined"
      />
      <p
        v-if="fieldError('description')"
        id="project-description-error"
        class="field-error"
      >
        {{ fieldError('description') }}
      </p>
    </div>

    <div class="row">
      <div class="form">
        <label for="project-status">Status</label>
        <select
          id="project-status"
          v-model="form.status"
          class="input"
          :disabled="form.status_auto"
        >
          <option
            v-for="option in projectStatuses"
            :key="option"
            :value="option"
          >
            {{ projectStatusLabels[option] }}
          </option>
        </select>
        <label class="auto-status">
          <input
            v-model="form.status_auto"
            type="checkbox"
          >
          Automatisch (actief bij activiteit in de laatste 14 dagen)
        </label>
      </div>
      <div class="form">
        <label for="project-priority">Prioriteit</label>
        <select
          id="project-priority"
          v-model="form.priority"
          class="input"
        >
          <option
            v-for="priority in projectPriorities"
            :key="priority"
            :value="priority"
          >
            {{ projectPriorityLabels[priority] }}
          </option>
        </select>
      </div>
    </div>

    <div class="form">
      <label for="project-tags">Tags <span class="optional">(optioneel)</span></label>
      <TagInput
        ref="tagInput"
        v-model="form.tags"
        input-id="project-tags"
        :error="fieldError('tags')"
      />
    </div>

    <div class="form">
      <label for="project-github">GitHub-repository <span class="optional">(optioneel)</span></label>
      <input
        id="project-github"
        v-model="form.github_repo"
        class="input"
        type="text"
        maxlength="200"
        autocomplete="off"
        spellcheck="false"
        placeholder="eigenaar/repository"
        aria-describedby="project-github-hint"
        :aria-invalid="fieldError('github_repo') ? 'true' : undefined"
      >
      <p
        v-if="fieldError('github_repo')"
        class="field-error"
      >
        {{ fieldError('github_repo') }}
      </p>
      <p
        id="project-github-hint"
        class="hint"
      >
        Open issues worden taken; een gesloten issue (ook via een PR met "closes #12") vinkt de taak af.
      </p>
      <p
        v-if="leavesRepo"
        class="hint"
        role="status"
      >
        Na opslaan verdwijnen de taken uit {{ project?.github_repo }} van het bord. Taken met een reactie, afbeelding of gekoppelde PR blijven staan als gewone taak.
      </p>
    </div>

    <p
      v-if="project?.progress_from_tasks"
      class="progress-from-tasks"
    >
      <span class="label">Voortgang: {{ project.progress }}%</span>
      <span class="hint">{{ project.tasks_done }} van {{ project.tasks_total }} taken afgerond</span>
    </p>
    <div
      v-else
      class="form"
    >
      <label for="project-progress">Voortgang: {{ form.progress }}%</label>
      <input
        id="project-progress"
        v-model.number="form.progress"
        class="range"
        type="range"
        min="0"
        max="100"
        step="5"
        :aria-invalid="fieldError('progress') ? 'true' : undefined"
        :aria-describedby="fieldError('progress') ? 'project-progress-error' : undefined"
      >
      <p
        v-if="fieldError('progress')"
        id="project-progress-error"
        class="field-error"
      >
        {{ fieldError('progress') }}
      </p>
    </div>

    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <div class="actions">
      <button
        type="submit"
        class="btn btn-primary"
        :disabled="busy"
      >
        {{ project === null ? 'Aanmaken' : 'Opslaan' }}
      </button>
    </div>
  </form>
</template>

<style scoped>
.project-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.textarea {
  min-height: 96px;
  padding: 10px 12px;
  resize: vertical;
}

.row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 12px;
}

.range {
  min-height: var(--target-min);
  accent-color: var(--color-accent);
}

.auto-status {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
  margin-top: 6px;
  font-size: 0.8125rem;
  font-weight: 400;
  color: var(--color-text-muted);
}

.auto-status input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.progress-from-tasks {
  display: flex;
  flex-direction: column;
  gap: 2px;
  margin: 0;
}

.progress-from-tasks .label {
  font-weight: 500;
  font-size: 0.875rem;
}

.optional {
  font-weight: 400;
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
