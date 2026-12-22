<script setup lang="ts">
import type { Device } from '../model/devices'
import type { DeviceNow } from '../model/live'

/** One line in a list: name, state, and a dot that is filled when the device is on. */
defineProps<{ device: Device; now: DeviceNow | undefined; place?: string }>()
const emit = defineEmits<{ pick: [] }>()
</script>

<template>
  <button
    type="button"
    class="row"
    :class="now?.condition ?? 'unknown'"
    @click="emit('pick')"
  >
    <span class="dot" />
    <span class="name">{{ device.name }}<small v-if="place">{{ place }}</small></span>
    <span
      v-if="(now?.warnings.length ?? 0) > 0"
      class="warning"
    ><span class="visually-hidden">Let op: {{ now?.warnings.join(', ') }}</span><span aria-hidden="true">!</span></span>
    <span class="state">{{ now?.text ?? 'Niet beschikbaar' }}</span>
  </button>
</template>

<style scoped>
.row {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-height: var(--target-min);
  padding: 4px 8px;
  border: 0;
  border-radius: 12px;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  text-align: left;
  cursor: pointer;
}

.row:hover {
  background: rgb(41 37 36 / 6%);
}

.dot {
  flex: none;
  width: 9px;
  height: 9px;
  border: 2px solid #8a8178;
  border-radius: 50%;
}

.on .dot {
  border-color: var(--color-text);
  background: var(--color-text);
}

.unknown .dot {
  border-style: dotted;
}

.name {
  flex: 1;
  min-width: 0;
}

small {
  display: block;
  color: var(--color-text-muted);
}

.state {
  color: var(--color-text-muted);
  font-variant-numeric: tabular-nums;
  text-align: right;
}

.on .state {
  color: var(--color-text);
  font-weight: 600;
}

.warning {
  display: grid;
  flex: none;
  place-items: center;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: #f6cf98;
  font-size: 0.8125rem;
  font-weight: 700;
}
</style>
