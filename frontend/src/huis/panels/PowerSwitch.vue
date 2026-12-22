<script setup lang="ts">
/** On or off. Shows what Home Assistant says; while a command is on its way it says so instead of guessing. */
defineProps<{ on: boolean; name: string; busy: boolean; disabled: boolean }>()
const emit = defineEmits<{ toggle: [] }>()
</script>

<template>
  <button
    type="button"
    role="switch"
    class="switch"
    :class="{ busy }"
    :aria-checked="on"
    :aria-label="name"
    :aria-busy="busy"
    :disabled="disabled || busy"
    @click="emit('toggle')"
  >
    <span class="track"><span class="knob" /></span>
  </button>
</template>

<style scoped>
.switch {
  display: grid;
  flex: none;
  place-items: center;
  width: 60px;
  height: var(--target-min);
  padding: 0;
  border: 0;
  border-radius: 22px;
  background: none;
  cursor: pointer;
}

.switch:disabled {
  cursor: default;
}

.switch:disabled:not(.busy) {
  opacity: 0.45;
}

.track {
  display: block;
  width: 50px;
  height: 30px;
  padding: 3px;
  border-radius: 15px;
  background: #8a8178;
  transition: background 160ms ease;
}

.knob {
  display: block;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 4px rgb(40 30 20 / 35%);
  transition: transform 160ms ease;
}

[aria-checked='true'] .track {
  background: var(--color-accent);
}

[aria-checked='true'] .knob {
  transform: translateX(20px);
}

.busy .knob {
  animation: wait 700ms ease-in-out infinite alternate;
}

@keyframes wait {
  to {
    opacity: 0.45;
  }
}

@media (prefers-reduced-motion: reduce) {
  .track,
  .knob {
    transition: none;
  }

  .busy .knob {
    opacity: 0.6;
    animation: none;
  }
}
</style>
