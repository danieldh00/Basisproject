<script setup lang="ts">
import { RouterLink } from 'vue-router'

import type { ActivitySummary } from '@/api/activity'
import { projectPriorityLabels, showsProgress, type Project } from '@/api/projects'
import TagList from '@/components/tags/TagList.vue'

import ActivityBadges from './ActivityBadges.vue'

/** One project on the board; the whole card opens it in the side panel. `activity`: GitHub line (ADR 0022). */
defineProps<{ project: Project; selected: boolean; activity?: ActivitySummary | null }>()
</script>

<template>
  <RouterLink
    :to="{ name: 'project', params: { id: project.id } }"
    class="project-card"
    :class="{ selected }"
    :aria-current="selected ? 'true' : undefined"
  >
    <span class="meta">
      <span class="code">{{ project.code }}</span>
      <span
        v-if="project.priority !== 'normal'"
        :class="['priority', project.priority]"
      >{{ projectPriorityLabels[project.priority] }}</span>
    </span>
    <span class="name">{{ project.name }}</span>
    <TagList :tags="project.tags" />
    <ActivityBadges
      v-if="activity"
      :activity="activity"
    />
    <span class="progress">
      <span
        v-if="showsProgress(project)"
        class="bar"
        aria-hidden="true"
      ><span
        class="fill"
        :style="{ width: `${String(project.progress)}%` }"
      /></span>
      <span class="pct">{{ !showsProgress(project) ? `${String(project.tasks_total - project.tasks_done)} open` : project.tasks_total > 0 ? `${String(project.tasks_done)}/${String(project.tasks_total)} taken` : `${String(project.progress)}%` }}<template v-if="project.tasks_doing > 0"> · {{ project.tasks_doing }} bezig</template></span>
    </span>
  </RouterLink>
</template>

<style scoped>
.project-card {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border-radius: 10px;
  background: var(--color-surface);
  box-shadow: 0 1px 2px rgb(41 37 36 / 8%);
  color: var(--color-text);
  text-decoration: none;
}

.project-card:hover {
  box-shadow: 0 2px 6px rgb(41 37 36 / 16%);
}

.project-card.selected {
  outline: 2px solid var(--color-accent);
}

.meta {
  display: flex;
  justify-content: space-between;
  gap: 8px;
  font-size: 0.75rem;
  color: var(--color-text-muted);
}

.code {
  font-weight: 600;
}

.priority.high {
  color: var(--color-accent);
  font-weight: 600;
}

.name {
  font-weight: 500;
  line-height: 1.35;
  overflow-wrap: anywhere;
}

.progress {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 0.75rem;
  color: var(--color-text-muted);
}

.bar {
  flex: 1 1 auto;
  height: 6px;
  border-radius: 3px;
  background: var(--color-border);
  overflow: hidden;
}

.fill {
  display: block;
  height: 100%;
  background: var(--color-accent);
}
</style>
