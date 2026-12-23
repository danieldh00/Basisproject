import { fetchHouseRoom } from '@/api/houseRoom'
import { fetchHouseDay, fetchHouseHistory, fetchHouseStates, saveHousePlacing, sendHouseCommand, type HouseCommand, type HouseDayLog, type HouseStates } from '@/api/house'

import type { Files } from './model/lifelike'
import type { Wish } from './model/control'
import type { Layout, Placing } from './model/layout'
import type { LoadHistory } from './useHistory'

/** Where live values and history come from: the dashboard, or the invented example. */
export interface HouseSource {
  states: () => Promise<HouseStates>
  history: LoadHistory
  /** The weather and the lamps of one day, today or earlier. */
  day: (date: string) => Promise<HouseDayLog>
  command: (wish: Wish) => Promise<HouseCommand>
  /** Saves one placing and answers with the whole layout. */
  place: (item: string, placing: Placing) => Promise<Layout>
  /** The lifelike room for a small or a large screen, or null when there is none. */
  room?: (small: boolean) => Promise<Files | null>
}
export const dashboardSource: HouseSource = {
  states: () => fetchHouseStates(),
  history: (question) => fetchHouseHistory(question),
  day: (date) => fetchHouseDay(date),
  command: (wish) => sendHouseCommand(wish),
  place: (item, placing) => saveHousePlacing(item, placing),
  room: (small) => fetchHouseRoom(small ? 'phone' : 'desktop'),
}
