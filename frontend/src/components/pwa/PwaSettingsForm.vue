<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPwaSettings, pwaPartLabels, pwaPartNames, pwaRoleLabels, pwaRoles, savePwaSettings, type PwaPartName, type PwaRole, type PwaSettings } from '@/api/pwa'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Owner's switchboard for the mobile app (ADR 0053): the module as a whole and, per part, on/off and the roles that may
 * use it. The server enforces it on every call the app makes; this form only changes the stored values.
 */
const settings = ref<PwaSettings | null>(null)
const loading = useSubmit()
const saving = useSubmit()
const confirming = ref(false)
const saved = ref(false)

onMounted(async () => {
  await loading.run(async () => {
    settings.value = await fetchPwaSettings()
  })
})

function hasRole(part: PwaPartName, role: PwaRole): boolean {
  return settings.value?.parts[part].roles.includes(role) ?? false
}

function toggleRole(part: PwaPartName, role: PwaRole): void {
  if (settings.value === null) return
  const current = settings.value.parts[part].roles
  settings.value.parts[part].roles = current.includes(role) ? current.filter((candidate) => candidate !== role) : pwaRoles.filter((candidate) => candidate === role || current.includes(candidate))
  saved.value = false
}

async function save(): Promise<void> {
  const draft = settings.value
  if (draft === null) return
  let expired = false
  saved.value = false
  const ok = await saving.run(async () => {
    try {
      settings.value = await savePwaSettings(draft)
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      expired = true
    }
  })
  confirming.value = expired
  saved.value = ok && !expired
}

async function onConfirmed(): Promise<void> {
  confirming.value = false
  await save()
}
</script>

<template>
  <p
    v-if="loading.error.value"
    class="form-error"
    role="alert"
  >
    {{ loading.error.value }}
  </p>
  <p
    v-else-if="settings === null"
    class="hint"
  >
    Laden…
  </p>
  <form
    v-else
    class="form"
    novalidate
    @submit.prevent="save"
  >
    <section
      class="card"
      aria-labelledby="pwa-module"
    >
      <h2 id="pwa-module">
        App op de telefoon
      </h2>
      <label class="check">
        <input
          v-model="settings.enabled"
          type="checkbox"
          @change="saved = false"
        >
        Zet de app aan (adres <code>/pwa</code>)
      </label>
      <p class="hint">
        Uit: de app opent niet meer en de server weigert elke aanroep van de app. Het gewone dashboard blijft werken.
      </p>
    </section>

    <section
      v-for="part in pwaPartNames"
      :key="part"
      class="card"
      :aria-labelledby="`pwa-${part}`"
    >
      <h2 :id="`pwa-${part}`">
        {{ pwaPartLabels[part].label }}
      </h2>
      <p class="hint">
        {{ pwaPartLabels[part].hint }}
      </p>
      <label class="check">
        <input
          v-model="settings.parts[part].enabled"
          type="checkbox"
          :disabled="!settings.enabled"
          @change="saved = false"
        >
        Aan
      </label>
      <fieldset :disabled="!settings.enabled || !settings.parts[part].enabled">
        <legend>Wie mag dit gebruiken</legend>
        <label
          v-for="role in pwaRoles"
          :key="role"
          class="check"
        >
          <input
            type="checkbox"
            :checked="hasRole(part, role)"
            @change="toggleRole(part, role)"
          >
          {{ pwaRoleLabels[role] }}
        </label>
      </fieldset>
    </section>

    <p
      v-if="saving.error.value"
      class="form-error"
      role="alert"
    >
      {{ saving.error.value }}
    </p>
    <p
      v-if="saved"
      role="status"
    >
      Opgeslagen.
    </p>
    <div>
      <button
        type="submit"
        class="btn primary"
        :disabled="saving.busy.value"
      >
        Opslaan
      </button>
    </div>
    <PasswordConfirm
      v-if="confirming"
      @confirmed="onConfirmed"
      @cancel="confirming = false"
    />
  </form>
</template>

<style scoped>
.check {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 32px;
}

/* Targets of at least 24 px (WCAG 2.2). */
.check input {
  width: 24px;
  height: 24px;
  margin: 0;
}

fieldset {
  margin: 8px 0 0;
  padding: 0;
  border: 0;
}

legend {
  margin-bottom: 4px;
  font-size: var(--text-md);
  font-weight: 500;
}
</style>
