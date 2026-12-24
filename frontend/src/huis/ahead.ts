import { fetchHouseDevices, fetchHouseModel } from '@/api/house'
import { fetchStoredRooms } from '@/api/houseRoom'
import { createApiClient, type ApiClient } from '@/api/http'

/**
 * What the house page needs, asked for at the same time as who is signed in instead of after that (ADR 0100). The server
 * decides per question who gets an answer. A refusal is quiet here: the page asks again itself and reports what is wrong.
 */
const questions = { model: fetchHouseModel, devices: fetchHouseDevices, rooms: fetchStoredRooms }
type Questions = typeof questions
type Answers = { [K in keyof Questions]: Awaited<ReturnType<Questions[K]>> }

const asked: { [K in keyof Answers]?: Promise<Answers[K] | undefined> } = {}

export function askAhead(client: ApiClient = createApiClient()): void {
  const quiet = <T>(answer: Promise<T>): Promise<T | undefined> => answer.catch(() => undefined)
  asked.model = quiet(questions.model(client))
  asked.devices = quiet(questions.devices(client))
  asked.rooms = quiet(questions.rooms(client))
  // The code that draws the house is a file of its own; the page itself says so when it cannot be loaded.
  void import('./scene/HouseScene').catch(() => undefined)
}

/** The answer that is on its way already, once; after that, or when it failed, asks again. */
export async function answerTo<K extends keyof Answers>(question: K, ask: () => Promise<Answers[K]>): Promise<Answers[K]> {
  const early = asked[question]
  asked[question] = undefined
  const answer = await early
  return answer === undefined ? ask() : answer
}
