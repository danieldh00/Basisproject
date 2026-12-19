<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, onUpdated, ref, useId } from 'vue'

// Long text (a project description, a report body) is cut to a few lines; "Meer lezen" opens all of it.
const props = withDefaults(defineProps<{ lines?: number }>(), { lines: 4 })

const text = ref<HTMLElement | null>(null)
const open = ref(false)
const cut = ref(false)
const id = useId()
let observer: ResizeObserver | null = null

// Measured again when the text changes (live refresh) or the width changes (turning the phone). Not while open,
// because the open text always fits and the "Minder" button has to stay.
function measure(): void {
  const el = text.value
  if (el === null || open.value) return
  cut.value = el.scrollHeight > el.clientHeight + 1
}

onMounted(() => {
  void nextTick(measure)
  if (typeof ResizeObserver !== 'undefined' && text.value !== null) {
    observer = new ResizeObserver(measure)
    observer.observe(text.value)
  }
})
onUpdated(measure)
onBeforeUnmount(() => {
  observer?.disconnect()
})
</script>

<template>
  <div class="clamp">
    <div
      :id="id"
      ref="text"
      class="clamp-text"
      :class="{ open }"
      :style="{ '--lines': props.lines }"
    >
      <slot />
    </div>
    <button
      v-if="cut"
      type="button"
      class="clamp-toggle"
      :aria-expanded="open"
      :aria-controls="id"
      @click="open = !open"
    >
      {{ open ? 'Minder' : 'Meer lezen' }}
    </button>
  </div>
</template>
