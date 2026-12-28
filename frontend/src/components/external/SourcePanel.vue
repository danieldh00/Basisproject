<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  createSource,
  deleteSource,
  dismissChange,
  listChanges,
  retryChange,
  sourceErrorLabel,
  updateSource,
  type ExternalChange,
  type ExternalSource,
} from '@/api/externalSources'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

import ChangeBadge from './ChangeBadge.vue'
import SourceAccess from './SourceAccess.vue'

/**
 * Side panel to add or edit a source (address, on/off), set its token (SourceAccess) and handle its
 * open changes, also ones without a record (a failed create). Without `sourceId` it adds a new source.
 */
const props = defineProps<{ sourceId?: string; sources: readonly ExternalSource[] | null }>()
const emit = defineEmits<{ saved: [source: ExternalSource]; deleted: [id: string] }>()

const router = useRouter()
const heading = ref<HTMLElement | null>(null)
const source = computed(() => (props.sourceId === undefined ? null : (props.sources?.find((item) => item.id === props.sourceId) ?? null)))
const isNew = computed(() => props.sourceId === undefined)
const form = reactive({ name: '', base_url: '', secret_ref: '', enabled: true })
const saving = useSubmit()
const removing = useSubmit()
const resolving = useSubmit()
const confirmDelete = ref(false)
/** Coupling a token file on the server to an address needs a recent password confirmation (423), like setting a token. */
const askPassword = ref(false)
const fallbackOpen = ref(false)
const notice = ref<string | null>(null)
const changes = ref<ExternalChange[] | null>(null)
const changesError = ref<string | null>(null)

function fill(): void {
  form.name = source.value?.name ?? ''
  form.base_url = source.value?.base_url ?? 'https://'
  form.secret_ref = source.value?.secret_ref ?? ''
  form.enabled = source.value?.enabled ?? true
  fallbackOpen.value = form.secret_ref !== ''
  confirmDelete.value = false
  askPassword.value = false
}

