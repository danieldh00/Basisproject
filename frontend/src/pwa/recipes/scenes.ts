import type { Appliance } from '@/api/recipes'

/**
 * Which picture belongs to a cooking step (ADR 0106). The pictures are 3D renders that ship with the app
 * (`art/step-*.webp`); the words of the step choose one, so every recipe gets them: the ones Claude delivers, the ones
 * typed in by hand and the ones that were there already. No match gives null, and the view falls back.
 */
export type Food = 'steak' | 'cheeks' | 'cubes' | 'shanks' | 'roast' | 'ribs' | 'chicken' | 'thighs' | 'quail' | 'burgers' | 'balls' | 'fish' | 'fat'

export interface SceneRecipe {
  appliance: Appliance
  title: string
  scale_label: string | null
}

const foods: [Food, RegExp][] = [
  ['burgers', /burger/],
  ['balls', /balletje|gehaktbal|moink/],
  ['ribs', /spareribs?|\bribs?\b/],
  ['quail', /kwartel/],
  ['thighs', /kipdij|kippendij|kippenpoot|kipfilet|drumstick/],
  ['chicken', /\bkip\b|chicken|haantje|\bhaan\b/],
  ['fish', /pangasius|zalm|kabeljauw|tilapia|schelvis|zeebaars|forel|makreel|tonijn|visfilet|\bvis\b/],
  ['shanks', /schenkel|mahicheh/],
  ['cheeks', /wangen|sukade|sucadelap/],
  ['fat', /niervet|rundervet|tallow|reuzel/],
  ['cubes', /stoofvlees|goulash|hachee|sucade|braadlap|riblap|poulet/],
  ['roast', /procureur|schouder|pulled|brisket|rollade|bout\b|kalkoen/],
  ['steak', /steak|entrecote|bavette|picanha|biefstuk|ribeye|tournedos|ossenhaas|karbonade|lamsrack|koteletten?/],
]

function foodIn(text: string): Food | null {
  return foods.find(([, words]) => words.test(text))?.[0] ?? null
}

const onBoard: Record<Food, string> = {
  steak: 'board-steak', cheeks: 'board-steak', cubes: 'board-beef-cubes', shanks: 'board-shanks', roast: 'board-roast', ribs: 'board-ribs', chicken: 'board-chicken',
  thighs: 'board-thighs', quail: 'board-quail', burgers: 'board-burgers', balls: 'board-balls', fish: 'board-fish', fat: 'board-fat',
}
const onGrill: Partial<Record<Food, string>> = {
  steak: 'grill-steak', cheeks: 'grill-roast', roast: 'grill-roast', ribs: 'grill-ribs', chicken: 'grill-chicken', thighs: 'grill-quail', quail: 'grill-quail', burgers: 'grill-burgers', balls: 'grill-balls',
}
const inPan: Partial<Record<Food, string>> = { steak: 'pan-steak', cheeks: 'pan-steak', thighs: 'pan-thighs', chicken: 'pan-thighs', quail: 'pan-thighs', fish: 'pan-fish', burgers: 'pan-steak', balls: 'pan-steak' }
const served: Partial<Record<Food, string>> = {
  steak: 'board-sliced', ribs: 'board-ribs-served', roast: 'board-pulled', chicken: 'plate-chicken', quail: 'plate-quail', burgers: 'plate-burger', balls: 'plate-balls', fish: 'plate-fish', shanks: 'plate-shanks', cheeks: 'dutch-stew',
}

const has = (text: string, words: RegExp): boolean => words.test(text)

/** Frying and simmering look different per device: a plain pan, the Instant Pot, the Dutch oven or a saucepan. */
function inDevice(appliance: Appliance, text: string, food: Food | null): string | null {
  const pot = appliance === 'instant_pot_pro'
  const dutch = appliance === 'le_creuset'
  if (has(text, /rookworst|erwten|snert/)) return pot ? 'pot-soup' : null
  if (has(text, /ontbijtkoek|verkruimel/)) return pot ? 'pot-stew' : dutch ? 'dutch-stew' : null
  if (has(text, /\b(af)?blus|schraap/) && has(text, /wijn|bier|bouillon|water|fond/)) return pot ? 'pot-broth' : dutch ? 'dutch-wine' : 'pan-butter'
  if (has(text, /boter(blokjes)?/) && has(text, /saus/) && !has(text, /schep de saus/)) return dutch ? 'dutch-sauce' : appliance === 'sauce' ? 'saucepan-sauce' : 'pan-butter'
  if (has(text, /\b(bouillon|laurier|kaneelstok|jus|terug in de saus|vocht)\b/)) return pot ? 'pot-stew' : dutch ? 'dutch-stew' : 'saucepan-sauce'
  if (has(text, /verdampen|kaantjes/)) return pot ? 'pot-fat' : null
  if (has(text, /tomatenpuree|knoflook toe|\buien\b|\bui\b|\bprei\b|champignon/) && has(text, /\bbak|fruit|roer|voeg/)) return pot ? 'pot-onions' : dutch ? 'dutch-vegetables' : 'saucepan-onions'
  if (has(text, /peen|wortel/) && has(text, /\bbak|fruit/)) return 'pan-carrots'
  if (has(text, /\b(braad|bak|schroei|sauté)/) && food !== null) return pot ? (food === 'shanks' ? 'pot-shanks' : 'pot-sear') : dutch ? 'dutch-sear' : (inPan[food] ?? null)
  return null
}

