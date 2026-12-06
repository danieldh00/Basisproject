import { z } from 'zod'

import { api, type ApiClient } from './http'
import { ideaSchema } from './ideas'
import { projectSchema } from './projects'

/**
 * Client for the start screen (P3): key figures per status, the active projects and the newest
 * open ideas, in one read-only request. Every status is present in `project_counts`, also when it is zero.
 */
const countSchema = z.number().int().min(0)

export const dashboardSchema = z.object({
  project_counts: z.object({ planned: countSchema, active: countSchema, on_hold: countSchema, done: countSchema }),
  active_projects: z.array(projectSchema),
  recent_ideas: z.array(ideaSchema),
})

export type Dashboard = z.infer<typeof dashboardSchema>

const answerSchema = z.object({ data: dashboardSchema }).transform((answer) => answer.data)

export function fetchDashboard(client: ApiClient = api): Promise<Dashboard> {
  return client.request('/api/dashboard', { schema: answerSchema })
}
