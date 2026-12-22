import type { HouseDevices } from './model/devices'
import type { HouseModel } from './model/schema'
import type { HouseSource } from './source'
import type { Arrange } from './useArrange'
import type { HouseData } from './useHouse'

/** What every panel needs: the two files and the live values. */
export interface HouseContext {
  model: HouseModel
  file: HouseDevices
  data: HouseData
  source: HouseSource
  arrange: Arrange
}
