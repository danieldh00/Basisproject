import { fetchHouseHistory, fetchHouseStates, type HouseStates } from '@/api/house'

import type { LoadHistory } from './useHistory'

/** Where live values and history come from: the dashboard, or the invented example. */
export interface HouseSource {
  states: () => Promise<HouseStates>
  history: LoadHistory
}
export const dashboardSource: HouseSource = { states: () => fetchHouseStates(), history: (question) => fetchHouseHistory(question) }
