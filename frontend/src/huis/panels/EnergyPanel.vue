<script setup lang="ts">
import { computed, ref } from 'vue'

import type { HistoryPeriod } from '@/api/house'

import type { HouseDevices } from '../model/devices'
import { energyHistory, periodName, reachesToday, stepDate } from '../model/history'
import { cubic, degrees, kwh, money, time, watts, type EnergyNow } from '../model/live'
import type { LoadHistory } from '../useHistory'
import { useHistory } from '../useHistory'
import EnergyBars from './EnergyBars.vue'

/** The house: what it uses now, and any day, week, month or year since measuring began. */
const props = defineProps<{ file: HouseDevices; energy: EnergyNow; value: (id: string | undefined) => number | null; load: LoadHistory; today: string }>()

const periods: { id: HistoryPeriod; name: string }[] = [{ id: 'day', name: 'Dag' }, { id: 'week', name: 'Week' }, { id: 'month', name: 'Maand' }, { id: 'year', name: 'Jaar' }]
const period = ref<HistoryPeriod>('day')
const date = ref(props.today)
const { data, status } = useHistory(() => ({ period: period.value, date: date.value }), props.load)
/** The answer belongs to the period on the screen; during loading the previous one stays, dimmed. */
const shownPeriod = computed<HistoryPeriod>(() => {
  if (data.value === null) return period.value
  const days = (Date.parse(data.value.end) - Date.parse(data.value.start)) / 86_400_000
  return days < 2 ? 'day' : days < 8 ? 'week' : days < 40 ? 'month' : 'year'
})
const past = computed(() => (data.value === null ? null : energyHistory(props.file, data.value, shownPeriod.value)))
const current = computed(() => period.value === 'day' && date.value === props.today)
const last = computed(() => reachesToday(date.value, period.value, props.today))
const roles = computed(() => props.file.energy)
const cost = computed(() => {
  if (current.value) {
    const paid = props.value(roles.value?.costToday)
    return paid === null ? null : { power: paid - (props.value(roles.value?.earnedToday) ?? 0), gas: props.value(roles.value?.gasCostToday) }
  }
  return past.value?.powerCost == null ? null : { power: past.value.powerCost, gas: past.value.gasCost }
})
/** Totals of today come from the live counters: the history of the running hour is only complete an hour later. */
const totals = computed(() => {
  const old = past.value
  if (old === null) return null
  const live = (id: string | undefined, other: number | null): number | null => (current.value ? (props.value(id) ?? other) : other)
  const taken = live(roles.value?.importedToday, old.fromGrid)
  const toGrid = live(roles.value?.exportedToday, old.toGrid)
  const solar = live(roles.value?.solarToday, old.solar)
  return { use: taken === null ? null : taken + Math.max(0, (solar ?? 0) - (toGrid ?? 0)), solar, toGrid, gas: live(roles.value?.gasToday, old.gas) }
})
const share = computed(() => {
  const { use, solarToHouse } = props.energy
  return use === null || solarToHouse === null || use < 1 ? null : Math.round((solarToHouse / use) * 100)
})
const most = computed(() => past.value?.devices.slice(0, 5) ?? [])

function choose(next: HistoryPeriod): void {
  period.value = next
}
function step(by: number): void {
  const next = stepDate(date.value, period.value, by)
  date.value = next > props.today ? props.today : next
}
</script>

<template>
  <div class="energy">
    <div class="now">
      <strong>{{ energy.use === null ? '–' : watts(energy.use) }}</strong>
      <p v-if="energy.use === null">
        Het verbruik is nu niet te berekenen.
      </p>
      <p v-else>
        {{ share !== null && energy.solar !== null && energy.solar > 0 ? `verbruikt je huis nu, ${share}% eigen zon` : 'verbruikt je huis nu' }}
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
        <dt><i class="grid" />{{ energy.grid !== null && energy.grid < 0 ? 'Naar het net' : 'Van het net' }}</dt>
        <dd>{{ energy.grid === null ? 'onbekend' : watts(Math.abs(energy.grid)) }}</dd>
        <dt><i class="rest" />Niet gemeten</dt>
        <dd>{{ energy.unmeasured === null ? 'onbekend' : watts(energy.unmeasured) }}</dd>
      </dl>
      <p
        v-if="energy.solarAt !== null"
        class="note"
      >
        Zon gemeten om {{ time(energy.solarAt) }}, de rest elke paar seconden.
      </p>
    </div>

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
      v-if="status === 'failed' && past === null"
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
        v-if="totals?.use == null && status !== 'loading'"
        role="status"
      >
        Voor deze periode heeft Home Assistant geen meting.
      </p>
      <template v-else>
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
          Gemeten door Home Assistant{{ current && data?.fetched_at != null ? `, bijgewerkt om ${time(data.fetched_at)}` : '' }}. Buitentemperatuur is van Met.no.{{ current ? '' : ' Regen en wind van voorbije dagen zijn niet bewaard.' }}
        </p>
      </template>
    </template>
  </div>
</template>

<style scoped>
.energy {
  display: flex;
  flex-direction: column;
}

p {
  margin: 0;
}

.now strong {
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

.tabs {
  display: flex;
  margin-top: 16px;
  padding: 3px;
  border-radius: 22px;
  background: rgb(41 37 36 / 7%);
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
  background: #fff;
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
  border-bottom: 1px solid rgb(41 37 36 / 10%);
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
