<script setup lang="ts">
/** The glass card around every panel: a title you can drag, a pin and a cross. */
defineProps<{ title: string; badge?: string | null; live?: boolean; pinned?: boolean; pinnable?: boolean; movable?: boolean }>()
const emit = defineEmits<{ close: []; pin: []; drag: [dx: number, dy: number]; dropped: []; reset: [] }>()

let last: { x: number; y: number } | null = null
function down(e: PointerEvent): void {
  if (!(e.currentTarget instanceof HTMLElement) || (e.target instanceof Element && e.target.closest('button') !== null)) return
  last = { x: e.clientX, y: e.clientY }
  e.currentTarget.setPointerCapture(e.pointerId)
}
function move(e: PointerEvent): void {
  if (last === null) return
  emit('drag', e.clientX - last.x, e.clientY - last.y)
  last = { x: e.clientX, y: e.clientY }
}
function up(): void {
  if (last !== null) emit('dropped')
  last = null
}
const steps: Record<string, [number, number]> = { ArrowLeft: [-24, 0], ArrowRight: [24, 0], ArrowUp: [0, -24], ArrowDown: [0, 24] }
function key(e: KeyboardEvent): void {
  const step = steps[e.key]
  if (step === undefined || e.target !== e.currentTarget) return
  e.preventDefault()
  e.stopPropagation()
  emit('drag', ...step)
  emit('dropped')
}
</script>

<template>
  <section
    class="panel"
    :aria-label="title"
  >
    <header
      :class="{ movable }"
      :tabindex="movable ? 0 : undefined"
      :role="movable ? 'group' : undefined"
      :aria-label="movable ? `${title}, verplaats met de pijltjestoetsen` : undefined"
      v-on="movable ? { pointerdown: down, pointermove: move, pointerup: up, pointercancel: up, keydown: key, dblclick: () => emit('reset') } : {}"
    >
      <h2>{{ title }}</h2>
      <span
        v-if="badge"
        class="badge"
        :class="{ live }"
      >{{ badge }}</span>
      <button
        v-if="pinnable"
        type="button"
        class="icon"
        :aria-pressed="pinned"
        :aria-label="pinned ? 'Paneel losmaken' : 'Paneel vastzetten'"
        :title="pinned ? 'Losmaken' : 'Vastzetten'"
        @click="emit('pin')"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="18"
          height="18"
          :fill="pinned ? 'currentColor' : 'none'"
          stroke="currentColor"
          stroke-width="1.8"
          stroke-linejoin="round"
          stroke-linecap="round"
        ><path d="M9 4h6l-1 6 3 3v2H7v-2l3-3zM12 15v5" /></svg>
      </button>
      <button
        type="button"
        class="icon"
        :aria-label="`${title} sluiten`"
        @click="emit('close')"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="18"
          height="18"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
        ><path d="M6 6l12 12M18 6L6 18" /></svg>
      </button>
    </header>
    <div class="body">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.panel {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--edge);
  border-radius: 20px;
  background: var(--glass);
  box-shadow: 0 10px 34px rgb(60 45 30 / 16%);
  color: var(--color-text);
}

header {
  display: flex;
  flex: none;
  align-items: center;
  gap: 2px;
  min-height: var(--target-min);
  padding: 4px 6px 0 18px;
}

header.movable {
  cursor: grab;
  touch-action: none;
}

header.movable:active {
  cursor: grabbing;
}

header:focus-visible {
  outline: 3px solid var(--color-accent);
  outline-offset: -3px;
  border-radius: 20px;
}

h2 {
  flex: 1;
  min-width: 0;
  margin: 0;
  font-size: 0.9375rem;
  line-height: 1.25;
}

.badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding-right: 6px;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.badge.live::before {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: #2f9e55;
  content: '';
}

.icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 36px;
  height: var(--target-min);
  border: 0;
  background: none;
  color: var(--color-text-muted);
  cursor: pointer;
}

.icon[aria-pressed='true'] {
  color: var(--color-accent);
}

.body {
  overflow: hidden auto;
  overscroll-behavior: contain;
  padding: 2px 18px 18px;
  /* What goes on below fades out, instead of a line cut in half. */
  mask-image: linear-gradient(#000 calc(100% - 18px), transparent);
}
</style>
