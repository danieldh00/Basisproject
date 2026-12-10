<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchNotifyQuestions, setNotifyQuestions } from '@/api/auth'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Meldingen (ADR 0044): one switch for the mail about an open question. The mail only links to the card; answering
 * happens in the dashboard.
 */
const { busy, error, run } = useSubmit()
const enabled = ref(true)
const loaded = ref(false)

onMounted(async () => {
  await run(async () => {
    enabled.value = await fetchNotifyQuestions()
    loaded.value = true
  })
})

async function toggle(event: Event): Promise<void> {
  const wanted = (event.target as HTMLInputElement).checked
  const ok = await run(async () => {
    enabled.value = await setNotifyQuestions(wanted)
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
        Mail mij als er een vraag voor mij openstaat
      </label>
      <p class="hint">
        De mail bevat de vraag en een link naar de melding. Antwoorden kan alleen in het dashboard.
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
