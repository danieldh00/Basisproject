<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  createRecord,
  deleteRecord,
  dismissChange,
  fetchRecord,
  retryChange,
  sourceErrorLabel,
  updateRecord,
  type ExternalChange,
  type ExternalCollection,
  type ExternalRecord,
} from '@/api/externalSources'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

import FieldInput from './FieldInput.vue'
import { buildPayload, recordTitle, toFormValue, type FormValue } from './fields'

/**
 * Side panel for one record (design A, like the project and idea panels). The form is generated from the
 * collection's fields; saving queues a change that the queue sends to the source (ADR 0018).
 * Without `recordId` it creates a new record.
 */
const props = defineProps<{
  sourceId: string
  collection: string
  recordId?: string
  meta: ExternalCollection | null
  records: readonly ExternalRecord[] | null
}>()
const emit = defineEmits<{ queued: [change: ExternalChange] }>()

const router = useRouter()
const loaded = ref<ExternalRecord | null>(null)
const loadError = ref<string | null>(null)
const heading = ref<HTMLElement | null>(null)
const form = reactive<Record<string, FormValue>>({})
const localErrors = ref<Record<string, string>>({})
const notice = ref<string | null>(null)
const saving = useSubmit()
const removing = useSubmit()
const resolving = useSubmit()

const isNew = computed(() => props.recordId === undefined)
const record = computed<ExternalRecord | null>(() => {
  if (props.recordId === undefined) return null
  return props.records?.find((row) => row.remote_id === props.recordId) ?? (loaded.value?.remote_id === props.recordId ? loaded.value : null)
})
const fields = computed(() => props.meta?.fields ?? [])
const canSave = computed(() => props.meta !== null && (isNew.value ? props.meta.creatable : props.meta.writable && record.value?.deleted === false))
const canDelete = computed(() => props.meta?.deletable === true && record.value?.deleted === false)
const busyChange = computed(() => record.value?.change?.status === 'pending')
const title = computed(() => {
  if (isNew.value) return 'Nieuw record'
  if (record.value === null || props.meta === null) return 'Record'
  return recordTitle(props.meta, record.value.data, record.value.remote_id)
})

/** Fills the form from the record (or empty for a new one). Only on another record or version, so typing survives a list refresh. */
function fill(): void {
  for (const key of Object.keys(form)) Reflect.deleteProperty(form, key)
  const data = record.value?.data ?? {}
  for (const field of fields.value) form[field.name] = toFormValue(field, data[field.name])
  localErrors.value = {}
}

