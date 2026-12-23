<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchNotifyQuestions, setNotifyQuestions } from '@/api/auth'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Meldingen (ADR 0044): one switch for the mail about an open question. The mail links to the card; answering happens
 * in the dashboard, or by replying to the mail when the Microsoft 365 koppeling is active (ADR 0045).
 */
const { busy, error, run } = useSubmit()
const enabled = ref(true)
const replyByMail = ref(false)
const loaded = ref(false)

onMounted(async () => {
  await run(async () => {
    const state = await fetchNotifyQuestions()
    enabled.value = state.notifyQuestions
    replyByMail.value = state.replyByMail
    loaded.value = true
  })
})

async function toggle(event: Event): Promise<void> {
  const wanted = (event.target as HTMLInputElement).checked
  const ok = await run(async () => {
    enabled.value = (await setNotifyQuestions(wanted)).notifyQuestions
  })
  if (!ok) {
    ;(event.target as HTMLInputElement).checked = enabled.value
  }
}
</script>

<template>
  <section
    class="card"
    aria-labelledby="notifications-title"
  >
    <h2 id="notifications-title">
      Meldingen
    </h2>
    <div class="form">
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <label class="check">
        <input
          type="checkbox"
          :checked="enabled"
          :disabled="busy || !loaded"
          @change="toggle"
        >
        Mail mij als er een vraag voor mij openstaat of iemand mij tagt
      </label>
      <p class="hint">
        De mail bevat de vraag of reactie en een link naar de melding.
        {{ replyByMail ? 'Je kunt antwoorden in het dashboard of op de mail zelf, vanaf het adres van je dashboardaccount.' : 'Antwoorden kan alleen in het dashboard.' }}
      </p>
    </div>
  </section>
</template>

<style scoped>
h2 {
  margin: 0 0 12px;
  font-size: 1.125rem;
}

.check {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
  font-weight: 400;
  cursor: pointer;
}

/* 24px: minimum target size (WCAG 2.5.8), checked by the e2e layout test. */
.check input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
