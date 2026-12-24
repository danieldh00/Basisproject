<script setup lang="ts">
import type { LightNote } from './model/lightWork'

/** The light that the server computes: one folded line under the title, with the progress behind it (ADR 0103). */
defineProps<{ note: LightNote }>()
const emit = defineEmits<{ show: [] }>()
</script>

<template>
  <details
    class="light"
    :class="note.tone"
  >
    <summary>
      <span>{{ note.title }}</span>
      <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        width="16"
        height="16"
        fill="none"
        stroke="currentColor"
        stroke-width="2.4"
        stroke-linecap="round"
        stroke-linejoin="round"
      ><path d="M6 9l6 6 6-6" /></svg>
    </summary>
    <div class="glass box">
      <progress
        v-if="note.percent !== null"
        max="100"
        :value="note.percent"
        aria-label="Licht uitrekenen"
      >
        {{ note.percent }}%
      </progress>
      <p
        v-for="text in note.lines"
        :key="text"
      >
        {{ text }}
      </p>
      <button
        v-if="note.tone === 'ready'"
        type="button"
        class="btn btn-primary"
        @click="emit('show')"
      >
        Nu tonen
      </button>
    </div>
  </details>
</template>

<style scoped src="./chips.css"></style>
<style scoped>
.light {
  position: relative;
}

summary {
  display: flex;
  align-items: center;
  gap: 8px;
  width: max-content;
  max-width: 100%;
  min-height: var(--target-min);
  font-size: 0.9375rem;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  list-style: none;
  cursor: pointer;
}

summary::-webkit-details-marker {
  display: none;
}

summary svg {
  flex: none;
}

[open] > summary svg {
  transform: rotate(180deg);
}

/* As the line of the overview above it: a round mark in front. */
summary::before {
  display: grid;
  flex: none;
  place-items: center;
  box-sizing: border-box;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  font-size: 0.8125rem;
  font-weight: 700;
  content: '';
}

.busy > summary::before {
  border: 3px solid #c98500;
  border-right-color: transparent;
  animation: turn 2.4s linear infinite;
}

.ready > summary::before {
  background: #23713d;
  color: #fff;
  content: '✓' / '';
}

.trouble > summary::before {
  background: #d58a1e;
  color: #1f1a14;
  content: '!' / '';
}

/* Over the picture: opening it moves nothing. */
.box {
  position: absolute;
  z-index: 2;
  top: 100%;
  left: 0;
  display: grid;
  gap: 4px;
  box-sizing: border-box;
  width: min(288px, 100vw - 32px);
  padding: 14px 16px;
  border-radius: 18px;
  font-size: 0.875rem;
}

p {
  margin: 0;
}

p:first-of-type {
  font-weight: 600;
}

p:last-of-type:not(:first-of-type) {
  color: var(--color-text-muted);
}

.btn {
  justify-self: start;
  margin-top: 6px;
}

progress {
  width: 100%;
  height: 8px;
  margin: 2px 0 6px;
  overflow: hidden;
  border: 0;
  border-radius: 4px;
  background: rgb(var(--ink) / 14%);
  appearance: none;
}

progress::-webkit-progress-bar {
  background: transparent;
}

progress::-webkit-progress-value {
  border-radius: 4px;
  background: #c98500;
}

progress::-moz-progress-bar {
  border-radius: 4px;
  background: #c98500;
}

@keyframes turn {
  to {
    transform: rotate(1turn);
  }
}

@media (prefers-reduced-motion: reduce) {
  .busy > summary::before {
    animation: none;
  }
}
</style>
