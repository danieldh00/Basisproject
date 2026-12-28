<script setup lang="ts">
import { computed, ref } from 'vue'

import type { HistoryPeriod } from '@/api/house'
import { formatDateTime } from '@/format'

import type { HouseDevices } from '../model/devices'
import { energyHistory, periodName, reachesToday, stepDate, withThisHour } from '../model/history'
import { cubic, degrees, kwh, money, time, watts, type EnergyNow } from '../model/live'
import type { WeatherNow } from '../model/weather'
import type { LoadHistory } from '../useHistory'
import { useHistory } from '../useHistory'
import type { Moment } from '../useMoment'
import EnergyBars from './EnergyBars.vue'
import WeatherIcon from './WeatherIcon.vue'

/**
 * The house: what it uses now, and any day, week, month or year since measuring began. The day is shared with the whole
 * page: another day here shows its weather, lamps and power in the house too. A longer period leaves the house live.
 */
const props = defineProps<{ file: HouseDevices; energy: EnergyNow; value: (id: string | undefined) => number | null; load: LoadHistory; at: number; moment: Moment; weather: WeatherNow | null }>()

const periods: { id: HistoryPeriod; name: string }[] = [{ id: 'day', name: 'Dag' }, { id: 'week', name: 'Week' }, { id: 'month', name: 'Maand' }, { id: 'year', name: 'Jaar' }]
const { today, live } = props.moment
const period = ref<HistoryPeriod>('day')
/** For a week, month or year. */
const anchor = ref(today.value)
const date = computed(() => (period.value === 'day' ? props.moment.date.value : anchor.value))
const coming = computed(() => date.value > today.value)
const question = computed(() => (coming.value ? null : { period: period.value, date: date.value }))
const { data: answer, key, status } = useHistory(() => question.value, props.load)
/** During loading the previous period stays, dimmed; after a failure only figures of the chosen period may stand here. */
const data = computed(() => (status.value === 'loading' || key.value === JSON.stringify(question.value) ? answer.value : null))
const shownPeriod = computed<HistoryPeriod>(() => {
  if (data.value === null) return period.value
  const days = (Date.parse(data.value.end) - Date.parse(data.value.start)) / 86_400_000
  return days < 2 ? 'day' : days < 8 ? 'week' : days < 40 ? 'month' : 'year'
})
const current = computed(() => period.value === 'day' && date.value === today.value)
const past = computed(() => {
  const history = data.value
  if (history === null) return null
  return energyHistory(props.file, current.value && shownPeriod.value === 'day' ? withThisHour(history, props.value, props.at) : history, shownPeriod.value)
})
const last = computed(() => (period.value === 'day' ? date.value >= props.moment.last.value : reachesToday(date.value, period.value, today.value)))
const cost = computed(() => (past.value?.powerCost == null ? null : { power: past.value.powerCost, gas: past.value.gasCost }))
const totals = past
const share = computed(() => {
  const { use, solarToHouse } = props.energy
  return use === null || solarToHouse === null || use < 1 ? null : Math.round((solarToHouse / use) * 100)
})
const most = computed(() => past.value?.devices.slice(0, 5) ?? [])
const uses = computed(() => (live.value ? 'verbruikt je huis nu' : 'verbruikte je huis gemiddeld in dat uur'))

function choose(next: HistoryPeriod): void {
  if (next !== 'day' && period.value === 'day') {
    anchor.value = date.value > today.value ? today.value : date.value
    props.moment.back()
  }
  period.value = next
}
function step(by: number): void {
  const next = stepDate(date.value, period.value, by)
  if (period.value === 'day') props.moment.goDay(next)
  else anchor.value = next > today.value ? today.value : next
}
</script>

