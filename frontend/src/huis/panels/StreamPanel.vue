<script setup lang="ts">
import type { StreamFacts } from '../model/flow'

defineProps<{ facts: StreamFacts }>()
</script>

<template>
  <div>
    <strong>{{ facts.power }}</strong>
    <p>{{ facts.from }} <span aria-hidden="true">→</span><span class="visually-hidden">naar</span> {{ facts.to }}</p>
    <dl v-if="facts.today !== null">
      <dt>{{ facts.todayName }}</dt>
      <dd>{{ facts.today }}</dd>
    </dl>
    <p
      v-if="facts.note !== null"
      class="note"
    >
      {{ facts.note }}
    </p>
  </div>
</template>

<style scoped>
strong {
  display: block;
  font-size: 2rem;
  font-weight: 400;
  line-height: 1.15;
  letter-spacing: -0.015em;
}

p {
  margin: 0;
  font-size: 0.875rem;
}

dl {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 5px 14px;
  margin: 10px 0 0;
  font-size: 0.875rem;
}

dt {
  color: var(--color-text-muted);
}

dd {
  margin: 0;
  font-weight: 600;
}

.note {
  margin-top: 10px;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
