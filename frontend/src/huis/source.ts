import { fetchHouseRooms, fetchStoredRooms } from '@/api/houseRoom'
import { fetchHouseLight, type LightJob } from '@/api/houseLight'
import { api } from '@/api/http'
import { fetchHouseDay, fetchHouseHistory, fetchHouseStates, saveHousePlacing, sendHouseCommand, type HouseCommand, type HouseDayLog, type HouseStates } from '@/api/house'

import { answerTo } from './ahead'
import type { RoomSource } from './model/lifelike'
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
  /** The lifelike rooms for a small or a large screen. */
  rooms?: (small: boolean) => Promise<RoomSource[]>
  /** The light of those rooms that is being computed. */
  light?: () => Promise<LightJob[]>
}
export const dashboardSource: HouseSource = {
  states: () => fetchHouseStates(),
  history: (question) => fetchHouseHistory(question),
  day: (date) => fetchHouseDay(date),
  command: (wish) => sendHouseCommand(wish),
  place: (item, placing) => saveHousePlacing(item, placing),
  rooms: (small) => fetchHouseRooms(small ? 'phone' : 'desktop', api, () => answerTo('rooms', fetchStoredRooms)),
  light: () => fetchHouseLight(),
}
