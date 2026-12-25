import { describe, expect, it } from 'vitest'

import { appliances } from '@/api/recipes'

import { artUrl, sceneFor, type SceneRecipe } from '../scenes'

const recipe = (appliance: SceneRecipe['appliance'], title: string, scale_label: string | null = null): SceneRecipe => ({ appliance, title, scale_label })
const steak = recipe('stainless_pan', 'Biefstuk')
const ribs = recipe('kamado', 'Spareribs')
const stew = recipe('instant_pot_pro', 'Goulash')
const cheeks = recipe('le_creuset', 'Runderwangen')
const sauce = recipe('sauce', 'Tomatensaus')

describe('the picture of a step', () => {
  it.each<[SceneRecipe, string, string | null]>([
    [steak, 'Dep de biefstuk droog en bestrooi met zout en peper.', 'board-steak'],
    [steak, 'Verwarm de lege pan voor.', 'pan-empty'],
    [steak, 'Leg de biefstuk in de pan en bak hem bruin.', 'pan-steak'],
    [steak, 'Voeg boter en tijm toe en schep de boter over het vlees.', 'pan-baste'],
    [steak, 'Laat rusten onder losse folie.', 'rest-foil'],
    [steak, 'Snijd het vlees tegen de draad in.', 'board-sliced'],
    // "boven" is not an oven, and "Vis" as a verb is not fish.
    [ribs, 'Leg de ribs boven de kolen, deksel dicht.', 'grill-ribs'],
    [stew, 'Vis de laurier eruit en laat de jus inkoken.', 'pot-stew'],
    [ribs, 'Steek de kamado aan en plaats de deflector.', 'kamado-coals'],
    [ribs, 'Pak de ribs strak in folie en leg ze terug.', 'grill-foil'],
    [ribs, 'Laat doorgaren tot de prikker erin glijdt.', 'kamado-closed'],
    [stew, 'Sauté: bak de uien goudbruin.', 'pot-onions'],
    [stew, 'Deksel erop. Pressure Cook High.', 'instant-pot-closed'],
    [stew, 'Laat de druk vanzelf zakken.', 'instant-pot-steam'],
    [cheeks, 'Zet het deksel op de pan en schuif hem in de oven.', 'oven'],
    [cheeks, 'Blus af met de wijn en schraap de bodem los.', 'dutch-wine'],
    [sauce, 'Pureer glad met de staafmixer.', 'saucepan-blend'],
    [sauce, 'Bel een vriend.', null],
  ])('%o: %s', (which, body, scene) => {
    expect(sceneFor(which, body)).toBe(scene)
  })

  it('has a file for every picture the rules can name, and for every device', async () => {
    const source = (await import('../scenes.ts?raw')).default
    const names = [...source.matchAll(/'((?:board|grill|pan|pot|dutch|saucepan|plate|kamado|instant-pot)-[a-z-]+|oven|jars|nuts|strain|taste|saffron|rice-soak|rest-foil|sauce-brush)'/g)].map((match) => match[1] ?? '')
    expect(new Set(names).size).toBeGreaterThan(60)
    expect(names.filter((name) => artUrl(`step-${name}`) === null)).toEqual([])
    expect(appliances.filter((appliance) => artUrl(`tile-${appliance}`) === null)).toEqual([])
  })
})
