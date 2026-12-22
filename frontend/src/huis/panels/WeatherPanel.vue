<script setup lang="ts">
import { degrees, time } from '../model/live'
import type { WeatherNow } from '../model/weather'
import WeatherIcon from './WeatherIcon.vue'

/** The weather around the house. Met.no only forecasts, so nothing here is called measured. */
defineProps<{ weather: WeatherNow | null }>()
const round = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 0 })
const rain = new Intl.NumberFormat('nl-NL', { maximumFractionDigits: 1 })
</script>

<template>
  <p v-if="weather === null">
    Het weer is nu niet beschikbaar.
  </p>
  <div
    v-else
    class="weather"
  >
    <div class="top">
      <strong>{{ weather.temperature === null ? '–' : degrees(weather.temperature) }}</strong>
      <WeatherIcon
        :icon="weather.icon"
        :size="56"
      />
    </div>
    <p>{{ weather.condition }}</p>
    <dl>
      <template v-if="weather.wind !== null">
        <dt>Wind</dt>
        <dd>{{ weather.wind }} Bft</dd>
      </template>
      <template v-if="weather.rain !== null">
        <dt>Regen komend uur</dt>
        <dd>{{ weather.rain }}</dd>
      </template>
      <template v-if="weather.high !== null && weather.low !== null">
        <dt>Rest van vandaag</dt>
        <dd>{{ round.format(weather.high) }}° / {{ round.format(weather.low) }}°</dd>
      </template>
    </dl>
    <template v-if="weather.hours.length > 0">
      <h3>Verwachting vandaag</h3>
      <ol
        data-layout-scroll-x
        tabindex="0"
        aria-label="Verwachting per uur"
      >
        <li
          v-for="h in weather.hours"
          :key="h.time"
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
      <p class="note">
        Onderste regel: regen in mm per uur.
      </p>
    </template>
    <p
      v-if="weather.staleSince !== null"
      class="note warn"
    >
      Verwachting van {{ time(weather.staleSince) }}. Vernieuwen lukt nu niet.
    </p>
    <p class="note">
      Verwachting van Met.no, niet aan huis gemeten.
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
  border-top: 1px solid rgb(41 37 36 / 12%);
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

li > span:first-child {
  color: var(--color-text-muted);
}

.rain {
  color: #1f63b5;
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
