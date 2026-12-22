import { houseModelSchema, type HouseModel } from '../model/schema'

import house from './house.json'

/** An invented house, for trying the page and for the tests. */
export function exampleHouse(): HouseModel {
  return houseModelSchema.parse(house)
}
