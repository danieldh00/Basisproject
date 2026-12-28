<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { getAccessState, setAccessCheck, type AccessState } from '@/api/access'
import { ApiError } from '@/api/errors'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Owner's switch for the Cloudflare Access check (ADR 0027). Turn it off before removing the Access app in
 * Cloudflare; after that the app's own sign-in with 2FA is the only gate.
 */
const state = ref<AccessState | null>(null)
const loading = useSubmit()
const saving = useSubmit()
const confirming = ref(false)
let wanted: boolean | null = null

onMounted(async () => {
  await loading.run(async () => {
    state.value = await getAccessState()
  })
})

async function change(enabled: boolean): Promise<void> {
  wanted = enabled
  let expired = false
  await saving.run(async () => {
    try {
      state.value = await setAccessCheck(enabled)
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      expired = true
    }
  })
  confirming.value = expired
}

async function onConfirmed(): Promise<void> {
  confirming.value = false
  if (wanted !== null) await change(wanted)
}
</script>

<template>
  <section
    class="card"
    aria-labelledby="access-title"
  >
    <h2 id="access-title">
      Cloudflare Access
    </h2>
    <p
      v-if="loading.error.value"
      class="form-error"
      role="alert"
    >
      {{ loading.error.value }}
    </p>
    <template v-else-if="state">
      <p
        v-if="!state.configured"
        class="hint"
      >
        Niet ingesteld op de server: alleen de eigen inlog met tweestapsverificatie beschermt het dashboard.
      </p>
      <template v-else>
        <p class="status">
          {{ state.enabled ? 'Aan: elk verzoek moet via Cloudflare Access komen.' : 'Uit: alleen de eigen inlog met tweestapsverificatie beschermt het dashboard.' }}
        </p>
        <p
          v-if="state.enabled"
          class="hint"
        >
          Zet dit uit vóór je de Access-app in Cloudflare weghaalt, anders kom je er niet meer in.
        </p>
        <p
          v-else
          class="hint"
        >
          Weer aanzetten kan alleen als je via Cloudflare Access binnenkomt.
        </p>
        <button
          type="button"
          class="btn"
          :disabled="saving.busy.value || (!state.enabled && !state.through_access)"
          @click="change(!state.enabled)"
        >
          {{ state.enabled ? 'Access-controle uitzetten' : 'Access-controle aanzetten' }}
        </button>
        <p
          v-if="saving.error.value"
          class="form-error"
          role="alert"
        >
          {{ saving.fieldError('enabled') ?? saving.error.value }}
        </p>
      </template>
    </template>
    <PasswordConfirm
      v-if="confirming"
      @confirmed="onConfirmed"
      @cancel="confirming = false"
    />
  </section>
</template>

<style scoped>
h2 {
  margin: 0 0 12px;
  font-size: var(--text-lg);
}
</style>
