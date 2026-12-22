import { z } from 'zod'

import { api, type ApiClient } from './http'

/**
 * Client for the start screen: one line of figures per part of the dashboard, in one read-only request. Every figure is
 * present, also when it is zero.
 */
const countSchema = z.number().int().min(0)

export const dashboardSchema = z.object({
  lists: z.object({ lists: countSchema, open_items: countSchema }),
  tasks: z.object({ open: countSchema, waiting: countSchema }),
  recipes: countSchema,
  bottles: countSchema,
  active_projects: countSchema,
  open_ideas: countSchema,
  sources: countSchema,
})

export type Dashboard = z.infer<typeof dashboardSchema>

const answerSchema = z.object({ data: dashboardSchema }).transform((answer) => answer.data)

export function fetchDashboard(client: ApiClient = api): Promise<Dashboard> {
  return client.request('/api/dashboard', { schema: answerSchema })
}
