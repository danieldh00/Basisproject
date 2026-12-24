<script setup lang="ts">
import type { HouseContext } from './context'
import HouseStage from './HouseStage.vue'
import type { HouseDevices } from './model/devices'
import type { HouseModel } from './model/schema'
import type { HouseSource } from './source'
import type { Arrange } from './useArrange'
import { useHouse } from './useHouse'
import { useLightWork } from './useLightWork'

/** The house with its devices: starts the live values and hands them to the stage. Another list or another layout flows through. */
const props = defineProps<{ model: HouseModel; file: HouseDevices; source: HouseSource; arrange: Arrange; example?: boolean }>()
const context: HouseContext = {
  model: props.model,
  get file() {
    return props.file
  },
  source: props.source,
  arrange: props.arrange,
  data: useHouse(props.model, () => props.file, props.source),
  light: useLightWork(props.source.light),
}
</script>

<template>
  <HouseStage
    :model="model"
    :context="context"
    :example="example"
  />
</template>
