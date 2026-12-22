<script setup lang="ts">
import { computed, useTemplateRef, watch } from 'vue'

import type { HouseContext } from '../context'
import { isLoose, isVirtual } from '../model/devices'
import { roundTo } from '../model/arrange'
import type { Edit } from '../useEditing'

/** The edit mode in words and buttons: everything a drag in the picture does can be done here too. */
const props = defineProps<{ context: HouseContext; edit: Edit; level: number | null; toward: (x: number, y: number) => [number, number] }>()
const emit = defineEmits<{ look: [id: string]; put: [id: string]; done: [] }>()

const root = useTemplateRef<HTMLDivElement>('root')
// Another subject starts at its top, also when the list was scrolled down.
watch(() => props.edit.chosen.value, () => {
  if (root.value?.parentElement != null) root.value.parentElement.scrollTop = 0
}, { flush: 'post' })
const STEP = 0.05
const device = computed(() => props.edit.device.value)
const route = computed(() => props.edit.route.value)
const file = computed(() => props.context.file)
const arrange = computed(() => props.context.arrange)
const open = computed(() => (props.level === null ? null : (props.context.model.levels[props.level]?.id ?? null)))
const loose = computed(() => file.value.devices.filter(isLoose))
const here = computed(() => file.value.devices.filter((d) => d.placed && d.kind !== 'solar-panels' && (open.value === null ? d.kind === 'outdoor-lamp' : d.level === open.value && d.kind !== 'outdoor-lamp')).sort((a, b) => a.name.localeCompare(b.name, 'nl')))
const virtual = computed(() => file.value.devices.filter(isVirtual))
const names: Record<string, string> = { grid: 'Van straat naar meter', attic: 'Dak naar omvormer', solar: 'Omvormer naar meter', unmeasured: 'Niet gemeten' }
const main = computed(() => props.edit.routes.value.filter((r) => r.id in names))
const ofDevice = computed(() => props.edit.routes.value.find((r) => r.id === device.value?.id))
const title = computed(() => device.value?.name ?? (route.value === null ? null : (names[route.value.id] ?? file.value.devices.find((d) => d.id === route.value?.id)?.name ?? '')))
const rooms = computed(() => props.context.model.levels.flatMap((l) => l.rooms.map((r) => ({ ...r, level: l.id }))))
const room = computed(() => rooms.value.find((r) => r.id === device.value?.room && r.level === device.value.level)?.name ?? null)
const plain = (text: string): string => text.toLowerCase().trim()
const elsewhere = computed(() => {
  const area = device.value?.area ?? null
  return area !== null && room.value !== null && plain(area) !== plain(room.value) ? area : null
})
const ceiling = computed(() => props.context.model.levels.find((l) => l.id === device.value?.level)?.ceiling ?? 3)

function nudge(x: number, y: number): void {
  const [dx, dy] = props.toward(x, y)
  props.edit.slide(dx * STEP, dy * STEP, 0)
}
const centimetres = (z: number): number => Math.round(z * 100)
function setHeight(e: Event): void {
  const value = Number((e.target as HTMLInputElement).value)
  if (Number.isFinite(value)) props.edit.height(roundTo(value / 100, 0.01))
}
</script>

