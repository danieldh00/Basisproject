// @vitest-environment node
import { afterEach, describe, expect, it, vi } from 'vitest'

import { BufferAttribute, BufferGeometry, Mesh, MeshDepthMaterial, MeshStandardMaterial, Scene } from 'three'

import { createApiClient } from '@/api/http'

import { answerTo, askAhead } from '../ahead'
import { materialNames } from '../model/schema'
import { packPainting, unpackPainting } from '../scene/packing'
import { Parts } from '../scene/parts'
import { Skin } from '../scene/skin'
import { isPainted, paintSurface } from '../scene/textures'

vi.mock('../scene/HouseScene', () => ({}))

afterEach(() => { vi.restoreAllMocks() })

describe('what the page asks for ahead', () => {
  const client = (status: number) => {
    const fetcher = vi.fn<typeof fetch>(() => Promise.resolve(new Response(JSON.stringify({ data: status === 200 ? [] : null }), { status, headers: { 'Content-Type': 'application/json' } })))
    return { fetcher, api: createApiClient({ fetcher, readCookies: () => '' }) }
  }

  it('gives the early answer once and asks again after that', async () => {
    const { fetcher, api } = client(200)
    askAhead(api)
    expect(fetcher).toHaveBeenCalledTimes(3)
    const again = vi.fn(() => Promise.resolve([]))
    expect(await answerTo('rooms', again)).toEqual([])
    expect(again).not.toHaveBeenCalled()
    await answerTo('rooms', again)
    expect(again).toHaveBeenCalledOnce()
  })

  it('leaves a refusal to the page itself, without sending anybody to the sign-in screen', async () => {
    const { api } = client(401)
    const refused = vi.fn()
    api.setAuthFailureHandler(null)
    askAhead(api)
    const again = vi.fn(() => { refused(); return Promise.resolve(null) })
    expect(await answerTo('model', again)).toBeNull()
    expect(refused).toHaveBeenCalledOnce()
  })
})

describe('painted surfaces that stay on the device', () => {
  it('come back as they were', () => {
    const painting = paintSurface('stone', '#8a8078')
    if (painting === null) throw new Error('stone has a drawing')
    const back = unpackPainting(packPainting(painting))
    expect(back?.size).toEqual(painting.size)
    expect(back?.period[0]).toBeCloseTo(painting.period[0])
    expect(back?.colour).toEqual(painting.colour)
    const off = painting.normal.reduce((most, v, i) => Math.max(most, Math.abs(v - (back?.normal[i] ?? 0))), 0)
    // The third side of a direction is worked out again, from rounded numbers.
    expect(off).toBeLessThanOrEqual(3)
  })

  it('are painted again when the bytes are something else', () => {
    expect(unpackPainting(new Uint8Array(3))).toBeNull()
    expect(unpackPainting(new Uint8Array(400))).toBeNull()
  })

  it('are only expected of materials that have a drawing', () => {
    const plain = materialNames.filter((name) => !isPainted(name))
    for (const name of plain) expect(paintSurface(name, '#808080')).toBeNull()
    // One of each kind is enough here; painting them all takes seconds.
    for (const name of ['asphalt', 'cream', 'concrete'] as const) expect(isPainted(name)).toBe(true)
  })
})

describe('the pictures that stand in at first', () => {
  it('are read at the same place as the drawings, because a program keeps the coordinates it was built with', () => {
    const scene = new Scene()
    const geometry = new BufferGeometry()
    geometry.setAttribute('aPart', new BufferAttribute(new Float32Array(12), 4))
    new Skin(scene, new Parts(), {}).house([['foliage', geometry], ['brick', geometry]])
    const meshes = scene.children.filter((child) => child instanceof Mesh)
    const maps = meshes.flatMap((mesh) => [mesh.material, mesh.customDepthMaterial])
      .filter((m) => m instanceof MeshStandardMaterial || m instanceof MeshDepthMaterial)
      .flatMap((m) => (m instanceof MeshStandardMaterial ? [m.map, m.normalMap] : [m.map]))
      .filter((map) => map !== null)
    expect(maps).toHaveLength(4)
    expect(maps.map((map) => map.channel)).toEqual([0, 0, 0, 0])
  })
})
