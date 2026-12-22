<script setup lang="ts">
import { computed } from 'vue'

import type { Device } from '../model/devices'
import { degrees, watts, type DeviceNow, type RoomNow } from '../model/live'
import { roomSize } from '../model/rooms'
import type { Room } from '../model/schema'
import type { HouseControl } from '../useControl'
import DeviceRow from './DeviceRow.vue'

const props = defineProps<{ room: Room; now: RoomNow | null; devices: Device[]; states: Map<string, DeviceNow>; control: HouseControl }>()
const emit = defineEmits<{ pick: [id: string] }>()
const metres = new Intl.NumberFormat('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const size = computed(() => {
  const { width, depth, area } = roomSize(props.room)
  return `${metres.format(width)} × ${metres.format(depth)} m, ${metres.format(area)} m²`
})
</script>

<template>
  <div>
    <div
      v-if="now !== null && (now.temperature !== null || now.power !== null)"
      class="big"
    >
      <strong v-if="now.temperature !== null">{{ degrees(now.temperature) }}</strong>
      <strong v-if="now.power !== null">{{ watts(now.power) }}</strong>
    </div>
    <p v-if="now?.motion">
      Er is nu beweging.
    </p>
    <ul v-if="devices.length > 0">
      <li
        v-for="d in devices"
        :key="d.id"
      >
        <DeviceRow
          :device="d"
          :now="states.get(d.id)"
          :control="control"
          @pick="emit('pick', d.id)"
        />
      </li>
    </ul>
    <p v-else>
      Geen apparaten in deze ruimte.
    </p>
    <p class="note">
      {{ room.estimated ? `${size}, geschat` : size }}
    </p>
  </div>
</template>

<style scoped>
.big {
  display: flex;
  flex-wrap: wrap;
  gap: 0 24px;
}

strong {
  font-size: 2rem;
  font-weight: 400;
  line-height: 1.2;
  letter-spacing: -0.015em;
}

p {
  margin: 0;
  font-size: 0.875rem;
}

ul {
  margin: 6px -8px 0;
  padding: 0;
  list-style: none;
}

.note {
  margin-top: 8px;
  color: var(--color-text-muted);
  font-size: 0.75rem;
}
</style>
