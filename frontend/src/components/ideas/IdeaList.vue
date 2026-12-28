<script setup lang="ts">
import { RouterLink } from 'vue-router'

import type { Idea } from '@/api/ideas'
import { formatDateTime } from '@/format'

import TagList from '@/components/tags/TagList.vue'

import IdeaStatusPill from './IdeaStatusPill.vue'

/** Ideas newest first; each row opens the idea in the side panel. */
defineProps<{ ideas: readonly Idea[]; selectedId: string | null }>()
</script>

<template>
  <ul class="ideas">
    <li
      v-for="idea in ideas"
      :key="idea.id"
    >
      <RouterLink
        :to="{ name: 'idea', params: { id: idea.id } }"
        class="idea"
        :class="{ selected: idea.id === selectedId }"
        :aria-current="idea.id === selectedId ? 'true' : undefined"
      >
        <span class="code">{{ idea.code }}</span>
        <span class="title">{{ idea.title }}</span>
        <IdeaStatusPill :status="idea.status" />
        <TagList :tags="idea.tags" />
        <span
          v-if="idea.project"
          class="project"
        >→ {{ idea.project.code }}</span>
        <span class="date">{{ formatDateTime(idea.created_at) }}</span>
      </RouterLink>
    </li>
  </ul>
</template>

<style scoped>
.ideas {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.idea {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 14px;
  min-height: var(--target-min);
  padding: 12px 14px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
  color: var(--color-text);
  text-decoration: none;
}

.idea:hover {
  box-shadow: var(--shadow-hover);
}

.idea.selected {
  outline: 2px solid var(--color-accent);
}

.code {
  min-width: 72px;
  font-size: var(--text-xs);
  font-weight: 600;
  color: var(--color-text-muted);
}

.title {
  flex: 1 1 240px;
  min-width: 0;
  font-weight: 500;
  overflow-wrap: anywhere;
}

.project,
.date {
  font-size: var(--text-sm);
  color: var(--color-text-muted);
}
</style>
