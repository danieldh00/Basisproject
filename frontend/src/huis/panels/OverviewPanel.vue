<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import type { HouseContext } from '../context'
import { isOutdoors, type Device } from '../model/devices'
import { watts } from '../model/live'
import { overviewOf } from '../model/overview'
import DeviceRow from './DeviceRow.vue'

/** What needs attention and what is on in the whole house, each with its switch. */
const props = defineProps<{ context: HouseContext }>()
const emit = defineEmits<{ pick: [id: string] }>()

const states = computed(() => props.context.data.devices.value)
const present = computed(() => props.context.data.live.value && props.context.data.moment.live.value)
const overview = computed(() => overviewOf(props.context.file.devices, states.value, props.context.data.energy.value.use, present.value))
const known = computed(() => [...states.value.values()].some((s) => s.condition !== 'unknown'))

/** A lamp that is switched off here keeps its line, so it can go on again and nothing moves under the finger. */
const lit = ref(new Set<string>())
watch(() => overview.value.lamps, (lamps) => {
  if (present.value) for (const d of lamps) lit.value.add(d.id)
}, { immediate: true })
const lamps = computed(() => {
  const on = new Set(overview.value.lamps.map((d) => d.id))
  return props.context.file.devices.filter((d) => on.has(d.id) || (present.value && lit.value.has(d.id) && states.value.get(d.id)?.condition === 'quiet'))
})
/** On a phone the lamps start folded, so everything else is in sight at once. */
const unfolded = window.matchMedia('(width >= 700px)').matches

const rooms = computed(() => new Map(props.context.model.levels.flatMap((l) => l.rooms.map((r) => [`${l.id}:${r.id}`, r.name] as const))))
const placeOf = (d: Device): string | undefined => (isOutdoors(d) ? 'Buiten' : (rooms.value.get(`${d.level}:${d.room ?? ''}`) ?? d.area ?? undefined))
function detailOf(d: Device): string | undefined {
  const finish = states.value.get(d.id)?.facts.find((f) => f.name === 'Klaar om')
  return finish === undefined ? placeOf(d) : `Klaar om ${finish.value}`
}
</script>

<template>
  <p
    v-if="!known"
    role="status"
  >
    Er zijn nu geen gegevens.
  </p>
  <div v-else>
    <template v-if="overview.alerts !== null">
      <h3>Let op</h3>
      <p v-if="overview.alerts.length === 0">
        Niets om op te letten.
      </p>
      <DeviceRow
        v-for="d in overview.alerts"
        :key="d.id"
        :device="d"
        :now="states.get(d.id)"
        :control="context.data.control"
        :place="states.get(d.id)?.warnings.join(', ')"
        @pick="emit('pick', d.id)"
      />
    </template>

    <h3>Staat aan</h3>
    <p v-if="lamps.length === 0 && overview.others.length === 0">
      Er staat niets aan.
    </p>
    <details
      v-if="lamps.length > 0"
      :open="unfolded"
    >
      <summary>
        <span class="name">Lampen</span>
        <span class="count">{{ overview.lamps.length === 0 ? 'Uit' : `${String(overview.lamps.length)} aan` }}</span>
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="16"
          height="16"
          fill="none"
          stroke="currentColor"
          stroke-width="2.4"
          stroke-linecap="round"
          stroke-linejoin="round"
        ><path d="M6 9l6 6 6-6" /></svg>
      </summary>
      <DeviceRow
        v-for="d in lamps"
        :key="d.id"
        :device="d"
        :now="states.get(d.id)"
        :control="context.data.control"
        :place="placeOf(d)"
        @pick="emit('pick', d.id)"
      />
    </details>
    <DeviceRow
      v-for="d in overview.others"
      :key="d.id"
      :device="d"
      :now="states.get(d.id)"
      :control="context.data.control"
      :place="detailOf(d)"
      @pick="emit('pick', d.id)"
    />
    <p
      v-if="overview.rest !== null"
      class="rest"
    >
      <span class="name">Overig verbruik<small>Altijd aan, klein of niet gemeten</small></span>
      <span class="count">{{ watts(overview.rest) }}</span>
    </p>

    <template v-if="overview.silent.length > 0">
      <h3>Geen contact</h3>
      <DeviceRow
        v-for="d in overview.silent"
        :key="d.id"
        :device="d"
        :now="states.get(d.id)"
        :control="context.data.control"
        :place="placeOf(d)"
        @pick="emit('pick', d.id)"
      />
    </template>
  </div>
</template>

<style scoped>
h3 {
  margin: 10px 0 0;
  padding: 0 8px;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

h3:first-child {
  margin-top: 0;
}

p {
  margin: 6px 8px;
  font-size: 0.875rem;
}

summary,
.rest {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: var(--target-min);
  margin: 0;
  /* In line with the names in the rows, which have a dot in front. */
  padding: 4px 8px 4px 27px;
  font-size: 0.875rem;
}

summary {
  border-radius: 12px;
  cursor: pointer;
  list-style: none;
}

summary::-webkit-details-marker {
  display: none;
}

summary:hover {
  background: rgb(var(--ink) / 6%);
}

summary svg {
  flex: none;
}

[open] > summary svg {
  transform: rotate(180deg);
}

.name {
  flex: 1;
  min-width: 0;
}

.count {
  font-variant-numeric: tabular-nums;
  font-weight: 600;
  white-space: nowrap;
}

.rest small {
  display: block;
  color: var(--color-text-muted);
}
</style>
