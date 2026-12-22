import { fetchHouseHistory, type HistoryQuestion, type HouseHistory } from '@/api/house'

import { useAsked, type Asked } from './useAsked'

export type LoadHistory = (question: HistoryQuestion) => Promise<HouseHistory>

/** Asks for history and keeps asking until the server has fetched it from Home Assistant. */
export const useHistory = (question: () => HistoryQuestion | null, load: LoadHistory = (q) => fetchHouseHistory(q)): Asked<HouseHistory> => useAsked(question, load)
