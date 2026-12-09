<script setup lang="ts">
import { computed, ref, watch } from 'vue'

import type { ActivitySummary } from '@/api/activity'
import { projectStatusLabels, type Project, type ProjectStatus } from '@/api/projects'

import { groupByStatus } from './board'
import ProjectCard from './ProjectCard.vue'

/**
 * Design C "Bord per status": one column per status. On a phone (< 720 px, ADR 0032) one column at a time,
 * picked with a row of status buttons above it; the buttons are hidden on wider screens.
 */
const props = defineProps<{
  projects: readonly Project[]
  selectedId: string | null
  /** GitHub activity per project id (ADR 0022); projects without one show no badges. */
  activity?: ReadonlyMap<string, ActivitySummary>
}>()

const columns = computed(() => groupByStatus(props.projects))

/** Column shown on a phone. Starts at "Actief", the column the owner works from. */
const shown = ref<ProjectStatus>('active')

// A selected project (direct link, or just saved with another status) brings its column into view.
watch(
  () => props.projects.find((project) => project.id === props.selectedId)?.status,
  (status) => {
    if (status !== undefined) shown.value = status
  },
  { immediate: true },
)
</script>

<template>
  <div class="board-wrap">
    <div
      class="column-picker"
      role="group"
      aria-label="Kolom tonen"
    >
      <button
        v-for="column in columns"
        :key="column.status"
        type="button"
        class="pick"
        :aria-pressed="shown === column.status"
        @click="shown = column.status"
      >
        {{ projectStatusLabels[column.status] }}
        <span class="pick-count">{{ column.projects.length }}</span>
      </button>
    </div>
    <div class="board">
      <section
        v-for="column in columns"
        :key="column.status"
        class="column"
        :class="{ shown: shown === column.status }"
        :aria-labelledby="`kolom-${column.status}`"
      >
        <h2
          :id="`kolom-${column.status}`"
          class="column-title"
        >
          {{ projectStatusLabels[column.status] }}
          <span class="count">{{ column.projects.length }}</span>
        </h2>
        <ul
          v-if="column.projects.length > 0"
          class="cards"
        >
          <li
            v-for="project in column.projects"
            :key="project.id"
          >
            <ProjectCard
              :project="project"
              :selected="project.id === selectedId"
              :activity="activity?.get(project.id) ?? null"
            />
          </li>
        </ul>
        <p
          v-else
          class="empty"
        >
          Geen projecten
        </p>
      </section>
    </div>
  </div>
</template>

<style scoped>
.board {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
  gap: 16px;
  align-items: start;
}

.column {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 12px;
  border-radius: var(--radius-md);
  background: var(--color-column);
}

.column-title {
  display: flex;
  justify-content: space-between;
  margin: 0;
  padding: 4px 6px;
  font-size: 0.875rem;
  font-weight: 600;
}

.count {
  color: var(--color-text-muted);
  font-weight: 500;
}

.cards {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.empty {
  margin: 0;
  padding: 4px 6px 8px;
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.board-wrap {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.column-picker {
  display: none;
}

/* Phone (ADR 0032): status buttons as a segmented row, and only the chosen column, full width. */
@media (width < 720px) {
  .column-picker {
    display: grid;
    grid-auto-columns: minmax(0, 1fr);
    grid-auto-flow: column;
    gap: 4px;
    padding: 4px;
    border-radius: var(--radius-md);
    background: var(--color-column);
  }

  .pick {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: var(--target-min);
    padding: 4px 2px;
    border: 0;
    border-radius: var(--radius-sm);
    background: none;
    color: var(--color-text-muted);
    font: inherit;
    font-size: 0.8125rem;
    line-height: 1.2;
    cursor: pointer;
  }

  .pick[aria-pressed='true'] {
    background: var(--color-surface);
    color: var(--color-text);
    font-weight: 600;
  }

  .pick-count {
    font-variant-numeric: tabular-nums;
  }

  .board {
    display: block;
  }

  .column:not(.shown) {
    display: none;
  }
}
</style>
