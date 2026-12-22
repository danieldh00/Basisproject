<script setup lang="ts">
import type { HouseContext } from './context'
import HouseStage from './HouseStage.vue'
import type { HouseDevices } from './model/devices'
import type { HouseModel } from './model/schema'
import type { HouseSource } from './source'
import { useHouse } from './useHouse'

/** The house with its devices: starts the live values and hands them to the stage. Another list of devices makes a new one. */
const props = defineProps<{ model: HouseModel; file: HouseDevices; source: HouseSource; example?: boolean }>()
const context: HouseContext = { model: props.model, file: props.file, source: props.source, data: useHouse(props.file, props.source) }
</script>

<template>
  <HouseStage
    :model="model"
    :context="context"
    :example="example"
  />
</template>
