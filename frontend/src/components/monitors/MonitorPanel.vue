<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import {
  checkMonitorNow,
  createMonitor,
  deleteMonitor,
  errorLabel,
  fetchMonitor,
  monitorLevels,
  SSL_WARN_DAYS,
  sslDaysLeft,
  updateMonitor,
  type MonitorLevel,
  type Monitor,
  type MonitorDetail,
  type MonitorInput,
} from '@/api/monitors'
import { listProjects, type Project } from '@/api/projects'
import MonitorState from '@/components/monitors/MonitorState.vue'
import MonitorToken from '@/components/monitors/MonitorToken.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'

/**
 * Side panel of one monitor (ADR 0071): settings, the token of a health API, the latest checks and the incidents with
 * their tickets. Without `monitorId` it adds a new monitor. Owner only; the route is not reachable for members.
 */
const props = defineProps<{ monitorId?: string }>()
const emit = defineEmits<{ saved: [monitor: Monitor]; deleted: [id: string] }>()

const router = useRouter()
const isNew = computed(() => props.monitorId === undefined)
const detail = ref<MonitorDetail | null>(null)
const loadError = ref<string | null>(null)
const projects = ref<Project[]>([])
const notice = ref<string | null>(null)
const confirmDelete = ref(false)
const heading = useTemplateRef<HTMLElement>('heading')
const saving = useSubmit()
const removing = useSubmit()
const checking = useSubmit()
const muting = useSubmit()

const levelLabels = { error: 'Error en hoger', critical: 'Critical en hoger', alert: 'Alert en hoger', emergency: 'Alleen emergency' } as const

interface FormState {
  name: string
  kind: Monitor['kind']
  url: string
  project_id: string
  enabled: boolean
  expected_status: number
  min_level: MonitorLevel
  emails: string
}

const form = reactive<FormState>({
  name: '',
  kind: 'health',
  url: '',
  project_id: '',
  enabled: true,
  expected_status: 200,
  min_level: 'critical',
  emails: '',
})

function fill(monitor: Monitor | null): void {
  form.name = monitor?.name ?? ''
  form.kind = monitor?.kind ?? 'health'
  form.url = monitor?.url ?? ''
  form.project_id = monitor?.project?.id ?? ''
  form.enabled = monitor?.enabled ?? true
  form.expected_status = monitor?.expected_status ?? 200
  form.min_level = monitor?.min_level ?? 'critical'
  form.emails = (monitor?.notify_emails ?? []).join('\n')
}

async function load(): Promise<void> {
  detail.value = null
  loadError.value = null
  notice.value = null
  confirmDelete.value = false
  if (props.monitorId === undefined) {
    fill(null)
  } else {
    try {
      detail.value = await fetchMonitor(props.monitorId)
      fill(detail.value)
    } catch (e) {
      loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
    }
  }
  await nextTick()
  heading.value?.focus()
}

watch(() => props.monitorId, load)
onMounted(async () => {
  await load()
  try {
    projects.value = (await listProjects()).sort((a, b) => a.name.localeCompare(b.name, 'nl'))
  } catch {
    // The select then only offers "geen project"; saving still works.
  }
})

function parsedEmails(): string[] {
  return form.emails
    .split(/[\s,;]+/)
    .map((address) => address.trim())
    .filter((address) => address !== '')
}

async function onSubmit(): Promise<void> {
  const input: MonitorInput = {
    name: form.name.trim(),
    url: form.url.trim(),
    project_id: form.project_id === '' ? null : form.project_id,
    enabled: form.enabled,
    expected_status: form.expected_status,
    min_level: form.min_level,
    notify_emails: parsedEmails(),
  }
  const hadToken = Boolean(detail.value?.token)
  const saved = await saving.attempt(() => (isNew.value ? createMonitor({ ...input, kind: form.kind }) : updateMonitor(props.monitorId ?? '', input)))
  if (saved === null) return
  emit('saved', saved)
  if (isNew.value) {
    await router.replace({ name: 'monitor', params: { monitorId: saved.id } })
    return
  }
  if (saved.kind === 'health' && !saved.token) {
    notice.value = hadToken
      ? 'Opgeslagen. Het token hoorde bij het oude adres en is gewist; vul hieronder een nieuw token in.'
      : 'Opgeslagen. Vul hieronder het token in; daarna begint de controle.'
  } else {
    notice.value = saved.enabled === false ? 'Opgeslagen. De controle staat uit.' : 'Opgeslagen. Een nieuwe controle staat klaar.'
  }
  await reloadDetail()
}

