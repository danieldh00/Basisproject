import { computed, type ComputedRef } from 'vue'

import type { HouseContext } from './context'
import { periodName } from './model/history'
import { time } from './model/live'
import { labelNames } from './model/moment'

/** What the page says about the moment that is shown: live, how old, or a forecast. */
export function useWords(context: () => HouseContext | null): { connection: ComputedRef<{ live: boolean; text: string } | null>; note: ComputedRef<string | null> } {
  const data = computed(() => context()?.data ?? null)
  const connection = computed(() => {
    const live = data.value
    if (live === null) return null
    const { moment } = live
    if (!moment.live.value) return { live: false, text: `${labelNames[moment.label.value]} · ${periodName(moment.date.value, 'day', moment.today.value)} ${time(new Date(moment.at.value).toISOString())}` }
    if (live.live.value) return { live: true, text: 'Live' }
    if (!live.loaded.value) return { live: false, text: 'Verbinden…' }
    const last = live.seenAt.value === null ? '' : ` Laatste stand van ${time(live.seenAt.value)}.`
    return { live: false, text: `${live.problem.value ?? 'Niet live: Home Assistant geeft nu geen nieuwe waarden.'}${last}` }
  })
  /** What is missing at another moment than now. */
  const note = computed(() => {
    const live = data.value
    if (live === null || live.moment.live.value) return null
    if (live.moment.label.value === 'forecast') return live.weather.value?.known === true ? 'Verwachting. Stroom en lampen zijn nog niet bekend.' : 'Voor dit moment is er nog geen verwachting.'
    if (live.record.value !== 'ready') return live.record.value === 'loading' ? 'Gegevens ophalen…' : 'Deze dag is nu niet op te halen.'
    return live.weather.value?.known === true ? null : 'Geen weer en lampen bewaard van dit moment.'
  })
  return { connection, note }
}
