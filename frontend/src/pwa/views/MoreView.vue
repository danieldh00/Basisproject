<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { useSubmit } from '@/composables/useSubmit'
import { session } from '@/session'
import { setTheme, theme } from '@/theme'

import PushTopics from '../components/PushTopics.vue'
import { disablePush, enablePush, pushEnabled, pushSupport } from '../push'
import { hasPart, offline } from '../state'

const support = pushSupport()
const enabled = ref(false)
const denied = ref(false)
const { busy, error, run } = useSubmit()

onMounted(async () => {
  if (support === 'ready' && hasPart('push')) {
    try {
      enabled.value = await pushEnabled()
    } catch {
      enabled.value = false // offline or server unreachable: shown as off until the next visit
    }
  }
})

async function toggle(): Promise<void> {
  denied.value = false
  await run(async () => {
    if (enabled.value) {
      await disablePush()
      enabled.value = false
    } else {
      enabled.value = await enablePush()
      denied.value = !enabled.value
    }
  })
}

/**
 * Meer (ADR 0053): account and the things that belong to the app itself. Sign-out is in the avatar menu. No version
 * number here on purpose; the app updates itself.
 */
</script>

<template>
  <main class="page">
    <section class="card">
      <h2>{{ session.user?.name }}</h2>
      <p class="hint">
        {{ session.user?.email }}
      </p>
    </section>
    <section
      v-if="hasPart('push')"
      id="push"
      class="card stack"
    >
      <h2>Pushmeldingen</h2>
      <p
        v-if="support === 'needs-home-screen'"
        class="hint"
      >
        Op een iPhone of iPad werken pushmeldingen alleen als de app op je beginscherm staat. Tik op Delen en kies <strong>Zet op beginscherm</strong>, en open de app dan vanaf het icoon.
      </p>
      <p
        v-else-if="support === 'unsupported'"
        class="hint"
      >
        Deze browser ondersteunt geen pushmeldingen.
      </p>
      <template v-else>
        <p class="hint">
          Zet meldingen aan op dit toestel en kies daarna waarvoor je er een krijgt.
        </p>
        <button
          type="button"
          class="btn"
          :class="{ primary: !enabled }"
          :disabled="busy || offline"
          @click="toggle"
        >
          {{ enabled ? 'Pushmeldingen uitzetten' : 'Pushmeldingen aanzetten' }}
        </button>
        <p
          v-if="denied"
          class="hint"
        >
          Je hebt meldingen geweigerd. Zet ze aan in de instellingen van je telefoon of browser en probeer opnieuw.
        </p>
        <p
          v-if="error"
          class="form-error"
          role="alert"
        >
          {{ error }}
        </p>
        <PushTopics v-if="enabled" />
      </template>
    </section>
    <section class="card stack">
      <h2 id="weergave">
        Weergave
      </h2>
      <div
        class="segmented themes"
        role="group"
        aria-labelledby="weergave"
      >
        <button
          type="button"
          :aria-pressed="theme === 'dark'"
          @click="setTheme('dark')"
        >
          Donker
        </button>
        <button
          type="button"
          :aria-pressed="theme === 'light'"
          @click="setTheme('light')"
        >
          Licht
        </button>
      </div>
    </section>
    <section class="card">
      <h2>Offline</h2>
      <p class="hint">
        Zonder verbinding zie je de laatst bekeken gegevens. Wijzigen kan alleen online, zodat niets dubbel wordt opgeslagen.
      </p>
    </section>
  </main>
</template>

<style scoped>
.themes {
  width: 100%;
  max-width: 320px;
}
</style>
