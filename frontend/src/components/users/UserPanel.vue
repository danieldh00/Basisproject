<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import type { Project } from '@/api/projects'
import { sendPwaInvite } from '@/api/pwa'
import { createUser, deleteUser, newInvitation, resetTwoFactor, setBlocked, updateUser, type InvitableRole, type User } from '@/api/users'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import UserAppRights from '@/components/users/UserAppRights.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Side panel of Gebruikers (ADR 0026): add a member or change one. The owner ticks the projects the member may see.
 * Every change asks for the password when the last confirmation expired (HTTP 423), then repeats itself.
 * An invitation link is shown once, to send to the member yourself.
 */
const props = defineProps<{ user: User | null; projects: readonly Project[] }>()
const emit = defineEmits<{ saved: [user: User]; deleted: [id: string] }>()
const router = useRouter()

function roleOf(user: User | null): InvitableRole {
  return user?.role === 'builder' || user?.role === 'recipes' ? user.role : 'member'
}

const name = ref(props.user?.name ?? '')
const email = ref(props.user?.email ?? '')
const projectIds = ref<string[]>([...(props.user?.project_ids ?? [])])
const testerIds = ref<string[]>([...(props.user?.tester_project_ids ?? [])])
const role = ref<InvitableRole>(roleOf(props.user))
const invitationUrl = ref<string | null>(null)
/** "Really delete?" is open: deleting cannot be undone, so it asks first. */
const confirmingDelete = ref(false)
const copied = ref(false)
const saving = useSubmit()
/** The action waiting for the password, repeated once it is confirmed. */
const pending = ref<(() => Promise<void>) | null>(null)

const isNew = computed(() => props.user === null)
/** Set right after creating, so switching the panel to the new member keeps the link on screen. */
let createdId: string | null = null

// The panel stays mounted while the owner switches between members: start fresh for another account.
watch(
  () => props.user?.id,
  (id) => {
    name.value = props.user?.name ?? ''
    email.value = props.user?.email ?? ''
    projectIds.value = [...(props.user?.project_ids ?? [])]
    testerIds.value = [...(props.user?.tester_project_ids ?? [])]
    role.value = roleOf(props.user)
    pending.value = null
    confirmingDelete.value = false
    saving.error.value = null
    if (id !== createdId) invitationUrl.value = null
    createdId = null
  },
)

/** Runs an action; on 423 asks for the password and keeps the action to repeat. */
async function guarded(action: () => Promise<void>): Promise<void> {
  const outcome = { expired: false }
  await saving.run(async () => {
    try {
      await action()
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      outcome.expired = true
    }
  })
  pending.value = outcome.expired ? action : null
}

async function onConfirmed(): Promise<void> {
  const action = pending.value
  pending.value = null
  if (action !== null) await guarded(action)
}

function showLink(url: string): void {
  invitationUrl.value = url
  copied.value = false
}

/** The project fields to send: tester (ADR 0076) only counts for a member, in a ticked project. */
function projectRights(): { project_ids: string[]; tester_project_ids: string[] } {
  const visible = role.value === 'recipes' ? [] : projectIds.value
  return { project_ids: visible, tester_project_ids: role.value === 'member' ? testerIds.value.filter((id) => visible.includes(id)) : [] }
}

async function save(): Promise<void> {
  await guarded(async () => {
    if (props.user === null) {
      const created = await createUser({ name: name.value.trim(), email: email.value.trim(), role: role.value, ...projectRights() })
      createdId = created.data.id
      emit('saved', created.data)
      showLink(created.invitation_url)
      await router.replace({ name: 'user', params: { userId: created.data.id } })
      return
    }
    emit('saved', await updateUser(props.user.id, { name: name.value.trim(), role: role.value, ...projectRights() }))
  })
}

async function invite(): Promise<void> {
  const current = props.user
  if (current === null) return
  await guarded(async () => {
    const answer = await newInvitation(current.id)
    emit('saved', answer.data)
    showLink(answer.invitation_url)
  })
}

