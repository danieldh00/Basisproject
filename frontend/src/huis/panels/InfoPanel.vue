<script setup lang="ts">
import { computed } from 'vue'

import type { HouseContext } from '../context'
import { isLoose } from '../model/devices'

/** How the picture looks, what the lines mean, and what about the house is still an estimate. */
const props = defineProps<{ model: HouseContext['model']; file: HouseContext['file'] | null; arrange?: boolean }>()
const emit = defineEmits<{ arrange: [] }>()
const streams = defineModel<boolean>('streams', { required: true })
const tint = defineModel<boolean>('tint', { required: true })
const guessed = computed(() => props.file?.devices.filter((d) => d.placed && d.estimated).length ?? 0)
const loose = computed(() => props.file?.devices.filter(isLoose) ?? [])
</script>

<template>
  <div>
    <template v-if="file !== null">
      <p>Tik een apparaat aan voor zijn paneel. Tik een lamp nog een keer aan om hem te schakelen.</p>
      <label><input
        v-model="streams"
        type="checkbox"
      >Stroom laten zien</label>
      <label><input
        v-model="tint"
        type="checkbox"
      >Kamers kleuren naar temperatuur</label>
      <h3>De lijnen</h3>
      <ul class="legend">
        <li><i class="sun" />Eigen zon</li>
        <li><i class="grid" />Het stroomnet</li>
        <li><i class="measured" />Gemeten apparaat</li>
        <li><i class="rest" />Niet gemeten</li>
      </ul>
      <p>Hoe dikker en sneller, hoe meer stroom. Geen lijn betekent geen stroom. De route is een illustratie: de echte leidingen lopen anders.</p>
    </template>
    <button
      v-if="arrange && file !== null"
      type="button"
      class="arrange"
      @click="emit('arrange')"
    >
      Indelen
    </button>
    <h3>Tijd en weer</h3>
    <p>
      Sleep de zon langs haar baan voor een ander uur, of kies een andere dag. Dan zie je het weer, de lampen en de stroom van toen, met het gemiddelde per uur. Van later is er alleen de weersverwachting. Bedienen kan alleen live.
    </p>
    <p>Het weer komt uit Home Assistant (bron Met.no), niet van een meter aan huis. Dagen van voor de eerste opname hebben geen weer.</p>
    <template v-if="loose.length > 0">
      <h3>Nog te plaatsen</h3>
      <p>Deze apparaten staan in Home Assistant in een ruimte die dit huis niet heeft. Met Indelen geef je ze een plek:</p>
      <ul>
        <li
          v-for="d in loose"
          :key="d.id"
        >
          {{ d.name }} ({{ d.area ?? 'geen ruimte' }})
        </li>
      </ul>
    </template>
    <template v-if="model.estimates.length > 0 || guessed > 0">
      <h3>Geschat, nog niet gemeten</h3>
      <ul>
        <li v-if="guessed > 0">
          De plek van {{ guessed }} apparaten in hun kamer.
        </li>
        <li
          v-for="line in model.estimates"
          :key="line"
        >
          {{ line }}
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.arrange {
  width: 100%;
  min-height: var(--target-min);
  margin-top: 12px;
  border: 1px solid rgb(var(--ink) / 18%);
  border-radius: var(--radius-pill);
  background: var(--raised);
  color: var(--color-text);
  font: inherit;
  font-weight: 600;
  cursor: pointer;
}

label {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: var(--target-min);
  font-size: 0.9375rem;
  cursor: pointer;
}

input {
  width: 20px;
  height: 20px;
  margin: 0;
  accent-color: var(--color-accent);
}

h3 {
  margin: 12px 0 4px;
  font-size: 0.875rem;
}

ul {
  margin: 0;
  padding-left: 18px;
  font-size: 0.875rem;
  line-height: 1.45;
}

.legend {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 4px 12px;
  padding: 0;
  list-style: none;
}

.legend li {
  display: flex;
  align-items: center;
  gap: 8px;
}

i {
  width: 18px;
  height: 4px;
  border-radius: 2px;
}

/* The colours of the streams in the picture. Not as a style attribute: the security policy of the page refuses that. */
.sun {
  background: #f0a010;
}

.grid {
  background: #2f86ee;
}

.measured {
  background: #54483c;
}

.rest {
  background: #948b80;
}

p {
  margin: 8px 0 0;
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}
</style>
