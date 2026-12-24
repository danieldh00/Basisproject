import { z } from 'zod'

import { api, type ApiClient } from './http'

/** How far the server is with the light of the lifelike rooms (ADR 0103). */
const utcTimestamp = z.iso.datetime()
const lightJobs = z.object({
  data: z.array(z.object({
    room: z.string().max(40),
    state: z.enum(['queued', 'running', 'placed', 'outdated', 'failed']),
    /** From 0 to 1. */
    progress: z.number().min(0).max(1),
    seconds_left: z.int().min(0).nullable(),
    /** The server has heard nothing about this work for a while. */
    stalled: z.boolean(),
    started_at: utcTimestamp.nullable(),
    finished_at: utcTimestamp.nullable(),
  })),
}).transform((answer) => answer.data)
export type LightJob = z.infer<typeof lightJobs>[number]

export function fetchHouseLight(client: ApiClient = api): Promise<LightJob[]> {
  return client.request('/api/house/light', { schema: lightJobs })
}