const coals = /houtskool|vuurkorf|steek (de )?(kamado|kolen|barbecue|bbq)|aansteken|stook|ventielen open|open alle ventielen|plaats de (heat )?deflector/

function onKamado(text: string, food: Food | null): string | null {
  if (has(text, /ingepakt|inpak|\bpak\b.*\b(in|strak)\b|\bfolie\b|butcher paper/) && !has(text, /pak voorzichtig uit|\buit met\b/)) return 'grill-foil'
  if (has(text, /\b(grill|rooster)\w*\b.*\bbrood(?!jes)|\bbrood(?!jes)\w*\b.*\bgrill/)) return 'grill-bread'
  if (food !== null && has(text, /rooster|kolen|grill|keer|kwast|smeer.*saus|deksel dicht|leg de|\brook\b|roken|terugleggen|schroei/)) return onGrill[food] ?? 'kamado-closed'
  if (has(text, /deksel dicht|doorgaren|roken|garen|kamado/)) return 'kamado-closed'
  return null
}

/** The name of the picture for a step (without `step-`), or null when nothing fits. */
export function sceneFor(recipe: SceneRecipe, body: string): string | null {
  const text = body.toLowerCase()
  const { appliance } = recipe
  const main = foodIn(`${recipe.title} ${recipe.scale_label ?? ''}`.toLowerCase())
  const food = main ?? foodIn(text)
  const pot = appliance === 'instant_pot_pro'

  // Things that look the same on every device.
  if (has(text, /saffraan/) && has(text, /maal|wellen|week/)) return 'saffron'
  if (has(text, /\brijst\b/) && has(text, /spoel|weken/) && !has(text, /slow cook|ventiel/)) return 'rice-soak'
  if (has(text, /theedoek/) || (has(text, /tahdig/) && has(text, /vuur/)) || /hoog vuur sissen/.test(text)) return 'saucepan-covered'
  if (food === 'shanks' && has(text, /schaal|opdienen|serveer|borden/) && has(text, /rijst/)) return 'plate-shanks'
  if (has(text, /\brijst\b/) && !has(text, /slow cook|ventiel/)) return 'saucepan-rice'
  if (has(text, /amandel|pistache|\bnoten\b|rozijnen/)) return 'nuts'
  if (has(text, /kaasdoek|koffiefilter/)) return 'strain'
  if (has(text, /kaantjes/) && !has(text, /sauté|verdampen/)) return 'strain'
  if (has(text, /\bpotten\b|weckpot/)) return 'jars'
  if (has(text, /staafmixer|pureer|blender/) && !has(text, /pressure cook/)) return pot ? 'pot-soup' : appliance === 'le_creuset' ? 'dutch-blend' : 'saucepan-blend'
  if (has(text, /beleg|crostini/)) return food === 'burgers' ? 'plate-burger' : 'plate-crostini'
  if (has(text, /stokbrood|brood in plak/)) return 'board-bread'
  if (has(text, /^(leg|schep) .*\bborden\b/)) return food === null ? null : (served[food] ?? null)
  if (has(text, /aardappel/) && !has(text, /serveer met/)) {
    if (has(text, /giet .*af/)) return 'saucepan-potatoes'
    return has(text, /snijd|schil|\bboen/) ? 'board-potatoes' : 'saucepan-potatoes'
  }
  if (appliance === 'le_creuset' && has(text, /\boven\b/) && !has(text, /uit de oven/)) return 'oven'
  if (has(text, /peterselie|oregano|basilicum|bieslook|koriander/) && has(text, /\bhak|snijd/)) return 'board-herbs'
  if (has(text, /snipper|\bui\b.*snijd|snijd.*\b(ui|uien|wortel|winterpeen|prei|knoflook|groente)/)) return 'board-vegetables'
  if (has(text, /bbq-saus/) && has(text, /maak|verwarm|warm/)) return 'saucepan-sauce'

  // Resting, slicing and serving.
  if (has(text, /pluk|pluis|vorken/)) return 'board-pulled'
  if (has(text, /snijd.*(tegen de draad|flinterdun|tussen de botten)/)) return food === 'ribs' ? 'board-ribs-served' : 'board-sliced'
  if (has(text, /rusten|dek .*losjes|losse folie|koelbox/)) {
    if (has(text, /serveer/) && food !== null && food !== 'steak') return served[food] ?? 'rest-foil'
    return 'rest-foil'
  }

  // Closed Instant Pot: the lid is on, or the pressure goes down.
  if (pot) {
    if (has(text, /natural release|quick release|druk .*(zakken|af)|stoom af/) && !has(text, /pressure cook/)) return 'instant-pot-steam'
    if (has(text, /rookworst|prei\b.*slow cook/)) return 'pot-soup'
    if (has(text, /deksel|ventiel|slow cook|pressure cook/) && !has(text, /zonder deksel/)) return has(text, /^voeg|^doe .*erwten/) ? 'pot-soup' : 'instant-pot-closed'
  }

  if (appliance === 'kamado' && has(text, coals)) return 'kamado-coals'

  // Preparing the main ingredient on the board, before any heat.
  const heated = has(text, /\bpan\b|kolen|rooster|sauté|instant pot|kookplaat|grill de|saus|bouillon/)
  if (food !== null && !heated && has(text, /koelkast|ontdooi|vriezer|\bdep\b|bestrooi|\bwrijf|smeer .* in\b|strooi|\brub\b|inwrijven|\bzout en peper\b|vlies|\bsnijd|\bknip|\bvorm\b|\bdraai ca|\bwikkel|\bmeng gehakt|\btrim|\bveeg|bloem|vetlaag|blikje/)) {
    if (food === 'chicken' && has(text, /wrijf|\brub\b|blikje/)) return has(text, /blikje/) ? 'grill-chicken' : 'board-chicken-rub'
    return onBoard[food]
  }
  if (has(text, /kokend water|water .*aan de kook|blancheer/)) return 'saucepan-boil'

  if (appliance === 'kamado') {
    const scene = onKamado(text, food)
    if (scene !== null) return scene
  } else {
    if (appliance === 'stainless_pan') {
      if (has(text, /boter/) && has(text, /tijm|schep|arroseer|schuimende/)) return food === 'thighs' || food === 'chicken' ? 'pan-baste-chicken' : 'pan-baste'
      if (has(text, /kappertjes|smelt de rest|smelt de boter/)) return 'pan-butter'
      if (has(text, /verwarm|voorverwarm/) && has(text, /pan/)) return 'pan-empty'
      if (has(text, /\bolie\b/) && !has(text, /\b(leg|bak)\b/)) return 'pan-oil'
      if (food !== null && has(text, /\bleg|\bkeer|\bdraai|\bbak|vetrand|omkeren/)) return inPan[food] ?? null
    }
    if (appliance === 'le_creuset' && has(text, /zonder deksel op de kookplaat|heet worden|verhit/)) return 'dutch-empty'
    if (appliance === 'le_creuset' && has(text, /haal de pan|keer de/)) return 'dutch-stew'
    if (appliance === 'sauce') {
      if (has(text, /afkoelen|kwasten|serveer/)) return 'sauce-brush'
      if (has(text, /\bui\b|fruit/)) return 'saucepan-onions'
      if (has(text, /inkoken|kook|puree|roer/)) return 'saucepan-sauce'
    }
    if (has(text, /verhit|smelt/) && has(text, /olie|boter/) && !has(text, /vlees/)) return pot ? 'pan-oil' : 'pan-butter'
    if (has(text, /schil|suiker/) && has(text, /stroperig|karamel/)) return 'pan-carrots'
    const scene = inDevice(appliance, text, food)
    if (scene !== null) return scene
  }
  if (has(text, /\bproef\b|op smaak/)) return 'taste'
  if (has(text, /serveer|opdienen/) && food !== null) return served[food] ?? null
  return null
}

const files = import.meta.glob<string>('./art/*.webp', { eager: true, query: '?url', import: 'default' })

/** The address of a shipped picture, or null when there is no such file. */
export function artUrl(name: string): string | null {
  return files[`./art/${name}.webp`] ?? null
}
