<script setup lang="ts">
import { computed } from 'vue'

import type { ActivitySummary } from '@/api/activity'
import { projectStatusLabels, type Project } from '@/api/projects'

import { groupByStatus } from './board'
import ProjectCard from './ProjectCard.vue'

/** Design C "Bord per status": one column per status. On a phone the columns scroll sideways. */
const props = defineProps<{
  projects: readonly Project[]
  selectedId: string | null
  /** GitHub activity per project id (ADR 0022); projects without one show no badges. */
  activity?: ReadonlyMap<string, ActivitySummary>
}>()

const columns = computed(() => groupByStatus(props.projects))
</script>

<template>
  <div
    class="board"
    data-layout-scroll-x
  >
    <section
      v-for="column in columns"
      :key="column.status"
      class="column"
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

/* Phone: columns side by side at a readable width, scrolling sideways (kanban pattern). */
@media (width < 720px) {
  .board {
    display: flex;
    overflow-x: auto;
    scroll-snap-type: x mandatory;
    margin: 0 calc(-1 * var(--space-page));
    padding: 0 var(--space-page) 8px;
  }

  .column {
    flex: 0 0 min(280px, 80vw);
    scroll-snap-align: start;
  }
}
</style>
