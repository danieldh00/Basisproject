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
import { buildPayload, formatValue, recordTitle, toFormValue, type FormValue } from './fields'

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
const confirmDelete = ref(false)
/** Counts loads of the single record, so a late answer does not replace a newer one. */
let request = 0

const isNew = computed(() => props.recordId === undefined)
const listed = (records: readonly ExternalRecord[] | null): ExternalRecord | null => records?.find((row) => row.remote_id === props.recordId) ?? null
/** From the list, or loaded on its own when it is not on the page that shows (a direct link, another page). */
const record = computed<ExternalRecord | null>(() => {
  if (props.recordId === undefined) return null
  return listed(props.records) ?? (loaded.value?.remote_id === props.recordId ? loaded.value : null)
})
const fields = computed(() => props.meta?.fields ?? [])
const canSave = computed(() => props.meta !== null && (isNew.value ? props.meta.creatable : props.meta.writable && record.value?.deleted === false))
const canDelete = computed(() => props.meta?.deletable === true && record.value?.deleted === false)
const busyChange = computed(() => record.value?.change?.status === 'pending')
/** What the owner had filled in, in words: a conflict replaces the form with the newer version. */
const mine = computed(() => {
  const payload = record.value?.change?.payload ?? {}
  return fields.value.filter((field) => field.name in payload).map((field) => ({ name: field.name, label: field.label, text: formatValue(field, payload[field.name]) }))
})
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
  if (props.recordId === undefined || props.records === null || listed(props.records) !== null) return
  const own = ++request
  try {
    const fetched = await fetchRecord(props.sourceId, props.collection, props.recordId)
    if (own === request) loaded.value = fetched
  } catch (e) {
    // What is on the screen stays there: the next refresh of the list tries again.
    if (own === request && record.value === null) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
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
watch(
  () => props.recordId,
  async () => {
    notice.value = null
    confirmDelete.value = false
    await load()
    await focusHeading()
  },
)
// The list is replaced on every refresh, and keeps refreshing while a change is on its way. A record that is not in it
// (any more) is loaded on its own, until the outcome of its change is known.
watch(
  () => props.records,
  (_, before) => {
    const left = listed(before)
    if (left !== null) loaded.value = left
    if (left !== null || record.value === null || record.value.change?.status === 'pending') void load()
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
  if (record.value !== null) {
    request += 1
    loaded.value = { ...record.value, change }
  }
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
  if (change === null) return
  confirmDelete.value = false
  afterQueued(change, 'Verwijderen staat in de wachtrij.')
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
          <span v-if="record.change.action === 'delete'">De bron had intussen een nieuwere versie, dus het record is niet verwijderd. Het formulier toont die versie.</span>
          <template v-else>
            <span>De bron had intussen een nieuwere versie. Het formulier toont die versie; jouw wijziging is niet verstuurd:</span>
            <dl class="mine">
              <template
                v-for="field in mine"
                :key="field.name"
              >
                <dt>{{ field.label }}</dt>
                <dd>{{ field.text === '' ? '(leeg)' : field.text }}</dd>
              </template>
            </dl>
            <span>Wil je iets anders opslaan, verwerp deze wijziging dan eerst.</span>
          </template>
          <span class="actions">
            <button
              type="button"
              class="btn-link"
              :disabled="resolving.busy.value"
              @click="onRetry(record.change)"
            >
              {{ record.change.action === 'delete' ? 'Toch verwijderen' : 'Mijn wijziging toch versturen' }}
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
            v-if="canDelete && !confirmDelete"
            type="button"
            class="btn btn-secondary"
            :disabled="busyChange"
            @click="confirmDelete = true"
          >
            Verwijderen
          </button>
        </div>
        <div
          v-if="canDelete && confirmDelete"
          class="confirm"
          role="alert"
        >
          <p>Dit verwijdert het record ook in de andere applicatie. Terugzetten kan niet vanuit het dashboard.</p>
          <div class="buttons">
            <button
              type="button"
              class="btn btn-danger"
              :disabled="removing.busy.value || busyChange"
              @click="onDelete"
            >
              Definitief verwijderen
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirmDelete = false"
            >
              Annuleren
            </button>
          </div>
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
  font-size: var(--text-lg);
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

.mine {
  display: grid;
  flex-basis: 100%;
  gap: 4px;
  margin: 0;
}

.mine dt {
  font-weight: 600;
}

.mine dd {
  margin: 0;
  overflow-wrap: anywhere;
  white-space: pre-wrap;
}

.confirm p {
  margin: 0 0 10px;
}

.change .form-error {
  flex-basis: 100%;
}
</style>
