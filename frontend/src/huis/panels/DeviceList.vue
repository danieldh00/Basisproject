<script setup lang="ts">
import { computed, ref } from 'vue'

import { filterNames, filterOf, isLoose, isVirtual, type Device, type Filter } from '../model/devices'
import type { DeviceNow } from '../model/live'
import type { HouseModel } from '../model/schema'
import type { HouseControl } from '../useControl'
import DeviceRow from './DeviceRow.vue'

/** Every device and room by name, for searching and for a screen without 3D. */
const props = defineProps<{ model: HouseModel; devices: Device[]; states: Map<string, DeviceNow>; control: HouseControl }>()
const emit = defineEmits<{ pick: [id: string]; room: [level: number, id: string] }>()
const filter = defineModel<Filter | null>('filter', { default: null })
const query = ref('')
const filters = Object.entries(filterNames) as [Filter, string][]

const plain = (text: string): string => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
const groups = computed(() => {
  const words = plain(query.value).split(/\s+/).filter((w) => w !== '')
  const chosen = props.devices.filter((d) => filter.value === null || filterOf(d) === filter.value)
  const fits = (...texts: string[]): boolean => words.every((w) => texts.some((t) => plain(t).includes(w)))
  const rooms = props.model.levels.flatMap((level, i) => level.rooms.map((room) => ({
    level: i,
    id: room.id,
    name: room.name,
    devices: chosen.filter((d) => d.level === level.id && d.room === room.id && fits(d.name, room.name, filterNames[filterOf(d)])),
    matches: words.length > 0 && filter.value === null && fits(room.name),
  })))
  const inRoom = (d: Device): boolean => props.model.levels.some((l) => l.id === d.level && l.rooms.some((r) => r.id === d.room))
  const rest: [string, (d: Device) => boolean][] = [
    ['Buiten en overig', (d) => d.placed && !inRoom(d)],
    // Only what the owner picked in the edit mode.
    ['Automatiseringen en scripts', (d) => isVirtual(d) && d.shown],
    ['Nog te plaatsen', isLoose],
  ]
  const loose = rest.map(([name, belongs]) => ({
    level: -1,
    id: name,
    name,
    devices: chosen.filter((d) => belongs(d) && fits(d.name, name, d.area ?? '', filterNames[filterOf(d)])),
    matches: false,
  }))
  return [...rooms, ...loose].filter((g) => g.devices.length > 0 || g.matches)
})
</script>

<template>
  <div>
    <label>
      <span class="visually-hidden">Zoek een apparaat of kamer</span>
      <input
        v-model="query"
        type="search"
        placeholder="Zoek een apparaat of kamer"
        autocomplete="off"
      >
    </label>
    <div
      class="filters"
      role="group"
      aria-label="Toon alleen"
    >
      <button
        v-for="[id, name] in filters"
        :key="id"
        type="button"
        :aria-pressed="filter === id"
        @click="filter = filter === id ? null : id"
      >
        {{ name }}
      </button>
    </div>
    <p
      v-if="groups.length === 0"
      role="status"
    >
      Niets gevonden.
    </p>
    <section
      v-for="g in groups"
      :key="g.id"
    >
      <h3>
        <button
          v-if="g.level >= 0"
          type="button"
          @click="emit('room', g.level, g.id)"
        >
          {{ g.name }}
        </button>
        <template v-else>
          {{ g.name }}
        </template>
      </h3>
      <DeviceRow
        v-for="d in g.devices"
        :key="d.id"
        :device="d"
        :now="states.get(d.id)"
        :control="control"
        :place="d.hidden ? 'Verborgen in het beeld' : undefined"
        @pick="emit('pick', d.id)"
      />
    </section>
  </div>
</template>

<style scoped>
input {
  width: 100%;
  min-height: var(--target-min);
  padding: 0 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: 22px;
  background: var(--raised);
  color: var(--color-text);
  font: inherit;
}

.filters {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
  margin-top: 8px;
}

.filters button {
  min-height: 38px;
  border: 1px solid var(--color-border-strong);
  border-radius: 19px;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 600;
  cursor: pointer;
}

.filters button[aria-pressed='true'] {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

h3 {
  margin: 12px 0 0;
  padding: 0 8px;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

h3 button {
  min-height: 32px;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
  text-decoration: underline;
  text-decoration-color: rgb(var(--ink) / 25%);
  text-underline-offset: 3px;
}

p {
  margin: 12px 8px;
}
</style>