async function reloadDetail(): Promise<void> {
  if (props.monitorId === undefined) return
  try {
    detail.value = await fetchMonitor(props.monitorId)
    emit('saved', detail.value)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

async function onCheckNow(): Promise<void> {
  if (props.monitorId === undefined) return
  if (await checking.run(() => checkMonitorNow(props.monitorId ?? ''))) {
    notice.value = 'Controle staat klaar. Ververs het paneel over een halve minuut.'
  }
}

/** Maintenance: keep checking, but make no tickets and send no alerts for a while. `hours` null lifts the mute. */
async function onMute(hours: number | null): Promise<void> {
  const id = props.monitorId
  if (id === undefined) return
  const until = hours === null ? null : new Date(Date.now() + hours * 3_600_000).toISOString()
  if (await muting.run(() => updateMonitor(id, { muted_until: until }))) {
    notice.value = hours === null ? 'Dempen opgeheven.' : `Gedempt voor ${String(hours)} uur: geen tickets en geen meldingen.`
    await reloadDetail()
  }
}

const sslDays = computed(() => (detail.value === null ? null : sslDaysLeft(detail.value)))

async function onDelete(): Promise<void> {
  const id = props.monitorId
  if (id === undefined) return
  if (!(await removing.run(() => deleteMonitor(id)))) return
  emit('deleted', id)
  await router.push({ name: 'monitors' })
}

function onTokenSaved(monitor: Monitor): void {
  emit('saved', monitor)
  if (detail.value !== null) detail.value = { ...detail.value, token: monitor.token }
}

async function onTokenRemoved(): Promise<void> {
  await reloadDetail()
}

const recentChecks = computed(() => (detail.value?.checks ?? []).slice(0, 12))
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="monitor-titel"
  >
    <div class="panel-head">
      <h2
        id="monitor-titel"
        ref="heading"
        tabindex="-1"
      >
        {{ isNew ? 'Nieuwe monitor' : detail?.name ?? 'Monitor' }}
      </h2>
      <RouterLink
        :to="{ name: 'monitors' }"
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
      v-else-if="!isNew && detail === null"
      class="hint"
    >
      Monitor laden…
    </p>
    <template v-else>
      <section
        v-if="detail"
        class="status"
        aria-label="Stand"
      >
        <MonitorState :state="detail.state" />
        <p class="hint">
          <template v-if="detail.last_checked_at">
            Laatst gecontroleerd {{ formatDateTime(detail.last_checked_at) }}<template v-if="detail.last_latency_ms !== null">, {{ detail.last_latency_ms }} ms</template>.
          </template>
          <template v-else>
            Nog niet gecontroleerd.
          </template>
          <template v-if="detail.app_version">
            Versie {{ detail.app_version }}.
          </template>
        </p>
        <p
          v-if="detail.last_error"
          class="form-error"
        >
          {{ errorLabel(detail.last_error) }}
        </p>
        <p
          v-if="detail.logs_error"
          class="hint"
        >
          Logs ophalen lukt niet: {{ errorLabel(detail.logs_error) }}
        </p>
        <ul
          v-if="detail.details && detail.details.length > 0"
          class="subchecks"
        >
          <li
            v-for="check in detail.details"
            :key="check.name"
          >
            <strong>{{ check.name }}</strong>: {{ check.status }}<template v-if="check.detail"> ({{ check.detail }})</template>
          </li>
        </ul>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="checking.busy.value"
          @click="onCheckNow"
        >
          Nu controleren
        </button>
        <p
          v-if="checking.error.value"
          class="form-error"
          role="alert"
        >
          {{ checking.error.value }}
        </p>
        <p
          v-if="detail.ssl_expires_at && sslDays !== null"
          :class="sslDays <= SSL_WARN_DAYS ? 'form-error' : 'hint'"
        >
          Certificaat verloopt op {{ formatDateTime(detail.ssl_expires_at) }}<template v-if="sslDays >= 0"> (nog {{ sslDays }} {{ sslDays === 1 ? 'dag' : 'dagen' }})</template><template v-else> (verlopen)</template>.
        </p>
        <div
          class="mute"
          role="group"
          aria-label="Onderhoud"
        >
          <template v-if="detail.muted_until">
            <p class="hint">
              Gedempt tot {{ formatDateTime(detail.muted_until) }}: wel controleren, geen tickets en geen meldingen.
            </p>
            <button
              type="button"
              class="btn btn-secondary"
              :disabled="muting.busy.value"
              @click="onMute(null)"
            >
              Dempen opheffen
            </button>
          </template>
          <template v-else>
            <span class="hint">Onderhoud, dempen voor:</span>
            <button
              v-for="hours in [1, 4, 24]"
              :key="hours"
              type="button"
              class="btn btn-secondary"
              :disabled="muting.busy.value"
              @click="onMute(hours)"
            >
              {{ hours }} uur
            </button>
          </template>
        </div>
        <p
          v-if="muting.error.value"
          class="form-error"
          role="alert"
        >
          {{ muting.error.value }}
        </p>
      </section>

      <form
        class="monitor-form"
        novalidate
        @submit.prevent="onSubmit"
      >
        <div class="form">
          <label for="monitor-naam">Naam</label>
          <input
            id="monitor-naam"
            v-model="form.name"
            class="input"
            type="text"
            required
            maxlength="80"
            autocomplete="off"
            :aria-invalid="saving.fieldError('name') ? 'true' : undefined"
          >
          <p
            v-if="saving.fieldError('name')"
            class="field-error"
          >
            {{ saving.fieldError('name') }}
          </p>
        </div>
        <fieldset
          v-if="isNew"
          class="kind"
        >
          <legend>Soort controle</legend>
          <label><input
            v-model="form.kind"
            type="radio"
            value="health"
          > Beveiligde health-API</label>
          <label><input
            v-model="form.kind"
            type="radio"
            value="http"
          > Gewone URL (status controleren)</label>
        </fieldset>
        <div class="form">
          <label for="monitor-adres">{{ form.kind === 'health' ? 'Adres van de health-API' : 'Adres' }}</label>
          <input
            id="monitor-adres"
            v-model="form.url"
            class="input"
            type="url"
            required
            maxlength="500"
            autocomplete="off"
            :aria-invalid="saving.fieldError('url') ? 'true' : undefined"
          >
          <p
            v-if="saving.fieldError('url')"
            class="field-error"
          >
            {{ saving.fieldError('url') }}
          </p>
          <p class="hint">
            <template v-if="form.kind === 'health'">
              Het volledige adres van het health-eindpunt, bijvoorbeeld https://app.example/health. Logs komen van hetzelfde adres met /logs erachter. Geen redirects.
            </template>
            <template v-else>
              Elk kwartier een GET op dit adres. Redirects tellen als fout, tenzij je die status verwacht.
            </template>
          </p>
        </div>
        <div
          v-if="form.kind === 'http'"
          class="form"
        >
          <label for="monitor-status">Verwachte statuscode</label>
          <input
            id="monitor-status"
            v-model.number="form.expected_status"
            class="input"
            type="number"
            min="100"
            max="599"
            :aria-invalid="saving.fieldError('expected_status') ? 'true' : undefined"
          >
        </div>
        <div
          v-else
          class="form"
        >
          <label for="monitor-niveau">Logmeldingen die een ticket worden</label>
          <select
            id="monitor-niveau"
            v-model="form.min_level"
            class="input"
          >
            <option
              v-for="level in monitorLevels"
              :key="level"
              :value="level"
            >
              {{ levelLabels[level] }}
            </option>
          </select>
        </div>
        <div class="form">
          <label for="monitor-project">Project (bord en zichtbaarheid)</label>
          <select
            id="monitor-project"
            v-model="form.project_id"
            class="input"
          >
            <option value="">
              Geen project (alleen ik, geen tickets)
            </option>
            <option
              v-for="project in projects"
              :key="project.id"
              :value="project.id"
            >
              {{ project.code }} {{ project.name }}
            </option>
          </select>
          <p class="hint">
            Tickets komen op het bord van dit project. Leden van het project zien de status en krijgen een push.
          </p>
        </div>
        <div class="form">
          <label for="monitor-mail">Mail bij storing, herstel en urgente logs</label>
          <textarea
            id="monitor-mail"
            v-model="form.emails"
            class="input"
            rows="3"
            autocomplete="off"
            placeholder="één adres per regel (max. 5)"
            :aria-invalid="saving.fieldError('notify_emails') || saving.fieldError('notify_emails.0') ? 'true' : undefined"
          />
          <p
            v-if="saving.fieldError('notify_emails') || saving.fieldError('notify_emails.0')"
            class="field-error"
          >
            {{ saving.fieldError('notify_emails') ?? saving.fieldError('notify_emails.0') }}
          </p>
        </div>
        <label class="toggle">
          <input
            v-model="form.enabled"
            type="checkbox"
          >
          Elk kwartier controleren
        </label>
        <p
          v-if="saving.error.value"
          class="form-error"
          role="alert"
        >
          {{ saving.error.value }}
        </p>
        <p
          v-if="notice"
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
        v-if="isNew && form.kind === 'health'"
        class="hint"
      >
        Na het toevoegen vul je hier het token van de health-API in.
      </p>

      <MonitorToken
        v-if="detail && detail.kind === 'health'"
        :key="detail.id"
        :monitor="detail"
        @saved="onTokenSaved"
        @removed="onTokenRemoved"
      />

      <section
        v-if="detail"
        class="section"
        aria-labelledby="monitor-incidenten"
      >
        <h3 id="monitor-incidenten">
          Storingen en logmeldingen
        </h3>
        <p
          v-if="detail.incidents.length === 0"
          class="hint"
        >
          Nog niets gemeld.
        </p>
        <ul
          v-else
          class="incidents"
        >
          <li
            v-for="incident in detail.incidents"
            :key="incident.id"
          >
            <span class="incident-title">{{ incident.kind === 'down' ? 'Storing' : incident.kind === 'ssl' ? 'Certificaat' : 'Log' }}: {{ incident.title }}</span>
            <span class="hint">
              {{ formatDateTime(incident.first_seen_at) }}<template v-if="incident.occurrences > 1">, {{ incident.occurrences }}×</template><template v-if="incident.resolved_at">, afgehandeld {{ formatDateTime(incident.resolved_at) }}</template>
              <template v-if="incident.task_id && detail.project">
                ·
                <RouterLink :to="{ name: 'project-report', params: { id: detail.project.id, reportId: incident.task_id } }">ticket</RouterLink>
              </template>
            </span>
          </li>
        </ul>
      </section>

      <section
        v-if="detail && recentChecks.length > 0"
        class="section"
        aria-labelledby="monitor-controles"
      >
        <h3 id="monitor-controles">
          Laatste controles
        </h3>
        <ul class="checks">
          <li
            v-for="check in recentChecks"
            :key="check.checked_at"
          >
            <span>{{ formatDateTime(check.checked_at) }}</span>
            <span :class="check.ok ? 'ok' : 'bad'">{{ check.ok ? 'goed' : errorLabel(check.error) }}</span>
            <span class="hint">{{ check.latency_ms === null ? '' : `${check.latency_ms} ms` }}</span>
          </li>
        </ul>
      </section>

      <section
        v-if="detail"
        class="section"
      >
        <button
          v-if="!confirmDelete"
          type="button"
          class="btn-link danger"
          @click="confirmDelete = true"
        >
          Monitor verwijderen
        </button>
        <div
          v-else
          class="confirm"
          role="alert"
        >
          <p>Dit verwijdert de monitor met token en historie. Tickets op het bord blijven staan.</p>
          <div class="buttons">
            <button
              type="button"
              class="btn btn-danger"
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
          </div>
          <p
            v-if="removing.error.value"
            class="form-error"
          >
            {{ removing.error.value }}
          </p>
        </div>
      </section>
    </template>
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}

.panel-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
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

.status {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
}

.mute {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.subchecks,
.incidents,
.checks {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.incidents li {
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.incident-title {
  overflow-wrap: anywhere;
}

.checks li {
  display: grid;
  grid-template-columns: auto 1fr auto;
  gap: 8px;
  font-size: 0.875rem;
}

.ok {
  color: var(--tone-green-text);
}

.bad {
  color: var(--color-danger);
}

.monitor-form {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.kind {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0;
  padding: 0;
  border: 0;
}

.kind legend {
  padding: 0;
  margin-bottom: 4px;
  font-weight: 600;
}

.kind label {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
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

.section .incidents,
.section .checks {
  align-self: stretch;
}

.danger {
  color: var(--color-danger);
}

.field-error:empty,
.hint:empty {
  display: none;
}

.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
  align-self: stretch;
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--tone-red-bg);
}
</style>
