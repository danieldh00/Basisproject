<script setup lang="ts">
import { computed, nextTick, useTemplateRef, watch } from 'vue'

import { degrees, time } from '../model/live'
import type { WeatherNow } from '../model/weather'
import WeatherIcon from './WeatherIcon.vue'

/** The weather around the house. Met.no only forecasts, so nothing here is called measured. */
const props = defineProps<{ weather: WeatherNow | null; at?: number }>()
const list = useTemplateRef<HTMLOListElement>('list')
/** The hour that the house shows; live that is always the first one. */
const chosen = computed(() => {
  if (props.at === undefined || props.weather === null || props.weather.label === 'live') return null
  const { at } = props
  return props.weather.hours.find((h) => Date.parse(h.time) <= at && at < Date.parse(h.time) + 3_600_000)?.time ?? null
})
watch(chosen, async () => {
  await nextTick()
  const [ol, li] = [list.value, list.value?.querySelector<HTMLElement>('[aria-current]')]
  if (ol !== null && li != null) ol.scrollLeft = li.offsetLeft - ol.offsetLeft - ol.clientWidth / 2 + li.offsetWidth / 2
}, { immediate: true, flush: 'post' })
const round = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 0 })
const rain = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 })
</script>

<template>
  <p v-if="weather === null">
    Het weer is nu niet beschikbaar.
  </p>
  <div
    v-else-if="!weather.known"
    class="weather"
  >
    <p>
      {{ weather.label === 'forecast' ? 'Voor dit moment is er nog geen verwachting.' : 'Van dit moment zijn geen weergegevens bewaard.' }}
    </p>
    <p
      v-if="weather.label === 'measured'"
      class="note"
    >
      Home Assistant onthoudt het weer tien dagen. Vanaf nu bewaart het dashboard elke dag.
    </p>
  </div>
  <div
    v-else
    class="weather"
  >
    <div class="top">
      <strong>{{ weather.temperature !== null ? degrees(weather.temperature) : weather.whole && weather.high !== null ? `${round.format(weather.high)}°` : '–' }}</strong>
      <WeatherIcon
        :icon="weather.icon"
        :size="56"
      />
    </div>
    <p>{{ weather.condition }}{{ weather.whole ? ', de hele dag' : '' }}</p>
    <dl>
      <template v-if="weather.wind !== null">
        <dt>Wind</dt>
        <dd>{{ weather.wind }} Bft</dd>
      </template>
      <template v-if="weather.rain !== null">
        <dt>{{ weather.label === 'live' ? 'Regen komend uur' : weather.whole ? 'Regen die dag' : 'Regen dat uur' }}</dt>
        <dd>{{ weather.rain }}</dd>
      </template>
      <template v-if="weather.high !== null && weather.low !== null">
        <dt>{{ weather.label === 'live' ? 'Rest van vandaag' : 'Hoogste en laagste' }}</dt>
        <dd>{{ round.format(weather.high) }}° / {{ round.format(weather.low) }}°</dd>
      </template>
    </dl>
    <template v-if="weather.hours.length > 0">
      <h3>{{ weather.label === 'live' ? 'Verwachting vandaag' : 'Die dag per uur' }}</h3>
      <ol
        ref="list"
        data-layout-scroll-x
        tabindex="0"
        aria-label="Verwachting per uur"
      >
        <li
          v-for="h in weather.hours"
          :key="h.time"
          :aria-current="h.time === chosen ? 'time' : undefined"
        >
          <span>{{ h.hour }}</span>
          <WeatherIcon
            :icon="h.icon"
            :size="24"
          />
          <b>{{ h.temperature === null ? '–' : `${round.format(h.temperature)}°` }}</b>
          <span
            class="rain"
            :class="{ none: !h.rain }"
          >{{ h.rain === null ? '' : h.rain === 0 ? '0' : rain.format(h.rain) }}<span class="visually-hidden"> millimeter regen</span></span>
        </li>
      </ol>
      <p
        v-if="weather.hours.some((h) => h.rain !== null)"
        class="note"
      >
        Onderste regel: regen in mm per uur{{ weather.label === 'live' ? '' : ', alleen voor uren die nog komen' }}.
      </p>
    </template>
    <p
      v-if="weather.staleSince !== null"
      class="note warn"
    >
      Verwachting van {{ time(weather.staleSince) }}. Vernieuwen lukt nu niet.
    </p>
    <p class="note">
      {{ weather.label === 'measured' ? 'Vastgelegd door Home Assistant, bron Met.no. Niet aan huis gemeten.' : weather.whole ? 'Voor deze dag geeft Met.no alleen een verwachting voor de hele dag.' : 'Van Met.no, niet aan huis gemeten.' }}
    </p>
  </div>
</template>

<style scoped>
.top {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.top strong {
  font-size: 2.75rem;
  font-weight: 400;
  line-height: 1.1;
  letter-spacing: -0.02em;
}

p {
  margin: 0;
}

dl {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 6px 16px;
  margin: 12px 0 0;
  padding-top: 12px;
  border-top: 1px solid rgb(var(--ink) / 12%);
  font-size: 0.875rem;
}

dt {
  color: var(--color-text-muted);
}

dd {
  margin: 0;
  font-weight: 600;
  text-align: right;
}

h3 {
  margin: 16px 0 6px;
  font-size: 0.8125rem;
}

ol {
  /* Holds the hidden texts of the hours too: otherwise they stick out of the scrolling row and widen the page. */
  position: relative;
  display: flex;
  overflow-x: auto;
  gap: 4px;
  margin: 0 -18px;
  padding: 0 14px 4px;
  list-style: none;
  scrollbar-width: none;
}

li {
  display: flex;
  flex: 0 0 38px;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  font-size: 0.8125rem;
}

li[aria-current] {
  border-radius: 12px;
  background: rgb(var(--ink) / 10%);
}

li > span:first-child {
  color: var(--color-text-muted);
}

.rain {
  color: var(--rain);
  font-weight: 600;
}

.rain.none {
  color: var(--color-text-muted);
  font-weight: 400;
}

.note {
  margin-top: 6px;
  color: var(--color-text-muted);
  font-size: 0.75rem;
}

.warn {
  color: var(--color-danger);
}
</style>