/** Mails the link to the mobile app; no password needed, it only sends a mail to the user's own address. */
const appInviteSent = ref(false)
async function mailAppInvite(): Promise<void> {
  const current = props.user
  if (current === null) return
  appInviteSent.value = false
  appInviteSent.value = await saving.run(() => sendPwaInvite(current.id))
}

async function toggleBlocked(): Promise<void> {
  const current = props.user
  if (current === null) return
  await guarded(async () => {
    emit('saved', await setBlocked(current.id, current.blocked_at === null))
  })
}

async function resetTwoFactorOf(): Promise<void> {
  const current = props.user
  if (current === null) return
  await guarded(async () => {
    emit('saved', await resetTwoFactor(current.id))
  })
}

async function remove(): Promise<void> {
  const current = props.user
  if (current === null) return
  await guarded(async () => {
    try {
      await deleteUser(current.id)
    } catch (e) {
      // Already deleted in another tab: the outcome the owner wanted.
      if (!(e instanceof ApiError && e.status === 404)) throw e
    }
    emit('deleted', current.id)
    await router.replace({ name: 'users' })
  })
}

async function copyLink(): Promise<void> {
  if (invitationUrl.value === null) return
  try {
    await navigator.clipboard.writeText(invitationUrl.value)
    copied.value = true
  } catch {
    // The link stays visible to copy by hand.
  }
}
</script>