<template>
  <div
    ref="root"
    class="place"
  >
    <template v-if="title !== null">
      <h3>{{ title }}</h3>
      <button
        type="button"
        class="plain"
        @click="edit.choose(null)"
      >
        ‹ Alles
      </button>
    </template>

    <template v-if="device !== null && device.placed">
      <p>
        {{ room ?? 'Buiten de kamers' }}
      </p>
      <p v-if="elsewhere !== null">
        In Home Assistant hoort dit apparaat bij {{ elsewhere }}. Dat verandert hier niet.
      </p>
      <p class="note">
        Sleep het apparaat in het beeld, of schuif het met de knoppen 5 cm per keer.
      </p>
      <div class="moves">
        <div
          class="pad"
          role="group"
          aria-label="Schuiven"
        >
          <button
            type="button"
            class="up"
            aria-label="Naar achteren"
            @click="nudge(0, 1)"
          >
            ↑
          </button>
          <button
            type="button"
            class="left"
            aria-label="Naar links"
            @click="nudge(-1, 0)"
          >
            ←
          </button>
          <button
            type="button"
            class="right"
            aria-label="Naar rechts"
            @click="nudge(1, 0)"
          >
            →
          </button>
          <button
            type="button"
            class="down"
            aria-label="Naar voren"
            @click="nudge(0, -1)"
          >
            ↓
          </button>
        </div>
        <div
          class="turn"
          role="group"
          aria-label="Draaien"
        >
          <button
            type="button"
            aria-label="Linksom draaien"
            @click="edit.turn(15)"
          >
            ↺
          </button>
          <button
            type="button"
            aria-label="Rechtsom draaien"
            @click="edit.turn(-15)"
          >
            ↻
          </button>
          <span>{{ device.turn }}°</span>
        </div>
      </div>
      <label class="field">
        <span>Hoogte (cm)</span>
        <input
          type="number"
          inputmode="numeric"
          step="5"
          min="-300"
          max="1200"
          :value="centimetres(device.at[2])"
          @change="setHeight"
        >
        <input
          type="range"
          aria-label="Hoogte"
          min="0"
          :max="centimetres(ceiling)"
          :value="centimetres(device.at[2])"
          @change="setHeight"
        >
      </label>
      <label
        v-if="device.kind !== 'outdoor-lamp'"
        class="field"
      >
        <span>Verdieping</span>
        <select
          :value="device.level"
          @change="(e) => { edit.toLevel((e.target as HTMLSelectElement).value); emit('look', device?.id ?? '') }"
        >
          <option
            v-for="l in context.model.levels"
            :key="l.id"
            :value="l.id"
          >
            {{ l.name }}
          </option>
        </select>
      </label>
      <div class="actions">
        <button
          v-if="ofDevice !== undefined"
          type="button"
          @click="edit.choose(`stream:${device.id}`)"
        >
          Stroomlijn verleggen
        </button>
        <button
          type="button"
          @click="edit.hide(!device.hidden)"
        >
          {{ device.hidden ? 'Weer laten zien' : 'Verbergen' }}
        </button>
        <button
          v-if="edit.own.value"
          type="button"
          @click="edit.reset()"
        >
          Automatische plek
        </button>
      </div>
    </template>

    <template v-else-if="route !== null">
      <p class="note">
        Sleep een bol om de lijn te verleggen. Een lichte bol halverwege maakt een nieuwe hoek.
      </p>
      <div class="actions">
        <button
          v-if="edit.own.value"
          type="button"
          @click="edit.reset()"
        >
          Automatische lijn
        </button>
      </div>
    </template>

    <template v-else>
      <p>Tik een apparaat aan in het beeld, of kies het hier. Daarna sleep je het.</p>
      <template v-if="loose.length > 0">
        <h3>Nog te plaatsen</h3>
        <ul>
          <li
            v-for="d in loose"
            :key="d.id"
          >
            <span>{{ d.name }}<small>{{ d.area ?? 'Geen ruimte in Home Assistant' }}</small></span>
            <button
              type="button"
              :aria-label="`${d.name} hier zetten`"
              @click="emit('put', d.id)"
            >
              Hier zetten
            </button>
          </li>
        </ul>
      </template>
      <h3>{{ open === null ? 'Buiten' : context.model.levels.find((l) => l.id === open)?.name }}</h3>
      <ul>
        <li
          v-for="d in here"
          :key="d.id"
        >
          <button
            type="button"
            class="pick"
            @click="emit('look', d.id)"
          >
            {{ d.name }}<small v-if="d.hidden">Verborgen</small>
          </button>
        </li>
      </ul>
      <template v-if="main.length > 0">
        <h3>Stroomlijnen</h3>
        <ul>
          <li
            v-for="r in main"
            :key="r.id"
          >
            <button
              type="button"
              class="pick"
              @click="edit.choose(`stream:${r.id}`)"
            >
              {{ names[r.id] }}
            </button>
          </li>
        </ul>
      </template>
      <template v-if="virtual.length > 0">
        <h3>Automatiseringen en scripts</h3>
        <p class="note">
          Alleen wat je aanvinkt, komt op de pagina en is te bedienen.
        </p>
        <label
          v-for="d in virtual"
          :key="d.id"
          class="tick"
        ><input
          type="checkbox"
          :checked="d.shown"
          @change="edit.show(d.id, !d.shown)"
        ><span>{{ d.name }}<small>{{ d.kind === 'script' ? 'Script' : 'Automatisering' }}</small></span></label>
      </template>
    </template>

    <p
      v-if="arrange.problem.value !== null"
      class="problem"
      role="alert"
    >
      {{ arrange.problem.value }}
    </p>
    <div class="end">
      <button
        type="button"
        :disabled="!arrange.canUndo.value"
        @click="arrange.undo()"
      >
        Ongedaan maken
      </button>
      <button
        type="button"
        class="ready"
        @click="emit('done')"
      >
        Klaar
      </button>
    </div>
    <p
      class="note"
      role="status"
    >
      {{ arrange.saving.value ? 'Opslaan…' : 'Wijzigingen worden vanzelf opgeslagen, voor al je schermen.' }}
    </p>
  </div>
