<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { fetchUpdateState, startUpdate, type UpdateState } from '@/api/appUpdate'
import { ApiError } from '@/api/errors'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { formatDateTime } from '@/format'

/**
 * "Nu updaten" (ADR 0046, on Instellingen → Versie). The server does not update itself: it asks the host, which
 * pulls the new version, migrates, restarts and rolls back when the start fails. This panel starts that after a
 * password confirmation and follows the host's report. The connection drops for a moment while the app restarts;
 * failed polls are expected then and simply retried.
 */
const props = defineProps<{ updateAvailable: boolean | null }>()
const emit = defineEmits<{ finished: [] }>()

const POLL_MS = 3000
const state = ref<UpdateState | null>(null)
const loadError = ref<string | null>(null)
const startError = ref<string | null>(null)
const starting = ref(false)
const confirming = ref(false)
const waiting = ref(false) // we asked for an update and wait for the host to report on it
let force = false
let startedBefore: string | null = null
let timer: ReturnType<typeof setInterval> | null = null

const run = computed(() => state.value?.run ?? null)
const busy = computed(() => waiting.value || state.value?.pending === true || run.value?.state === 'bezig')
const failed = computed(() => run.value?.state === 'mislukt')
const canStart = computed(() => state.value?.supported === true && !busy.value && (props.updateAvailable === true || failed.value))

const progress = computed(() => {
  if (state.value?.pending) return 'Aanvraag verstuurd; de server pakt hem zo op.'
  if (run.value?.state === 'bezig') return run.value.message
  return waiting.value ? 'Aanvraag verstuurd; de server pakt hem zo op.' : null
})

async function refresh(): Promise<void> {
  try {
    state.value = await fetchUpdateState()
    loadError.value = null
    const now = state.value.run
    // Done = the host reported a run that started after our request (not the report of an earlier run).
    if (waiting.value && now !== null && now.state !== 'bezig' && !state.value.pending && now.started_at !== startedBefore) {
      waiting.value = false
      if (now.state === 'geslaagd') emit('finished')
    }
  } catch (e) {
    // Mid-restart the app is briefly unreachable: keep waiting; only report when we are not following an update.
    if (!busy.value) loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
  if (!busy.value) stopPolling()
}

function startPolling(): void {
  timer ??= setInterval(() => void refresh(), POLL_MS)
}

function stopPolling(): void {
  if (timer !== null) clearInterval(timer)
  timer = null
}

onMounted(async () => {
  await refresh()
  if (busy.value) startPolling()
})
onBeforeUnmount(stopPolling)

async function begin(retry: boolean): Promise<void> {
  force = retry
  startedBefore = run.value?.started_at ?? null
  startError.value = null
  starting.value = true
  try {
    state.value = await startUpdate(retry)
    waiting.value = true
    startPolling()
  } catch (e) {
    if (e instanceof ApiError && e.status === 423) confirming.value = true
    else startError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  } finally {
    starting.value = false
  }
}

async function onConfirmed(): Promise<void> {
  confirming.value = false
  await begin(force)
}
</script>

<template>
  <section
    v-if="state?.supported || loadError"
    class="card update"
    aria-labelledby="update-title"
  >
    <h2 id="update-title">
      Updaten
    </h2>
    <p
      v-if="loadError"
      class="form-error"
      role="alert"
    >
      Status laden mislukt: {{ loadError }}
    </p>
    <template v-else>
      <p
        v-if="progress"
        class="status"
        role="status"
      >
        {{ progress }}
      </p>
      <p
        v-else-if="run?.state === 'geslaagd'"
        class="status ok"
        role="status"
      >
        Bijgewerkt: {{ run.message }} <span class="hint">({{ formatDateTime(run.finished_at ?? '') }})</span>
        Vernieuw de pagina om het nieuwe scherm te laden.
      </p>
      <p
        v-else-if="run?.state === 'mislukt'"
        class="form-error"
        role="alert"
      >
        Laatste update mislukt: {{ run.message }}
      </p>
      <p
        v-else-if="run?.state === 'ongewijzigd'"
        class="hint"
      >
        <template v-if="updateAvailable">
          Bij de laatste poging ({{ formatDateTime(run.finished_at ?? '') }}) stond er nog geen nieuwe versie klaar op de
          server. Probeer het opnieuw.
        </template>
        <template v-else>
          {{ run.message }}
        </template>
      </p>
      <p class="hint">
        De server werkt zichzelf elk kwartier bij. Met deze knop begint het nu. Migraties lopen mee; lukt de start niet,
        dan gaat de server vanzelf terug naar de vorige versie. Het dashboard is een moment niet bereikbaar.
      </p>
      <button
        type="button"
        class="btn"
        :disabled="!canStart || starting"
        @click="begin(failed)"
      >
        {{ failed ? 'Opnieuw proberen' : 'Nu updaten' }}
      </button>
      <p
        v-if="startError"
        class="form-error"
        role="alert"
      >
        {{ startError }}
      </p>
    </template>
    <PasswordConfirm
      v-if="confirming"
      @confirmed="onConfirmed"
      @cancel="confirming = false"
    />
  </section>
  <p
    v-else-if="state && !state.supported"
    class="hint"
  >
    Updaten vanuit de app is op deze server nog niet ingericht. De server werkt zichzelf wel elk kwartier bij.
  </p>
</template>

<style scoped>
.update {
  margin-top: 16px;
}

.status {
  margin: 0 0 12px;
  font-weight: 600;
}

.hint {
  margin: 0 0 12px;
  max-width: 70ch;
}
</style>