<template>
  <aside
    class="panel card"
    aria-labelledby="gebruiker-titel"
  >
    <div class="panel-head">
      <h2 id="gebruiker-titel">
        {{ isNew ? 'Gebruiker toevoegen' : user?.name }}
      </h2>
      <RouterLink
        :to="{ name: 'users' }"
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
      v-if="!isNew && user === null"
      class="hint"
    >
      Deze gebruiker bestaat niet (meer).
    </p>
    <template v-else>
      <div
        v-if="invitationUrl"
        class="invitation"
        role="status"
      >
        <p class="status">
          Uitnodigingslink (48 uur geldig, eenmalig). Stuur hem zelf naar {{ user?.email ?? email }}; je ziet hem maar één keer.
        </p>
        <input
          class="input"
          type="text"
          readonly
          aria-label="Uitnodigingslink"
          :value="invitationUrl"
          @focus="($event.target as HTMLInputElement).select()"
        >
        <button
          type="button"
          class="btn btn-secondary"
          @click="copyLink"
        >
          {{ copied ? 'Gekopieerd' : 'Link kopiëren' }}
        </button>
      </div>

      <form
        class="form"
        novalidate
        @submit.prevent="save"
      >
        <label for="user-name">Naam</label>
        <input
          id="user-name"
          v-model="name"
          class="input"
          type="text"
          maxlength="100"
          autocomplete="off"
          required
          :aria-invalid="saving.fieldError('name') ? 'true' : undefined"
        >
        <p
          v-if="saving.fieldError('name')"
          class="form-error"
        >
          {{ saving.fieldError('name') }}
        </p>

        <label for="user-email">E-mailadres</label>
        <input
          id="user-email"
          v-model="email"
          class="input"
          type="email"
          maxlength="255"
          autocomplete="off"
          required
          :readonly="!isNew"
          :aria-invalid="saving.fieldError('email') ? 'true' : undefined"
        >
        <p
          v-if="saving.fieldError('email')"
          class="form-error"
        >
          {{ saving.fieldError('email') }}
        </p>

        <fieldset class="projects">
          <legend>Rol</legend>
          <label class="choice">
            <input
              v-model="role"
              type="radio"
              name="user-role"
              value="member"
            >
            Lid: ziet en meldt in de gekozen projecten
          </label>
          <label class="choice">
            <input
              v-model="role"
              type="radio"
              name="user-role"
              value="builder"
            >
            Bouwer: alleen via de AI-koppeling, voor een eigen Claude die bouwt
          </label>
          <label class="choice">
            <input
              v-model="role"
              type="radio"
              name="user-role"
              value="recipes"
            >
            Recepten: eigen recepten en wijnkelder in de telefoon-app, los van die van jou
          </label>
        </fieldset>

        <fieldset
          v-if="role !== 'recipes'"
          class="projects"
        >
          <legend>Projecten die deze gebruiker ziet</legend>
          <p
            v-if="projects.length === 0"
            class="hint"
          >
            Er zijn nog geen projecten.
          </p>
          <template
            v-for="project in projects"
            :key="project.id"
          >
            <label class="choice">
              <input
                v-model="projectIds"
                type="checkbox"
                :value="project.id"
              >
              {{ project.name }}
            </label>
            <label
              v-if="role === 'member' && projectIds.includes(project.id)"
              class="choice tester"
            >
              <input
                v-model="testerIds"
                type="checkbox"
                :value="project.id"
                :aria-label="`Tester van ${project.name}`"
              >
              Tester: mag elke melding op "te testen" goedkeuren of afkeuren
            </label>
          </template>
        </fieldset>

        <button
          type="submit"
          class="btn btn-primary"
          :disabled="saving.busy.value || name.trim() === '' || email.trim() === ''"
        >
          {{ isNew ? 'Toevoegen en uitnodigen' : 'Opslaan' }}
        </button>
      </form>

      <PasswordConfirm
        v-if="pending"
        @confirmed="onConfirmed"
        @cancel="pending = null"
      />
      <p
        v-if="saving.error.value && !saving.fieldError('name') && !saving.fieldError('email')"
        class="form-error"
        role="alert"
      >
        {{ saving.error.value }}
      </p>

      <UserAppRights
        v-if="user && user.role === 'member'"
        :key="user.id"
        :user-id="user.id"
      />

      <div
        v-if="user"
        class="actions"
      >
        <p class="hint">
          {{ user.blocked_at ? 'Geblokkeerd: kan niet inloggen.' : user.two_factor_enabled ? 'Tweestapsverificatie staat aan.' : 'Heeft de uitnodiging nog niet afgerond.' }}
        </p>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="saving.busy.value || user.blocked_at !== null"
          @click="invite"
        >
          Nieuwe uitnodigingslink
        </button>
        <button
          v-if="user.role !== 'builder'"
          type="button"
          class="btn btn-secondary"
          :disabled="saving.busy.value || user.blocked_at !== null"
          @click="mailAppInvite"
        >
          App-uitnodiging mailen
        </button>
        <p
          v-if="appInviteSent"
          role="status"
          class="hint"
        >
          Uitnodiging voor de app is onderweg.
        </p>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="saving.busy.value || !user.two_factor_enabled"
          @click="resetTwoFactorOf"
        >
          Tweestapsverificatie resetten
        </button>
        <button
          type="button"
          class="btn btn-secondary"
          :disabled="saving.busy.value"
          @click="toggleBlocked"
        >
          {{ user.blocked_at ? 'Deblokkeren' : 'Blokkeren' }}
        </button>
        <button
          v-if="!confirmingDelete"
          type="button"
          class="btn btn-secondary danger"
          :disabled="saving.busy.value"
          @click="confirmingDelete = true"
        >
          Verwijderen
        </button>
        <div
          v-else
          class="confirm"
          role="group"
          aria-label="Verwijderen bevestigen"
        >
          <p class="status">
            {{ user.name }} kan daarna nooit meer inloggen; sessies, AI-koppelingen en bouwtokens stoppen meteen.
            Meldingen en het logboek houden de naam. Dit kun je niet ongedaan maken.
          </p>
          <span class="buttons">
            <button
              type="button"
              class="btn btn-danger"
              :disabled="saving.busy.value"
              @click="remove"
            >
              Definitief verwijderen
            </button>
            <button
              type="button"
              class="btn btn-secondary"
              @click="confirmingDelete = false"
            >
              Annuleren
            </button>
          </span>
        </div>
      </div>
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
}

.close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
}

.invitation,
.actions {
  display: flex;
  flex-direction: column;
  gap: 8px;
  align-items: stretch;
}

.actions {
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

.projects {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin: 0;
  padding: 0;
  border: 0;
}

.projects legend {
  margin-bottom: 4px;
  font-weight: 600;
}

.choice {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
  font-weight: 400;
}

.choice input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.tester {
  padding-left: 32px;
  color: var(--color-text-muted);
}

.hint,
.status {
  margin: 0;
}

.confirm {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.btn-secondary.danger {
  color: var(--color-danger);
}
</style>