async function loadChanges(): Promise<void> {
  changes.value = null
  changesError.value = null
  if (props.sourceId === undefined) return
  const id = props.sourceId
  try {
    const list = await listChanges(id)
    if (props.sourceId === id) changes.value = list
  } catch (e) {
    if (props.sourceId === id) changesError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

async function focusHeading(): Promise<void> {
  await nextTick()
  heading.value?.focus()
}

onMounted(async () => {
  fill()
  await focusHeading()
  await loadChanges()
})
watch(
  () => props.sourceId,
  async () => {
    notice.value = null
    fill()
    await focusHeading()
    await loadChanges()
  },
)
watch(() => source.value?.updated_at, fill)

async function onSubmit(): Promise<void> {
  notice.value = null
  const input = { name: form.name.trim(), base_url: form.base_url.trim(), secret_ref: form.secret_ref.trim() || null, enabled: form.enabled }
  const current = source.value
  const outcome = { unconfirmed: false }
  const saved = await saving.attempt(async () => {
    try {
      return await (current === null ? createSource(input) : updateSource(current.id, input))
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      outcome.unconfirmed = true
      return null
    }
  })
  askPassword.value = outcome.unconfirmed
  if (saved === null) return
  emit('saved', saved)
  if (current === null) await router.push({ name: 'external-source', params: { sourceId: saved.id } })
  else notice.value = 'Opgeslagen.'
}

async function onDelete(): Promise<void> {
  const current = source.value
  if (current === null) return
  const ok = await removing.run(() => deleteSource(current.id))
  if (!ok) return
  emit('deleted', current.id)
  await router.push({ name: 'external-sources-manage' })
}

async function onRetry(change: ExternalChange): Promise<void> {
  if (props.sourceId === undefined) return
  if ((await resolving.attempt(() => retryChange(props.sourceId ?? '', change.id))) !== null) await loadChanges()
}

async function onDismiss(change: ExternalChange): Promise<void> {
  if (props.sourceId === undefined) return
  if (await resolving.run(() => dismissChange(props.sourceId ?? '', change.id))) await loadChanges()
}

const actionLabels = { create: 'Nieuw', update: 'Wijzigen', delete: 'Verwijderen' } as const
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="bron-titel"
  >
    <div class="panel-head">
      <h2
        id="bron-titel"
        ref="heading"
        tabindex="-1"
      >
        {{ isNew ? 'Nieuwe bron' : `${source?.name ?? 'Bron'} instellen` }}
      </h2>
      <RouterLink
        :to="{ name: 'external-sources-manage' }"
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
      v-if="!isNew && source === null"
      class="hint"
    >
      {{ sources === null ? 'Bron laden…' : 'Deze bron bestaat niet (meer).' }}
    </p>
    <template v-else>
      <PasswordConfirm
        v-if="askPassword"
        @confirmed="onSubmit"
        @cancel="askPassword = false"
      />
      <form
        v-show="!askPassword"
        class="source-form"
        novalidate
        @submit.prevent="onSubmit"
      >
        <div class="form">
          <label for="bron-naam">Naam</label>
          <input
            id="bron-naam"
            v-model="form.name"
            class="input"
            type="text"
            required
            maxlength="80"
            autocomplete="off"
            :aria-invalid="saving.fieldError('name') ? 'true' : undefined"
            aria-describedby="bron-naam-error"
          >
          <p
            id="bron-naam-error"
            class="field-error"
          >
            {{ saving.fieldError('name') }}
          </p>
        </div>
        <div class="form">
          <label for="bron-adres">Adres van de app</label>
          <input
            id="bron-adres"
            v-model="form.base_url"
            class="input"
            type="url"
            required
            maxlength="300"
            autocomplete="off"
            :aria-invalid="saving.fieldError('base_url') ? 'true' : undefined"
            aria-describedby="bron-adres-hint bron-adres-error"
          >
          <p
            id="bron-adres-hint"
            class="hint"
          >
            Alleen https. Het dashboard leest {adres}/api/admin/v1. Een ander adres wist de spiegel en het token; vul daarna het token van het nieuwe adres in.
          </p>
          <p
            id="bron-adres-error"
            class="field-error"
          >
            {{ saving.fieldError('base_url') }}
          </p>
        </div>
        <details
          class="fallback"
          :open="fallbackOpen"
          @toggle="fallbackOpen = ($event.target as HTMLDetailsElement).open"
        >
          <summary>Terugval: geheim-bestand op de server</summary>
          <div class="form">
            <label for="bron-geheim">Geheimnaam op de server (optioneel)</label>
            <input
              id="bron-geheim"
              v-model="form.secret_ref"
              class="input"
              type="text"
              maxlength="40"
              autocomplete="off"
              :aria-invalid="saving.fieldError('secret_ref') ? 'true' : undefined"
              aria-describedby="bron-geheim-hint bron-geheim-error"
            >
            <p
              id="bron-geheim-hint"
              class="hint"
            >
              Alleen nodig als het token als bestand op de server staat (secrets/external_sources/{naam}/token). Een token bij Toegang gaat voor.
            </p>
            <p
              id="bron-geheim-error"
              class="field-error"
            >
              {{ saving.fieldError('secret_ref') }}
            </p>
          </div>
        </details>
        <label class="toggle">
          <input
            v-model="form.enabled"
            type="checkbox"
          >
          Synchroniseren aan
        </label>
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
        <div class="buttons">
          <button
            type="submit"
            class="btn btn-primary"
            :disabled="saving.busy.value"
          >
            {{ isNew ? 'Toevoegen' : 'Opslaan' }}
          </button>
        </div>
      </form>
      <p
        v-if="isNew"
        class="hint"
      >
        Na het toevoegen vul je hier het token van de bron in.
      </p>

      <SourceAccess
        v-if="source"
        :source="source"
        @saved="emit('saved', $event)"
      />

      <section
        v-if="source"
        class="section"
        aria-labelledby="bron-wachtrij"
      >
        <h3 id="bron-wachtrij">
          Open wijzigingen
        </h3>
        <p
          v-if="changesError"
          class="form-error"
        >
          {{ changesError }}
        </p>
        <p
          v-else-if="changes === null"
          class="hint"
        >
          Laden…
        </p>
        <p
          v-else-if="changes.length === 0"
          class="hint"
        >
          Geen open wijzigingen.
        </p>
        <ul
          v-else
          class="changes"
        >
          <li
            v-for="change in changes"
            :key="change.id"
          >
            <span class="change-line">
              <ChangeBadge :change="change" />
              {{ actionLabels[change.action] }} in {{ change.collection ?? '?' }}<template v-if="change.remote_id"> ({{ change.remote_id }})</template>
            </span>
            <span
              v-if="change.status !== 'pending'"
              class="hint"
            >{{ change.message ?? sourceErrorLabel(change.error) }}</span>
            <span
              v-if="change.status === 'failed' || change.status === 'conflict'"
              class="change-actions"
            >
              <RouterLink
                v-if="change.status === 'conflict' && change.collection && change.remote_id"
                :to="{ name: 'external-record', params: { sourceId: source.id, collection: change.collection, recordId: change.remote_id } }"
                class="btn-link"
              >
                Bekijken
              </RouterLink>
              <button
                v-if="change.status === 'failed'"
                type="button"
                class="btn-link"
                :disabled="resolving.busy.value"
                @click="onRetry(change)"
              >
                Opnieuw proberen
              </button>
              <button
                type="button"
                class="btn-link"
                :disabled="resolving.busy.value"
                @click="onDismiss(change)"
              >
                Verwerpen
              </button>
            </span>
          </li>
        </ul>
        <p
          v-if="resolving.error.value"
          class="form-error"
          role="alert"
        >
          {{ resolving.error.value }}
        </p>
      </section>

      <section
        v-if="source"
        class="section"
      >
        <p class="hint">
          <template v-if="source.app_name">
            {{ source.app_name }} {{ source.app_version }} ·
          </template>
          <template v-if="source.last_sync_at">
            laatst gesynchroniseerd {{ formatDateTime(source.last_sync_at) }}
          </template>
          <template v-else>
            nog niet gesynchroniseerd
          </template>
        </p>
        <template v-if="!confirmDelete">
          <button
            type="button"
            class="btn btn-secondary"
            @click="confirmDelete = true"
          >
            Bron verwijderen
          </button>
        </template>
        <div
          v-else
          class="confirm"
        >
          <span>De spiegel en open wijzigingen in het dashboard verdwijnen. De gegevens in de app zelf blijven staan.</span>
          <span class="buttons">
            <button
              type="button"
              class="btn btn-primary"
              :disabled="removing.busy.value"
              @click="onDelete"
            >
              Verwijderen
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirmDelete = false"
            >
              Annuleren
            </button>
          </span>
        </div>
        <p
          v-if="removing.error.value"
          class="form-error"
          role="alert"
        >
          Verwijderen mislukt: {{ removing.error.value }}
        </p>
      </section>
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

h3 {
  margin: 0;
  font-size: 1rem;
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

.source-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.field-error:empty,
.hint:empty {
  display: none;
}

.fallback summary {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  color: var(--color-text-muted);
  cursor: pointer;
}

.fallback[open] summary {
  margin-bottom: 8px;
}

.toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.toggle input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}

.section {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.changes {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.changes li {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.change-line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  overflow-wrap: anywhere;
}

.change-actions {
  display: inline-flex;
  gap: 16px;
}

.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--tone-red-bg);
}
</style>
