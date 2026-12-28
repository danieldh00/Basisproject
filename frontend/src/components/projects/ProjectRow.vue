<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import type { ActivitySummary } from '@/api/activity'
import { projectPriorityLabels, projectStatusLabels, type Project, type ProjectSummary } from '@/api/projects'
import TagList from '@/components/tags/TagList.vue'

import ActivityBadges from './ActivityBadges.vue'

/**
 * One project in the projects overview (ADR 0036, design A "lijst met rijen"): name, status and live version, the open
 * tasks per status, open reports and what waits for the viewer, and its most important open tasks. The whole row opens
 * the project page with its task board. `summary` is missing while it loads or when that call failed.
 */
const props = defineProps<{ project: Project; summary?: ProjectSummary | null; activity?: ActivitySummary | null }>()

const taskTags: Record<'doing' | 'waiting' | 'todo', string> = { doing: 'Bezig', waiting: 'Wacht', todo: 'Te doen' }

const counts = computed(() => {
  const summary = props.summary
  if (!summary) return []
  return [
    { key: 'todo', value: summary.todo, label: 'te doen' },
    { key: 'doing', value: summary.doing, label: 'bezig' },
    { key: 'waiting', value: summary.waiting, label: 'wacht' },
    ...(summary.reports_open > 0 ? [{ key: 'reports', value: summary.reports_open, label: summary.reports_open === 1 ? 'melding' : 'meldingen' }] : []),
  ]
})
</script>

<template>
  <RouterLink
    :to="{ name: 'project', params: { id: project.id } }"
    class="project-row"
  >
    <span class="who">
      <span class="meta">
        <span class="code">{{ project.code }}</span>
        <span class="pill">{{ projectStatusLabels[project.status] }}</span>
        <span
          v-if="project.priority === 'high'"
          class="priority"
        >{{ projectPriorityLabels.high }}</span>
      </span>
      <span class="name">{{ project.name }}</span>
      <ActivityBadges
        v-if="activity"
        :activity="activity"
      />
      <TagList :tags="project.tags" />
    </span>
    <span
      v-if="summary"
      class="counts"
    >
      <span
        v-for="count in counts"
        :key="count.key"
        class="count"
      ><b>{{ count.value }}</b> {{ count.label }}</span>
      <span
        v-if="summary.waiting_on_you > 0"
        class="you"
      >{{ summary.waiting_on_you }} wacht op jou</span>
    </span>
    <span
      v-else
      class="counts hint"
    >{{ project.tasks_total - project.tasks_done }} open</span>
    <span
      v-if="summary && summary.top_tasks.length > 0"
      class="tasks"
      role="list"
      aria-label="Belangrijkste open taken"
    >
      <span
        v-for="task in summary.top_tasks"
        :key="task.id"
        class="task"
        role="listitem"
      >
        <span
          v-if="task.report?.waiting_on === 'you'"
          class="tag you-tag"
        >Wacht op jou</span>
        <span
          v-else
          :class="['tag', task.status]"
        >{{ taskTags[task.status] }}</span>
        <span class="title">{{ task.title }}</span>
      </span>
    </span>
    <span
      v-else-if="summary"
      class="tasks hint"
    >Geen open taken.</span>
  </RouterLink>
</template>

<style scoped>
.project-row {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 0.9fr) minmax(0, 1.4fr);
  gap: 8px 20px;
  align-items: start;
  padding: 12px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
  color: var(--color-text);
  text-decoration: none;
}

.project-row:hover {
  box-shadow: var(--shadow-hover);
}

.who,
.tasks {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  font-size: var(--text-xs);
  color: var(--color-text-muted);
}

.code {
  font-weight: 600;
}

.pill {
  padding: 0 8px;
  border-radius: var(--radius-pill);
  background: var(--color-column);
  white-space: nowrap;
}

.priority {
  color: var(--color-accent);
  font-weight: 600;
}

.name {
  font-weight: 600;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.counts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 14px;
  font-size: var(--text-sm);
  color: var(--color-text-muted);
}

.count {
  white-space: nowrap;
}

.count b {
  color: var(--color-text);
  font-size: var(--text-md);
  font-variant-numeric: tabular-nums;
}

.you {
  padding: 0 9px;
  border-radius: var(--radius-pill);
  background: var(--color-highlight);
  color: var(--color-text);
  font-size: var(--text-xs);
  font-weight: 600;
  white-space: nowrap;
}

.task {
  display: flex;
  align-items: baseline;
  gap: 6px;
  font-size: var(--text-sm);
  line-height: 1.4;
}

.title {
  overflow-wrap: anywhere;
}

.tag {
  flex: none;
  padding: 0 5px;
  border-radius: 4px;
  background: var(--color-column);
  color: var(--color-text-muted);
  font-size: var(--text-2xs);
  font-weight: 600;
  white-space: nowrap;
}

.tag.doing,
.you-tag {
  background: var(--color-highlight);
  color: var(--color-text);
}

.hint {
  font-size: var(--text-sm);
}

/* Below 900 px the three parts stack in one column (ADR 0032: one column at a time on a phone). */
@media (width < 900px) {
  .project-row {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
