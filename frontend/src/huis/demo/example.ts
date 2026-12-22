import { foundDevicesSchema, type FoundDevices, type HouseDevices } from '../model/devices'
import { placeDevices } from '../model/place'
import { houseModelSchema, type HouseModel } from '../model/schema'
import type { HouseSource } from '../source'

import devices from './devices.json'
import house from './house.json'
import { demoSource } from './live'

/** An invented house with invented devices and values, for trying the page and for the tests. */
export function exampleHouse(): HouseModel {
  return houseModelSchema.parse(house)
}
/** As Home Assistant would list them. */
export function exampleList(): FoundDevices {
  return foundDevicesSchema.parse(devices)
}
export function exampleDevices(): HouseDevices {
  return placeDevices(exampleList(), exampleHouse())
}
export function exampleSource(): HouseSource {
  return demoSource(exampleDevices())
}
