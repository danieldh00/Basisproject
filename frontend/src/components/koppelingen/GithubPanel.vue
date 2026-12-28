<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, reactive, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { isPasswordConfirmed } from '@/api/auth'
import { ApiError } from '@/api/errors'
import {
  completeGithubApp,
  completeGithubInstall,
  deleteGithubApp,
  fetchGithubApp,
  githubFlowErrorLabel,
  startGithubApp,
  startGithubInstall,
  type GithubAppStatus,
} from '@/api/github'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'
import { formatDateTime } from '@/format'
import { leave } from '@/leave'

import GithubPermissions from './GithubPermissions.vue'

/**
 * Sets up GitHub as a GitHub App (ADR 0021) in three clicks: create the app on GitHub (manifest), pick the
 * repositories on GitHub, done. GitHub sends the owner back to the callback routes, which hand the one-time code or
 * installation id to the API; the queue does the rest while this panel polls.
 */
const props = defineProps<{
  status: GithubAppStatus | null
  callback?: 'created' | 'installed'
}>()
const emit = defineEmits<{ changed: [status: GithubAppStatus] }>()

const POLL_MS = 2000
const POLL_ATTEMPTS = 60

const route = useRoute()
const router = useRouter()
const heading = useTemplateRef<HTMLHeadingElement>('heading')
const githubForm = useTemplateRef<HTMLFormElement>('githubForm')

const action = useSubmit()
const removing = useSubmit()
const askPassword = ref(false)
const confirmDelete = ref(false)
const timedOut = ref(false)
const manifestForm = reactive({ action: '', manifest: '' })
let afterConfirm: (() => Promise<void>) | null = null

/** The API names what is wrong with a step (an expired state, an app that already exists) per field. */
function actionError(): string | null {
  const fields = ['state', 'app', 'code', 'installation_id'] as const
  for (const field of fields) {
    const message = action.fieldError(field)
    if (message !== undefined) return message
  }
  return action.error.value
}
let pollTimer: ReturnType<typeof setTimeout> | null = null

function stopPolling(): void {
  if (pollTimer !== null) clearTimeout(pollTimer)
  pollTimer = null
}

function changed(status: GithubAppStatus): void {
  emit('changed', status)
  if (status.pending !== null) poll(POLL_ATTEMPTS)
}

/** Follows the queue until it is done (or gives up and says so). */
function poll(attemptsLeft: number): void {
  stopPolling()
  timedOut.value = false
  pollTimer = setTimeout(() => {
    void (async () => {
      const latest = await action.attempt(() => fetchGithubApp())
      if (latest === null) return
      emit('changed', latest)
      if (latest.pending === null) return
      if (attemptsLeft <= 1) {
        timedOut.value = true
        return
      }
      poll(attemptsLeft - 1)
    })()
  }, POLL_MS)
}

/** GitHub sent the owner back: pass the code or installation id on, then show the normal panel. */
async function finishCallback(kind: 'created' | 'installed'): Promise<void> {
  const state = typeof route.query.state === 'string' ? route.query.state : ''
  const status = await action.attempt(async () => {
    if (kind === 'created') {
      const code = typeof route.query.code === 'string' ? route.query.code : ''
      return completeGithubApp(code, state)
    }
    const installationId = Number(typeof route.query.installation_id === 'string' ? route.query.installation_id : '')
    return completeGithubInstall(installationId, state)
  })
  await router.replace({ name: 'github-koppeling' })
  if (status !== null) changed(status)
}

onMounted(async () => {
  heading.value?.focus()
  if (props.callback !== undefined) {
    await finishCallback(props.callback)
  } else if (props.status?.pending) {
    poll(POLL_ATTEMPTS)
  }
})
watch(() => props.status?.pending, (pending) => {
  if (pending === null || pending === undefined) stopPolling()
})
onBeforeUnmount(stopPolling)

/** A 423 means the confirmation expired between the check and the change. */
function needsPassword(error: unknown): boolean {
  return error instanceof ApiError && error.status === 423
}

async function withConfirmedPassword(submit: ReturnType<typeof useSubmit>, run: () => Promise<void>): Promise<void> {
  const status = { confirmed: false }
  const ok = await submit.run(async () => {
    status.confirmed = await isPasswordConfirmed()
  })
  if (!ok) return
  if (status.confirmed) {
    await run()
  } else {
    afterConfirm = run
    askPassword.value = true
  }
}

async function onPasswordConfirmed(): Promise<void> {
  askPassword.value = false
  const run = afterConfirm
  afterConfirm = null
  if (run) await run()
}

function onPasswordCancel(): void {
  askPassword.value = false
  afterConfirm = null
}

async function createApp(): Promise<void> {
  const outcome = { expired: false }
  const form = await action.attempt(async () => {
    try {
      return await startGithubApp()
    } catch (e) {
      if (!needsPassword(e)) throw e
      outcome.expired = true
      return null
    }
  })
  if (outcome.expired) {
    afterConfirm = createApp
    askPassword.value = true
    return
  }
  if (form === null) return
  manifestForm.action = form.action
  manifestForm.manifest = form.manifest
  await nextTick()
  githubForm.value?.submit()
}

async function install(): Promise<void> {
  const url = await action.attempt(() => startGithubInstall())
  if (url !== null) leave.to(url)
}

async function remove(): Promise<void> {
  const outcome = { expired: false }
  const status = await removing.attempt(async () => {
    try {
      return await deleteGithubApp()
    } catch (e) {
      if (!needsPassword(e)) throw e
      outcome.expired = true
      return null
    }
  })
  if (outcome.expired) {
    afterConfirm = remove
    askPassword.value = true
    return
  }
  if (status === null) return
  confirmDelete.value = false
  emit('changed', status)
}

