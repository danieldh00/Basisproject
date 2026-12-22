import { fetchHouseHistory, fetchHouseStates, saveHousePlacing, sendHouseCommand, type HouseCommand, type HouseStates } from '@/api/house'

import type { Wish } from './model/control'
import type { Layout, Placing } from './model/layout'
import type { LoadHistory } from './useHistory'

/** Where live values and history come from: the dashboard, or the invented example. */
export interface HouseSource {
  states: () => Promise<HouseStates>
  history: LoadHistory
  command: (wish: Wish) => Promise<HouseCommand>
  /** Saves one placing and answers with the whole layout. */
  place: (item: string, placing: Placing) => Promise<Layout>
}
export const dashboardSource: HouseSource = {
  states: () => fetchHouseStates(),
  history: (question) => fetchHouseHistory(question),
  command: (wish) => sendHouseCommand(wish),
  place: (item, placing) => saveHousePlacing(item, placing),
}