<template>
  <div class="energy">
    <p v-if="moment.label.value === 'forecast'">
      Dit moment moet nog komen. Er is alleen een weersverwachting, geen stroom.
    </p>
    <div
      v-else
      class="now"
    >
      <strong>{{ energy.use === null ? '–' : watts(energy.use) }}</strong>
      <p v-if="energy.use === null">
        {{ live ? 'Het verbruik is nu niet te berekenen.' : 'Van dit uur is geen meting.' }}
      </p>
      <p v-else>
        {{ share !== null && energy.solar !== null && energy.solar > 0 ? `${uses}, ${share}% eigen zon` : uses }}
      </p>
      <div
        v-if="share !== null"
        class="mix"
        aria-hidden="true"
      >
        <span
          class="sun"
          :style="{ flexGrow: share }"
        />
        <span
          class="grid"
          :style="{ flexGrow: 100 - share }"
        />
      </div>
      <dl>
        <dt><i class="sun" />Zonnepanelen</dt>
        <dd>{{ energy.solar === null ? 'onbekend' : watts(energy.solar) }}</dd>
        <template v-if="energy.fromGrid === null || energy.fromGrid > 0 || !energy.toGrid">
          <dt><i class="grid" />Van het net</dt>
          <dd>{{ energy.fromGrid === null ? 'onbekend' : watts(energy.fromGrid) }}</dd>
        </template>
        <template v-if="energy.toGrid">
          <dt><i class="back" />Naar het net</dt>
          <dd>{{ watts(energy.toGrid) }}</dd>
        </template>
        <dt><i class="rest" />Niet gemeten</dt>
        <dd>{{ energy.unmeasured === null ? 'onbekend' : watts(energy.unmeasured) }}</dd>
      </dl>
      <p
        v-if="live && energy.solarAt !== null"
        class="note"
      >
        Zon gemeten om {{ time(energy.solarAt) }}, de rest elke paar seconden.
      </p>
    </div>

    <div class="history">
    <div
      class="tabs"
      role="group"
      aria-label="Periode"
    >
      <button
        v-for="p in periods"
        :key="p.id"
        type="button"
        :aria-pressed="period === p.id"
        @click="choose(p.id)"
      >
        {{ p.name }}
      </button>
    </div>
    <div class="when">
      <button
        type="button"
        aria-label="Eerder"
        @click="step(-1)"
      >
        ‹
      </button>
      <b aria-live="polite">{{ periodName(date, period, today) }}</b>
      <button
        type="button"
        aria-label="Later"
        :disabled="last"
        @click="step(1)"
      >
        ›
      </button>
    </div>

    <p
      v-if="period === 'day' && weather !== null && weather.known"
      class="weather"
    >
      <WeatherIcon
        :icon="weather.icon"
        :size="28"
      />
      <span>{{ weather.condition }}<template v-if="weather.high !== null && weather.low !== null">, {{ degrees(weather.low) }} tot {{ degrees(weather.high) }}</template></span>
    </p>
    <template v-if="coming" />
    <p
      v-else-if="status === 'failed' && past === null"
      role="alert"
    >
      De geschiedenis is nu niet op te halen. Er wordt vanzelf opnieuw geprobeerd.
    </p>
    <p
      v-else-if="past === null"
      role="status"
    >
      Geschiedenis ophalen…
    </p>
    <template v-else>
      <p
        v-if="totals?.fromGrid == null && status !== 'loading'"
        role="status"
      >
        Voor deze periode heeft Home Assistant geen meting.
      </p>
      <template v-else>
        <p
          v-if="status === 'failed'"
          role="alert"
        >
          Bijwerken lukt nu niet.<template v-if="data?.fetched_at != null">
            Dit zijn de cijfers tot {{ formatDateTime(data.fetched_at) }}.
          </template>
        </p>
        <EnergyBars
          :bars="past.bars"
          :busy="status === 'loading'"
        />
        <dl :class="{ busy: status === 'loading' }">
          <dt>Verbruik</dt>
          <dd>{{ totals?.use == null ? '–' : kwh(totals.use) }}</dd>
          <template v-if="totals?.solar != null">
            <dt>Zon opgewekt</dt>
            <dd>{{ kwh(totals.solar) }}</dd>
          </template>
          <template v-if="totals?.toGrid != null">
            <dt>Teruggeleverd</dt>
            <dd>{{ kwh(totals.toGrid) }}</dd>
          </template>
          <template v-if="totals?.gas != null">
            <dt>Gas</dt>
            <dd>{{ cubic(totals.gas) }}</dd>
          </template>
          <template v-if="cost !== null">
            <dt>Kosten stroom</dt>
            <dd>{{ money(cost.power) }}</dd>
          </template>
          <template v-if="cost?.gas != null">
            <dt>Kosten gas</dt>
            <dd>{{ money(cost.gas) }}</dd>
          </template>
          <dt>Buiten</dt>
          <dd>{{ past.temperature === null ? 'geen gegevens' : `${degrees(past.temperature.low)} tot ${degrees(past.temperature.high)}` }}</dd>
        </dl>
        <details v-if="most.length > 0">
          <summary>Grootste verbruikers</summary>
          <dl>
            <template
              v-for="d in most"
              :key="d.id"
            >
              <dt>{{ d.name }}</dt>
              <dd>{{ kwh(d.use) }}</dd>
            </template>
          </dl>
        </details>
        <details>
          <summary>Als tabel</summary>
          <div class="table">
            <table>
              <thead>
                <tr>
                  <th scope="col">
                    Wanneer
                  </th>
                  <th scope="col">
                    Eigen zon
                  </th>
                  <th scope="col">
                    Van het net
                  </th>
                  <th scope="col">
                    Terug
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="bar in past.bars"
                  :key="bar.start"
                >
                  <th scope="row">
                    {{ bar.title }}
                  </th>
                  <td>{{ bar.fromSun === null ? '–' : kwh(bar.fromSun) }}</td>
                  <td>{{ bar.fromGrid === null ? '–' : kwh(bar.fromGrid) }}</td>
                  <td>{{ bar.toGrid === null ? '–' : kwh(bar.toGrid) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </details>
        <p class="note">
          Gemeten door Home Assistant{{ current && data?.fetched_at != null ? `, bijgewerkt om ${time(data.fetched_at)}` : '' }}. Buitentemperatuur is van Met.no.
        </p>
      </template>
    </template>
    </div>
  </div>
</template>

<style scoped>
.energy {
  display: flex;
  flex-direction: column;
}

/* What happens now stays in view, the history scrolls below it. A low screen needs all its height for scrolling. */
@media (height >= 600px) {
  .now {
    position: sticky;
    z-index: 1;
    top: 0;
    margin-inline: -18px;
    padding: 0 18px 10px;
    background: var(--glass);
  }
}

p {
  margin: 0;
}

.now strong {
  display: block;
  font-size: 2.75rem;
  font-weight: 400;
  line-height: 1.1;
  letter-spacing: -0.02em;
}

.mix {
  display: flex;
  gap: 3px;
  height: 8px;
  margin-top: 10px;
}

.mix span {
  flex-basis: 0;
  border-radius: 4px;
}

.sun {
  background: #c98500;
}

.grid {
  background: #2a78d6;
}

.back {
  background: #e6bf73;
}
.rest {
  background: #948b80;
}

dl {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 5px 14px;
  margin: 10px 0 0;
  font-size: 0.875rem;
}

dl.busy {
  opacity: 0.45;
}

dt {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--color-text-muted);
}

dd {
  margin: 0;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  text-align: right;
}

i {
  width: 10px;
  height: 10px;
  border-radius: 50%;
}

.weather {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 0.875rem;
}

.tabs {
  display: flex;
  margin-top: 16px;
  padding: 3px;
  border-radius: 22px;
  background: rgb(var(--ink) / 7%);
}

.tabs button {
  flex: 1;
  min-height: 38px;
  border: 0;
  border-radius: 19px;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
}

.tabs button[aria-pressed='true'] {
  background: var(--raised);
  box-shadow: 0 1px 4px rgb(60 45 30 / 18%);
}

.when {
  display: flex;
  align-items: center;
  justify-content: space-between;
  text-align: center;
}

.when button {
  width: var(--target-min);
  height: var(--target-min);
  border: 0;
  background: none;
  color: var(--color-text);
  font-size: 1.5rem;
  line-height: 1;
  cursor: pointer;
}

.when button:disabled {
  opacity: 0.25;
  cursor: default;
}

details {
  margin-top: 8px;
  font-size: 0.875rem;
}

summary {
  min-height: 32px;
  padding-block: 6px;
  font-weight: 600;
  cursor: pointer;
}

.table {
  overflow-x: auto;
}

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.75rem;
}

th,
td {
  padding: 4px 6px 4px 0;
  border-bottom: 1px solid rgb(var(--ink) / 10%);
  font-variant-numeric: tabular-nums;
  text-align: right;
}

th {
  font-weight: 600;
}

th:first-child {
  text-align: left;
}

.note {
  margin-top: 8px;
  color: var(--color-text-muted);
  font-size: 0.75rem;
}
</style>
