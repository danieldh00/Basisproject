<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { fetchPushState, savePushTopic, type PushTopicSwitch } from '@/api/push'
import { useSubmit } from '@/composables/useSubmit'

import { clientFor } from '../client'
import { offline } from '../state'

/** One switch per kind of notification (ADR 0079). The server decides which kinds this user has; a tap saves at once. */
const LABELS: Record<string, { name: string; hint: string }> = {
  questions: { name: 'Open vragen', hint: 'Er wacht een vraag op jouw antwoord' },
  testing: { name: 'Te testen', hint: 'Een taak wacht op jouw akkoord' },
  mentions: { name: 'Getagd', hint: 'Iemand noemt je met @ in een reactie' },
  new_reports: { name: 'Nieuwe taken', hint: 'Iemand anders maakt een taak of melding' },
  monitors: { name: 'Storingen', hint: 'Een app is onbereikbaar of weer hersteld' },
  cook_timers: { name: 'Kooktimers', hint: 'Een timer in een recept is afgelopen' },
  lists: { name: 'Lijstjes', hint: 'Iemand anders wijzigt een gedeeld lijstje' },
}

const topics = ref<PushTopicSwitch[]>([])
const { busy, error, run } = useSubmit()

onMounted(() => run(async () => {
  topics.value = (await fetchPushState(null, clientFor('push'))).topics
}))

async function change(entry: PushTopicSwitch, event: Event): Promise<void> {
  const box = event.target as HTMLInputElement
  const saved = await run(async () => {
    topics.value = await savePushTopic(entry.topic, box.checked, clientFor('push'))
  })
  if (!saved) box.checked = entry.enabled
}
</script>

<template>
  <fieldset class="topics">
    <legend>Waarvoor wil je een melding?</legend>
    <template
      v-for="entry in topics"
      :key="entry.topic"
    >
      <label
        v-if="LABELS[entry.topic]"
        class="topic"
      >
        <span class="text">
          {{ LABELS[entry.topic]?.name }}
          <span class="hint">{{ LABELS[entry.topic]?.hint }}</span>
        </span>
        <input
          type="checkbox"
          :checked="entry.enabled"
          :disabled="busy || offline"
          @change="change(entry, $event)"
        >
      </label>
    </template>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <p class="hint">
      Geldt voor al je toestellen.
    </p>
  </fieldset>
</template>

<style scoped>
.topics {
  width: 100%;
  min-width: 0;
  margin: 6px 0 0;
  padding: 0;
  border: 0;
}

legend {
  padding: 0;
  font-weight: 600;
}

.topic {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: var(--target-min);
  margin: 0;
  padding: 8px 0;
  border-bottom: 1px solid var(--color-border);
  font-size: 1rem;
}

.text {
  flex: 1;
  min-width: 0;
}

.text .hint {
  display: block;
  font-weight: 400;
}

.topic input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.topics > .hint {
  margin-top: 8px;
}
</style>
