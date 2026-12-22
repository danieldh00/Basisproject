<script setup lang="ts">
import { computed } from 'vue'

import type { Device } from '../model/devices'
import { consumes, degrees, kwh, watts, type DeviceNow } from '../model/live'
import type { LoadHistory } from '../useHistory'
import { useHistory } from '../useHistory'
import type { HouseControl } from '../useControl'
import DeviceControls from './DeviceControls.vue'
import DayLine from './DayLine.vue'

/** One device: what it does now, its controls, what it used today and its last 24 hours. */
const props = defineProps<{ device: Device; now: DeviceNow; load: LoadHistory; control: HouseControl; live: boolean }>()
const chart = computed(() => props.device.entities.power ?? props.device.entities.temperature)
const { data, status } = useHistory(() => (chart.value === undefined ? null : { device: props.device.id }), props.load)
const rows = computed(() => (chart.value === undefined ? [] : (data.value?.series[chart.value] ?? [])))
/** What the controls already show is not repeated as text. */
const CONTROLLED = ['Helderheid', 'Kleur van het licht', 'Schakelaar', 'Ingesteld']
const facts = computed(() => (props.control.ability(props.device.id) === null ? props.now.facts : props.now.facts.filter((f) => !CONTROLLED.includes(f.name))))
const measures = computed(() => props.device.entities.power !== undefined)
</script>

<template>
  <div>
    <strong :class="{ off: now.condition !== 'on' }">{{ now.text }}</strong>
    <p v-if="now.condition === 'unknown'">
      {{ live ? 'Home Assistant heeft nu geen waarde van dit apparaat.' : 'Van dit moment is niets bekend over dit apparaat.' }}
    </p>
    <p
      v-for="warning in now.warnings"
      :key="warning"
      class="warning"
    >
      {{ warning }}
    </p>
    <DeviceControls
      :device="device"
      :control="control"
    />
    <dl v-if="facts.length > 0 || now.today !== null">
      <template v-if="now.today !== null">
        <dt>{{ consumes(device) ? 'Verbruik vandaag' : 'Vandaag' }}</dt>
        <dd>{{ kwh(now.today) }}</dd>
      </template>
      <template
        v-for="fact in facts"
        :key="fact.name"
      >
        <dt>{{ fact.name }}</dt>
        <dd>{{ fact.value }}</dd>
      </template>
    </dl>
    <p
      v-if="!live"
      class="note"
    >
      {{ measures && now.power !== null ? 'Gemiddelde van dat uur. ' : '' }}Bedienen kan weer als je terug bent bij live.
    </p>
    <template v-else-if="chart !== undefined">
      <DayLine
        v-if="data !== null"
        :rows="rows"
        :start="data.start"
        :end="data.end"
        :format="measures ? watts : degrees"
        :name="measures ? 'Vermogen' : 'Temperatuur'"
        :from-zero="measures"
      />
      <p
        v-else
        class="note"
        role="status"
      >
        {{ status === 'failed' ? 'De laatste 24 uur zijn nu niet op te halen.' : 'Laatste 24 uur ophalen…' }}
      </p>
    </template>
    <p
      v-if="device.estimated"
      class="note"
    >
      Plek in huis is geschat.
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

strong.off {
  color: var(--color-text-muted);
}

p {
  margin: 0;
  font-size: 0.875rem;
}

.warning {
  margin-top: 8px;
  padding: 8px 12px;
  border-radius: 12px;
  background: var(--warm);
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
  text-align: right;
}

.note {
  margin-top: 10px;
  color: var(--color-text-muted);
  font-size: 0.75rem;
}
</style>
