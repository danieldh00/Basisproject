import { Mesh, Scene } from 'three'
import { afterEach, expect, it, vi } from 'vitest'

import { exampleDevices, exampleHouse } from '../demo/example'
import { Contents } from '../scene/contents'
import type { Viewer } from '../scene/viewer'

afterEach(() => {
  vi.restoreAllMocks()
})

it('keeps a lamp of a lifelike room out of the picture after another list of devices', () => {
  vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(null)
  const house = exampleHouse()
  const level = house.levels[0]
  const viewer = { width: 800, height: 600, shown: 0, level, view: { level: 0, room: null } } as unknown as Viewer
  const contents = new Contents(new Scene(), house, viewer, true, [])
  const drawn = (): number => {
    let count = 0
    contents.devices?.group.traverseVisible((o) => {
      if (o instanceof Mesh && o.castShadow) count++
    })
    return count
  }
  contents.furnish(exampleDevices())
  expect(drawn()).toBeGreaterThan(0)

  contents.leave(() => true)
  expect(drawn()).toBe(0)
  contents.furnish(exampleDevices())
  expect(drawn()).toBe(0)
})
