<script setup lang="ts">
import { computed } from 'vue'

import type { HouseContext } from '../context'
import type { Filter } from '../model/devices'
import { streamFacts } from '../model/flow'
import DeviceList from './DeviceList.vue'
import DevicePanel from './DevicePanel.vue'
import EnergyPanel from './EnergyPanel.vue'
import OverviewPanel from './OverviewPanel.vue'
import RoomPanel from './RoomPanel.vue'
import StreamPanel from './StreamPanel.vue'
import WeatherPanel from './WeatherPanel.vue'

/** The content that belongs to a panel id; used on the 3D page and in the list for a screen without 3D. */
const props = defineProps<{ id: string; context: HouseContext }>()
const emit = defineEmits<{ device: [id: string]; room: [level: number, id: string] }>()
const filter = defineModel<Filter | null>('filter', { default: null })

const moment = props.context.data.moment
const kind = computed(() => props.id.split(':')[0])
const object = computed(() => props.id.split(':')[1] ?? '')
const file = computed(() => props.context.file)
const at = (seen: string | null): number => (seen === null ? Date.now() : Date.parse(seen))
const values = computed(() => {
  const { devices, rooms, energy, weather, seenAt } = props.context.data
  return { devices: devices.value, rooms: rooms.value, energy: energy.value, weather: weather.value, at: at(seenAt.value) }
})
const device = computed(() => file.value.devices.find((d) => d.id === object.value))
const deviceState = computed(() => values.value.devices.get(object.value))
const room = computed(() => props.context.model.levels.flatMap((l) => l.rooms.map((r) => ({ r, level: l.id }))).find(({ r }) => r.id === object.value))
</script>

<template>
  <WeatherPanel
    v-if="kind === 'weather'"
    :weather="values.weather"
    :at="moment.at.value"
  />
  <EnergyPanel
    v-else-if="kind === 'energy'"
    :file="file"
    :energy="values.energy"
    :value="context.data.value"
    :load="context.source.history"
    :at="values.at"
    :moment="moment"
    :weather="values.weather"
  />
  <OverviewPanel
    v-else-if="kind === 'overview'"
    :context="context"
    @pick="(q) => emit('device', q)"
  />
  <DeviceList
    v-else-if="kind === 'list'"
    v-model:filter="filter"
    :model="context.model"
    :devices="file.devices"
    :states="values.devices"
    :control="context.data.control"
    @pick="(q) => emit('device', q)"
    @room="(level, q) => emit('room', level, q)"
  />
  <DevicePanel
    v-else-if="kind === 'device' && device !== undefined && deviceState !== undefined"
    :key="object"
    :device="device"
    :now="deviceState"
    :load="context.source.history"
    :control="context.data.control"
    :live="moment.live.value"
  />
  <StreamPanel
    v-else-if="kind === 'stream'"
    :facts="streamFacts(object, file, values.energy, values.devices, moment.live.value ? context.data.today : null)"
  />
  <RoomPanel
    v-else-if="kind === 'room' && room !== undefined"
    :room="room.r"
    :now="values.rooms.get(object) ?? null"
    :devices="file.devices.filter((d) => d.room === object && d.level === room?.level)"
    :states="values.devices"
    :control="context.data.control"
    @pick="(q) => emit('device', q)"
  />
</template>
