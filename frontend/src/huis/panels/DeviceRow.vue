<script setup lang="ts">
import { computed } from 'vue'

import type { Device } from '../model/devices'
import type { DeviceNow } from '../model/live'
import type { HouseControl } from '../useControl'
import PowerSwitch from './PowerSwitch.vue'

/** One line in a list: name, state, a dot that is filled when the device is on, and a switch when it may go at once. */
const props = defineProps<{ device: Device; now: DeviceNow | undefined; place?: string; control: HouseControl }>()
const emit = defineEmits<{ pick: [] }>()
const ability = computed(() => {
  const found = props.control.ability(props.device.id)
  return found === null || found.confirm || found.on === null || !found.ready ? null : { on: found.on }
})
const problem = computed(() => props.control.problem(props.device.id))
</script>

<template>
  <div class="line">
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
    <PowerSwitch
      v-if="ability !== null"
      :on="ability.on"
      :name="`${device.name} aan of uit`"
      :busy="control.busy(device.id)"
      :disabled="!control.enabled.value"
      @toggle="control.send({ device: device.id, action: 'power', value: !ability.on })"
    />
  </div>
  <p
    v-if="ability !== null && problem !== null"
    class="problem"
    role="alert"
  >
    {{ problem }}
  </p>
</template>

<style scoped>
.line {
  display: flex;
  align-items: center;
}

.problem {
  margin: 0 8px 6px;
  padding: 8px 12px;
  border-radius: 12px;
  background: var(--warm);
  font-size: 0.8125rem;
}

.row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex: 1;
  min-width: 0;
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
  background: rgb(var(--ink) / 6%);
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
