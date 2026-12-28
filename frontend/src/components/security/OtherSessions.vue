<script setup lang="ts">
import { ref } from 'vue'

import { endOtherSessions } from '@/api/auth'
import { useSubmit } from '@/composables/useSubmit'
import { devicePushEndpoint } from '@/pwa/push'

/**
 * "Overal elders uitloggen" (ADR 0030): withdraws "Ingelogd blijven" on every device and ends the other sessions and their push messages.
 * This browser stays signed in for now, but has to sign in again (with 2FA) once its session expires.
 */
const { busy, error, run } = useSubmit()
const done = ref(false)

async function submit(): Promise<void> {
  done.value = false
  done.value = await run(async () => {
    await endOtherSessions(await devicePushEndpoint())
  })
}
</script>

<template>
  <section
    class="card"
    aria-labelledby="sessions-title"
  >
    <h2 id="sessions-title">
      Ingelogde apparaten
    </h2>
    <div class="form">
      <p class="hint">
        Kwijt je een apparaat of heb je "Ingelogd blijven" aangezet op een apparaat dat niet van jou is? Log dan overal
        elders uit. Dit apparaat blijft ingelogd tot de sessie verloopt; zet daarna bij het inloggen opnieuw "Ingelogd blijven" aan. Koppelingen met Claude blijven werken.
      </p>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="done"
        class="hint"
        role="status"
      >
        Je bent op alle andere apparaten uitgelogd. Meldingen komen daar niet meer binnen.
      </p>
      <button
        class="btn btn-secondary"
        type="button"
        :disabled="busy"
        @click="submit"
      >
        Overal elders uitloggen
      </button>
    </div>
  </section>
</template>

<style scoped>
h2 {
  margin: 0 0 12px;
  font-size: var(--text-lg);
}

.btn {
  margin-top: 8px;
  align-self: flex-start;
}
</style>