async function load(): Promise<void> {
  loadError.value = null
  if (props.recordId === undefined || props.records === null || record.value !== null) return
  const id = props.recordId
  try {
    const fetched = await fetchRecord(props.sourceId, props.collection, id)
    if (props.recordId === id) loaded.value = fetched
  } catch (e) {
    if (props.recordId === id) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

async function focusHeading(): Promise<void> {
  await nextTick()
  heading.value?.focus()
}

onMounted(async () => {
  fill()
  await load()
  await focusHeading()
})
// A primitive key: the list is replaced on every refresh, which must not clear the notice or move focus.
watch(
  () => `${props.recordId ?? ''}|${String(props.records === null)}`,
  async (key, before) => {
    const switched = key.split('|')[0] !== before.split('|')[0]
    if (switched) notice.value = null
    await load()
    if (switched) await focusHeading()
  },
)
watch(
  () => `${record.value?.remote_id ?? ''}:${String(record.value?.version ?? '')}:${String(fields.value.length)}`,
  fill,
)

function fieldError(name: string): string | undefined {
  return localErrors.value[name] ?? saving.fieldError(`data.${name}`)
}

function afterQueued(change: ExternalChange, text: string): void {
  notice.value = text
  if (record.value !== null && loaded.value?.remote_id === record.value.remote_id) loaded.value = { ...record.value, change }
  emit('queued', change)
}

async function onSubmit(): Promise<void> {
  notice.value = null
  const current = record.value
  const payload = buildPayload(fields.value, form, current?.data)
  localErrors.value = payload.errors
  if (Object.keys(payload.errors).length > 0) return
  if (current !== null && Object.keys(payload.data).length === 0) {
    notice.value = 'Er is niets gewijzigd.'
    return
  }
  const change = await saving.attempt(() =>
    current === null
      ? createRecord(props.sourceId, props.collection, payload.data)
      : updateRecord(props.sourceId, props.collection, current.remote_id, current.version, payload.data),
  )
  if (change === null) return
  if (current === null) {
    emit('queued', change)
    await router.push({ name: 'external-collection', params: { sourceId: props.sourceId, collection: props.collection } })
    return
  }
  afterQueued(change, 'Opgeslagen. De wijziging gaat via de wachtrij naar de bron.')
}

async function onDelete(): Promise<void> {
  const current = record.value
  if (current === null) return
  const change = await removing.attempt(() => deleteRecord(props.sourceId, props.collection, current.remote_id, current.version))
  if (change !== null) afterQueued(change, 'Verwijderen staat in de wachtrij.')
}

async function onRetry(change: ExternalChange): Promise<void> {
  const retried = await resolving.attempt(() => retryChange(props.sourceId, change.id))
  if (retried !== null) afterQueued(retried, 'Opnieuw in de wachtrij gezet.')
}

async function onDismiss(change: ExternalChange): Promise<void> {
  const ok = await resolving.run(() => dismissChange(props.sourceId, change.id))
  if (ok && record.value !== null) afterQueued({ ...change, status: 'done' }, 'Wijziging verworpen.')
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="record-titel"
  >
    <div class="panel-head">
      <h2
        id="record-titel"
        ref="heading"
        tabindex="-1"
      >
        {{ title }}
      </h2>
      <RouterLink
        :to="{ name: 'external-collection', params: { sourceId, collection } }"
        class="close"
        aria-label="Paneel sluiten"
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
      {{ loadError }}
    </p>
    <p
      v-else-if="meta === null || (!isNew && record === null)"
      class="hint"
    >
      Record laden…
    </p>
    <template v-else>
      <div
        v-if="record?.change && record.change.status !== 'done'"
        class="change"
        :class="record.change.status"
        role="status"
      >
        <template v-if="record.change.status === 'pending'">
          De wijziging wordt naar de bron verstuurd.
        </template>
        <template v-else-if="record.change.status === 'conflict'">
          <span>De bron had intussen een nieuwere versie. Het formulier toont die versie; pas aan en sla opnieuw op, of verwerp je wijziging.</span>
          <button
            type="button"
            class="btn-link"
            :disabled="resolving.busy.value"
            @click="onDismiss(record.change)"
          >
            Verwerpen
          </button>
        </template>
        <template v-else>
          <span>Versturen mislukt: {{ record.change.message ?? sourceErrorLabel(record.change.error) }}</span>
          <span class="actions">
            <button
              type="button"
              class="btn-link"
              :disabled="resolving.busy.value"
              @click="onRetry(record.change)"
            >
              Opnieuw proberen
            </button>
            <button
              type="button"
              class="btn-link"
              :disabled="resolving.busy.value"
              @click="onDismiss(record.change)"
            >
              Verwerpen
            </button>
          </span>
        </template>
        <p
          v-if="resolving.error.value"
          class="form-error"
        >
          {{ resolving.error.value }}
        </p>
      </div>
      <p
        v-if="record?.deleted"
        class="hint"
      >
        Dit record is bij de bron verwijderd.
      </p>
      <p
        v-else-if="!canSave"
        class="hint"
      >
        Deze collectie is alleen-lezen.
      </p>

      <form
        class="record-form"
        novalidate
        @submit.prevent="onSubmit"
      >
        <FieldInput
          v-for="field in fields"
          :id="`veld-${field.name}`"
          :key="field.name"
          :model-value="form[field.name] ?? ''"
          :field="canSave ? field : { ...field, editable: false }"
          :error="fieldError(field.name)"
          @update:model-value="(value) => (form[field.name] = value)"
        />
        <p
          v-if="saving.error.value"
          class="form-error"
          role="alert"
        >
          {{ saving.error.value }}
        </p>
        <p
          class="hint"
          role="status"
        >
          {{ notice }}
        </p>
        <div
          v-if="canSave || canDelete"
          class="buttons"
        >
          <button
            v-if="canSave"
            type="submit"
            class="btn btn-primary"
            :disabled="saving.busy.value || busyChange"
          >
            {{ isNew ? 'Toevoegen' : 'Opslaan' }}
          </button>
          <button
            v-if="canDelete"
            type="button"
            class="btn btn-secondary"
            :disabled="removing.busy.value || busyChange"
            @click="onDelete"
          >
            Verwijderen
          </button>
        </div>
        <p
          v-if="removing.error.value"
          class="form-error"
          role="alert"
        >
          Verwijderen mislukt: {{ removing.error.value }}
        </p>
      </form>
      <p
        v-if="record"
        class="hint"
      >
        Id {{ record.remote_id }} · versie {{ record.version }} · gespiegeld {{ formatDateTime(record.synced_at) }}
      </p>
    </template>
  </aside>
</template>

<style scoped>
.panel {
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
  font-size: 1.125rem;
  overflow-wrap: anywhere;
}

h2:focus {
  outline: none;
}

.close {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
}

.record-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.change {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 12px;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--tone-blue-bg);
}

.change.conflict {
  background: var(--tone-yellow-bg);
}

.change.failed {
  background: var(--tone-red-bg);
}

.actions {
  display: inline-flex;
  gap: 16px;
}

.change .form-error {
  flex-basis: 100%;
}
</style>