function onCreate(): void {
  void withConfirmedPassword(action, createApp)
}

function onRemove(): void {
  void withConfirmedPassword(removing, remove)
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="github-titel"
  >
    <div class="panel-head">
      <h2
        id="github-titel"
        ref="heading"
        tabindex="-1"
      >
        GitHub instellen
      </h2>
      <RouterLink
        :to="{ name: 'koppelingen' }"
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
      v-if="actionError() !== null"
      class="form-error"
      role="alert"
    >
      {{ actionError() }}
    </p>

    <PasswordConfirm
      v-if="askPassword"
      @confirmed="onPasswordConfirmed"
      @cancel="onPasswordCancel"
    />

    <p
      v-else-if="status === null"
      class="hint"
    >
      Laden…
    </p>

    <template v-else-if="status.pending !== null">
      <p
        class="status"
        role="status"
      >
        {{ status.pending === 'creating' ? 'De app wordt aangemaakt…' : 'De installatie wordt gecontroleerd…' }}
      </p>
      <p
        v-if="timedOut"
        class="hint"
      >
        Dit duurt langer dan verwacht. Draait de queue op de server? Ververs de pagina om het opnieuw te bekijken.
      </p>
    </template>

    <template v-else>
      <p
        v-if="status.error !== null"
        class="form-error"
        role="alert"
      >
        {{ githubFlowErrorLabel(status.error) }}
      </p>

      <template v-if="status.app === null">
        <ol class="steps">
          <li>Je maakt op GitHub een eigen app voor dit dashboard aan (één klik, alleen issues lezen).</li>
          <li>Je kiest op GitHub welke repo's het dashboard mag zien.</li>
          <li>Elke gekozen repo wordt een project; de issues komen elke 5 minuten binnen als taken.</li>
        </ol>
        <p class="hint">
          Er worden geen tokens getoond of overgetypt: de sleutels van de app gaan rechtstreeks versleuteld de database in.
        </p>
        <button
          type="button"
          class="btn btn-primary"
          :disabled="action.busy.value"
          @click="onCreate"
        >
          GitHub-app aanmaken
        </button>
      </template>

      <template v-else>
        <dl class="facts">
          <dt>App</dt>
          <dd>
            <a
              :href="status.app.html_url"
              target="_blank"
              rel="noopener noreferrer"
            >{{ status.app.name }}</a>
          </dd>
          <template v-if="status.installation !== null">
            <dt>Geïnstalleerd bij</dt>
            <dd>{{ status.installation.account ?? 'onbekend' }}</dd>
            <template v-if="status.installation.installed_at !== null">
              <dt>Sinds</dt>
              <dd>{{ formatDateTime(status.installation.installed_at) }}</dd>
            </template>
          </template>
        </dl>

        <template v-if="status.installation === null">
          <p class="hint">
            De app bestaat. Kies nu op GitHub welke repo's het dashboard mag zien.
          </p>
          <button
            type="button"
            class="btn btn-primary"
            :disabled="action.busy.value"
            @click="install"
          >
            Repo's kiezen op GitHub
          </button>
        </template>
        <template v-else>
          <p class="hint">
            Gekozen repo's worden vanzelf projecten (een project dat die repo al had, wordt gekoppeld). Repo's
            toevoegen of weghalen doe je op GitHub; het dashboard volgt binnen 5 minuten.
          </p>
          <a
            v-if="status.installation.url !== null"
            :href="status.installation.url"
            class="btn btn-secondary link-button"
            target="_blank"
            rel="noopener noreferrer"
          >Repo's wijzigen op GitHub</a>
          <GithubPermissions
            :installation="status.installation"
            @changed="changed"
          />
        </template>

        <div
          v-if="confirmDelete"
          class="confirm"
        >
          <span>De koppeling verdwijnt en de app wordt bij GitHub verwijderd uit je account. Projecten en taken blijven
            staan, maar issues komen niet meer binnen. De app zelf kun je daarna nog weggooien via
            <a
              :href="status.app.settings_url"
              target="_blank"
              rel="noopener noreferrer"
            >de instellingen op GitHub</a>.</span>
          <p
            v-if="removing.error.value"
            class="form-error"
            role="alert"
          >
            {{ removing.error.value }}
          </p>
          <span class="buttons">
            <button
              type="button"
              class="btn btn-primary"
              :disabled="removing.busy.value"
              @click="onRemove"
            >
              Koppeling verwijderen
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
        <button
          v-else
          type="button"
          class="btn-link"
          @click="confirmDelete = true"
        >
          Koppeling verwijderen
        </button>
      </template>
    </template>

    <!-- GitHub's manifest flow needs a real form POST to github.com (CSP form-action allows it). -->
    <form
      ref="githubForm"
      class="hidden-form"
      method="post"
      :action="manifestForm.action || undefined"
      aria-hidden="true"
    >
      <input
        type="hidden"
        name="manifest"
        :value="manifestForm.manifest"
      >
    </form>
  </aside>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 16px;
  padding: 20px;
}

.panel-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  align-self: stretch;
  gap: 12px;
}

h2 {
  margin: 0;
  font-size: var(--text-lg);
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

.status,
.steps,
.facts {
  margin: 0;
}

.steps {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding-left: 20px;
}

.facts {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 4px 12px;
}

.facts dt {
  color: var(--color-text-muted);
}

.facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.link-button {
  display: inline-flex;
  align-items: center;
  text-decoration: none;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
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

.hidden-form {
  display: none;
}
</style>
