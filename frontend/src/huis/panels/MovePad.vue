<script setup lang="ts">
/** Moves and turns what is chosen in the edit mode, step by step. */
defineProps<{ turn: number }>()
const emit = defineEmits<{ nudge: [x: number, y: number]; turn: [degrees: number] }>()
</script>

<template>
  <div class="moves">
    <div
      class="pad"
      role="group"
      aria-label="Schuiven"
    >
      <button
        type="button"
        class="up"
        aria-label="Naar achteren"
        @click="emit('nudge', 0, 1)"
      >
        ↑
      </button>
      <button
        type="button"
        class="left"
        aria-label="Naar links"
        @click="emit('nudge', -1, 0)"
      >
        ←
      </button>
      <button
        type="button"
        class="right"
        aria-label="Naar rechts"
        @click="emit('nudge', 1, 0)"
      >
        →
      </button>
      <button
        type="button"
        class="down"
        aria-label="Naar voren"
        @click="emit('nudge', 0, -1)"
      >
        ↓
      </button>
    </div>
    <div
      class="turn"
      role="group"
      aria-label="Draaien"
    >
      <button
        type="button"
        aria-label="Linksom draaien"
        @click="emit('turn', 15)"
      >
        ↺
      </button>
      <button
        type="button"
        aria-label="Rechtsom draaien"
        @click="emit('turn', -15)"
      >
        ↻
      </button>
      <span>{{ turn }}°</span>
    </div>
  </div>
</template>

<style scoped>
.moves {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

button {
  width: var(--target-min);
  min-height: var(--target-min);
  padding: 0;
  border: 1px solid var(--color-border-strong);
  border-radius: 22px;
  background: var(--raised);
  color: var(--color-text);
  font: inherit;
  font-size: 1.125rem;
  font-weight: 600;
  cursor: pointer;
}

.pad {
  display: grid;
  grid-template-areas: '. up .' 'left . right' '. down .';
  grid-template-columns: repeat(3, var(--target-min));
}

.up { grid-area: up; }
.left { grid-area: left; }
.right { grid-area: right; }
.down { grid-area: down; }

.turn {
  display: grid;
  grid-template-columns: repeat(2, var(--target-min));
  gap: 4px;
  text-align: center;
}

.turn span {
  grid-column: 1 / -1;
  font-size: 0.875rem;
  font-variant-numeric: tabular-nums;
}
</style>
