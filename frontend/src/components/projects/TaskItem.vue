<script setup lang="ts">
import { computed } from 'vue'

import type { Task } from '@/api/tasks'

/**
 * One task row: checkbox, title, issue link and delete. Issue tasks follow GitHub (ADR 0017), so they have
 * no delete button and their checkbox is disabled; `describedBy` points to the explanation below the list.
 */
/** `readonly`: a member may add tasks but not tick off or delete them (ADR 0026). */
const props = defineProps<{ task: Task; repo: string | null; busy: boolean; describedBy: string; readonly?: boolean }>()
defineEmits<{ toggle: []; remove: [] }>()

const fromGithub = computed(() => props.task.github_issue_number !== null)
const issueUrl = computed(() =>
  props.repo === null || props.task.github_issue_number === null
    ? null
    : `https://github.com/${props.repo}/issues/${String(props.task.github_issue_number)}`,
)
</script>

<template>
  <li :class="{ done: task.done, github: fromGithub }">
    <input
      :id="`task-${task.id}`"
      type="checkbox"
      class="check"
      :checked="task.done"
      :disabled="busy || fromGithub || readonly"
      :aria-describedby="fromGithub ? describedBy : undefined"
      @change="$emit('toggle')"
    >
    <label
      :for="`task-${task.id}`"
      class="title"
    >{{ task.title }}</label>
    <a
      v-if="issueUrl"
      class="issue"
      :href="issueUrl"
      target="_blank"
      rel="noopener noreferrer"
      :aria-label="`GitHub-issue #${String(task.github_issue_number)} openen`"
    >#{{ task.github_issue_number }}</a>
    <span
      v-else-if="fromGithub"
      class="issue"
    >#{{ task.github_issue_number }}</span>
    <button
      v-if="!fromGithub && !readonly"
      type="button"
      class="remove"
      :aria-label="`Taak verwijderen: ${task.title}`"
      :disabled="busy"
      @click="$emit('remove')"
    >
      <svg
        aria-hidden="true"
        viewBox="0 0 24 24"
        width="16"
        height="16"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
      ><path d="M6 6l12 12M18 6L6 18" /></svg>
    </button>
  </li>
</template>

<style scoped>
li {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
  border-bottom: 1px solid var(--color-border);
}

/* Issue tasks have no delete button; keep a little room at the end of the row. */
li.github {
  padding-right: 8px;
}

.check {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.title {
  flex: 1 1 auto;
  min-width: 0;
  padding: 10px 0;
  line-height: 1.35;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.done .title {
  color: var(--color-text-muted);
  text-decoration: line-through;
}

.issue {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: 24px;
  min-height: 24px;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--color-text-muted);
}

.remove {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  min-width: var(--target-min);
  min-height: var(--target-min);
  border: 0;
  border-radius: var(--radius-sm);
  background: none;
  color: var(--color-text-muted);
  cursor: pointer;
}

.remove:hover {
  color: var(--color-danger);
}
</style>
