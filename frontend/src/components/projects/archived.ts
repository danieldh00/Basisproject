import { ref } from 'vue'

import type { Project } from '@/api/projects'

/**
 * The project archived last, for the "Ongedaan maken" message in the projects overview (ADR 0036). Archiving happens on
 * the project page, which then returns to the overview; this shared state carries the message across that navigation.
 */
export const lastArchived = ref<Project | null>(null)
