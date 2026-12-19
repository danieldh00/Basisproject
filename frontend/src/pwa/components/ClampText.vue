<script setup lang="ts">
import { nextTick, onMounted, ref, useId } from 'vue'

// Long text (a project description, a report body) is cut to a few lines; "Meer lezen" opens all of it.
const props = withDefaults(defineProps<{ lines?: number }>(), { lines: 4 })

const text = ref<HTMLElement | null>(null)
const open = ref(false)
const cut = ref(false)
const id = useId()

onMounted(() => {
  void nextTick(() => {
    const el = text.value
    cut.value = el !== null && el.scrollHeight > el.clientHeight + 1
  })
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
