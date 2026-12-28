<script setup lang="ts">
import { reactive, ref } from 'vue'

import { ideaStatusLabels, settableIdeaStatuses, updateIdea, type Idea, type IdeaInput, type SettableIdeaStatus } from '@/api/ideas'
import TagInput from '@/components/tags/TagInput.vue'
import { useSubmit } from '@/composables/useSubmit'
import { useTags } from '@/composables/useTags'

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
  tags: props.idea.tags.map((tag) => tag.name),
})
const { attempt, busy, error, fieldError } = useSubmit()
/** Exposed by TagInput: adds the text still in the field, false when it is not a valid tag. */
const tagInput = ref<{ add: () => boolean } | null>(null)
const { refresh: refreshTags } = useTags()

/** Saves the form; false when it could not be saved (the form then shows why). */
async function save(): Promise<boolean> {
  // A tag still in the field counts; an invalid one stops the save with its message.
  if (tagInput.value?.add() === false) return false
  const description = form.description.trim()
  const input: Partial<IdeaInput> = { title: form.title.trim(), description: description === '' ? null : description, tags: form.tags }
  if (!converted) input.status = form.status
  const saved = await attempt(() => updateIdea(props.idea.id, input))
  if (saved === null) return false
  emit('saved', saved)
  void refreshTags()
  return true
}

function changed(): boolean {
  const { title, description, status, tags } = props.idea
  return (
    form.title.trim() !== title ||
    form.description.trim() !== (description ?? '').trim() ||
    (!converted && form.status !== status) ||
    form.tags.join('\n') !== tags.map((tag) => tag.name).join('\n')
  )
}

/** Before the idea is converted or archived: saves what was typed. False stops that action. */
async function saveChanges(): Promise<boolean> {
  if (tagInput.value?.add() === false) return false
  return changed() ? save() : true
}

defineExpose({ saveChanges })
</script>

<template>
  <form
    class="idea-form"
    novalidate
    @submit.prevent="save"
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

    <div class="form">
      <label for="idea-tags">Tags <span class="optional">(optioneel)</span></label>
      <TagInput
        ref="tagInput"
        v-model="form.tags"
        input-id="idea-tags"
        :error="fieldError('tags')"
      />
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

.optional {
  font-weight: 400;
  color: var(--color-text-muted);
}

.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