</template>

<style scoped>
.place {
  display: grid;
  gap: 8px;
}

p {
  margin: 0;
  font-size: 0.875rem;
}

h3 {
  margin: 4px 0 0;
  font-size: 0.9375rem;
}

ul {
  margin: 0 -8px;
  padding: 0;
  list-style: none;
}

li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding-left: 8px;
  font-size: 0.875rem;
}

li:has(.pick) {
  padding: 0;
}

small {
  display: block;
  color: var(--color-text-muted);
  font-weight: 400;
}

button {
  min-height: var(--target-min);
  padding: 0 14px;
  border: 1px solid var(--color-border-strong);
  border-radius: 22px;
  background: var(--raised);
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
}

button:disabled {
  opacity: 0.45;
  cursor: default;
}

.plain {
  justify-self: start;
  padding: 0;
  border: 0;
  background: none;
}

.pick {
  width: 100%;
  padding: 0 8px;
  border: 0;
  border-radius: 12px;
  background: none;
  font-weight: 400;
  text-align: left;
}

.pick:hover {
  background: rgb(var(--ink) / 6%);
}

.moves {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.pad {
  display: grid;
  grid-template-areas: '. up .' 'left . right' '. down .';
  grid-template-columns: repeat(3, var(--target-min));
}

.pad button,
.turn button {
  width: var(--target-min);
  padding: 0;
  font-size: 1.125rem;
}

.up { grid-area: up; }
.left { grid-area: left; }
.right { grid-area: right; }
.down { grid-area: down; }

.turn {
  display: grid;
  grid-template-columns: repeat(2, var(--target-min));
  gap: 4px;
  text-align: center;
}

.turn span {
  grid-column: 1 / -1;
  font-size: 0.875rem;
  font-variant-numeric: tabular-nums;
}

.field {
  display: grid;
  grid-template-columns: 1fr 110px;
  align-items: center;
  gap: 4px 12px;
  font-size: 0.875rem;
}

.field input[type='range'] {
  grid-column: 1 / -1;
  width: 100%;
  height: var(--target-min);
  margin: 0;
  accent-color: var(--color-accent);
}

.field input[type='number'],
.field select {
  width: 100%;
  min-height: var(--target-min);
  padding: 0 10px;
  border: 1px solid var(--color-border-strong);
  border-radius: 12px;
  background: var(--raised);
  color: var(--color-text);
  font: inherit;
  font-size: 1rem;
}

.field select {
  grid-column: 1 / -1;
}

.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.tick {
  display: flex;
  align-items: center;
  gap: 12px;
  min-height: var(--target-min);
  font-size: 0.875rem;
  cursor: pointer;
}

.tick input {
  flex: none;
  width: 20px;
  height: 20px;
  margin: 0;
  accent-color: var(--color-accent);
}

.end {
  display: grid;
  grid-template-columns: 3fr 2fr;
  gap: 8px;
  padding-top: 8px;
  border-top: 1px solid rgb(var(--ink) / 12%);
}

.ready {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.note {
  color: var(--color-text-muted);
  font-size: 0.8125rem;
}

.problem {
  padding: 8px 12px;
  border-radius: 12px;
  background: var(--warm);
}
</style>
