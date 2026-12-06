<script setup lang="ts">
import { reactive } from 'vue'

import { ideaStatusLabels, settableIdeaStatuses, updateIdea, type Idea, type IdeaInput, type SettableIdeaStatus } from '@/api/ideas'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Edit form for an idea (new ideas come from the quick capture). Limits mirror the backend FormRequests;
 * the server stays the authority (422). A converted idea keeps its status, so the status field is not offered.
 */
const props = defineProps<{ idea: Idea }>()
const emit = defineEmits<{ saved: [idea: Idea] }>()

const converted = props.idea.status === 'converted'
const form = reactive({
  title: props.idea.title,
  description: props.idea.description ?? '',
  status: (converted ? 'new' : props.idea.status) as SettableIdeaStatus,
})
const { attempt, busy, error, fieldError } = useSubmit()

async function onSubmit(): Promise<void> {
  const description = form.description.trim()
  const input: Partial<IdeaInput> = { title: form.title.trim(), description: description === '' ? null : description }
  if (!converted) input.status = form.status
  const saved = await attempt(() => updateIdea(props.idea.id, input))
  if (saved !== null) emit('saved', saved)
}
</script>

<template>
  <form
    class="idea-form"
    novalidate
    @submit.prevent="onSubmit"
  >
    <div class="form">
      <label for="idea-title">Titel</label>
      <input
        id="idea-title"
        v-model="form.title"
        class="input"
        type="text"
        required
        maxlength="200"
        autocomplete="off"
        :aria-invalid="fieldError('title') ? 'true' : undefined"
        :aria-describedby="fieldError('title') ? 'idea-title-error' : undefined"
      >
      <p
        v-if="fieldError('title')"
        id="idea-title-error"
        class="field-error"
      >
        {{ fieldError('title') }}
      </p>
    </div>

    <div class="form">
      <label for="idea-description">Omschrijving</label>
      <textarea
        id="idea-description"
        v-model="form.description"
        class="input textarea"
        rows="4"
        maxlength="10000"
        :aria-invalid="fieldError('description') ? 'true' : undefined"
        :aria-describedby="fieldError('description') ? 'idea-description-error' : undefined"
      />
      <p
        v-if="fieldError('description')"
        id="idea-description-error"
        class="field-error"
      >
        {{ fieldError('description') }}
      </p>
    </div>

    <div
      v-if="!converted"
      class="form"
    >
      <label for="idea-status">Status</label>
      <select
        id="idea-status"
        v-model="form.status"
        class="input"
        :aria-invalid="fieldError('status') ? 'true' : undefined"
        :aria-describedby="fieldError('status') ? 'idea-status-error' : undefined"
      >
        <option
          v-for="status in settableIdeaStatuses"
          :key="status"
          :value="status"
        >
          {{ ideaStatusLabels[status] }}
        </option>
      </select>
      <p
        v-if="fieldError('status')"
        id="idea-status-error"
        class="field-error"
      >
        {{ fieldError('status') }}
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
        Opslaan
      </button>
    </div>
  </form>
</template>

<style scoped>
.idea-form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.textarea {
  min-height: 96px;
  padding: 10px 12px;
  resize: vertical;
}

.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
