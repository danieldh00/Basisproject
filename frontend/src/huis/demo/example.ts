import { houseDevicesSchema, type HouseDevices } from '../model/devices'
import { houseModelSchema, type HouseModel } from '../model/schema'
import type { HouseSource } from '../source'

import devices from './devices.json'
import house from './house.json'
import { demoSource } from './live'

/** An invented house with invented devices and values, for trying the page and for the tests. */
export function exampleHouse(): HouseModel {
  return houseModelSchema.parse(house)
}
export function exampleDevices(): HouseDevices {
  return houseDevicesSchema.parse(devices)
}
export function exampleSource(): HouseSource {
  return demoSource(exampleDevices())
}
