<script setup lang="ts">
import { computed } from 'vue'

import type { HouseContext } from '../context'
import type { Edit } from '../useEditing'
import type { Furnishing } from '../useFurniture'
import MovePad from './MovePad.vue'

/** Moving, swapping and proposing furniture (ADR 0102), in the edit mode. */
const props = defineProps<{ context: HouseContext; edit: Edit; furniture: Furnishing; toward: (x: number, y: number) => [number, number] }>()
const emit = defineEmits<{ level: [index: number] }>()

const STEP = 0.05
const one = computed(() => props.furniture.chosen.value)
const there = computed(() => props.furniture.all.value.filter((s) => s.there && s.piece.kind !== 'chair'))
const chairs = computed(() => props.furniture.all.value.filter((s) => s.there && s.piece.kind === 'chair'))
const gone = computed(() => props.furniture.all.value.filter((s) => !s.there && !s.piece.spare && !(s.piece.swap !== undefined && there.value.some((o) => o.piece.swap === s.piece.swap))))
const trouble = computed(() => {
  const what = props.furniture.trouble.value
  if (what === null) return null
  return what.kind === 'piece' ? `Staat tegen: ${what.name}.` : what.kind === 'door' ? 'Staat in de weg bij een deur.' : 'Past hier niet: muur of vaste kast.'
})
const floors = computed(() => props.furniture.rooms.value.map((r) => ({ name: r.name, index: props.context.model.levels.findIndex((l) => l.id === r.level) })))

function nudge(x: number, y: number): void {
  const [dx, dy] = props.toward(x, y)
  props.furniture.slide(dx * STEP, dy * STEP)
}
</script>

<template>
  <div class="furniture">
    <template v-if="furniture.room.value === null">
      <p>Meubels verplaatsen kan in:</p>
      <div class="actions">
        <button
          v-for="f in floors"
          :key="f.name"
          type="button"
          @click="emit('level', f.index)"
        >
          {{ f.name }}
        </button>
      </div>
    </template>

    <template v-else>
      <div
        v-if="furniture.changed.value || furniture.paused.value"
        class="which"
        role="group"
        aria-label="Welke opstelling staat er?"
      >
        <button
          type="button"
          :aria-pressed="!furniture.changed.value"
          @click="furniture.look(false)"
        >
          Zoals nu
        </button>
        <button
          type="button"
          :aria-pressed="furniture.changed.value"
          @click="furniture.look(true)"
        >
          Proef
        </button>
      </div>

      <template v-if="one !== null && one.there">
        <h3>{{ one.piece.name }}</h3>
        <button
          type="button"
          class="plain"
          @click="edit.choose(null)"
        >
          ‹ Alle meubels
        </button>
        <p class="note">
          Sleep het meubel in het beeld, of schuif het met de knoppen 5 cm per keer.
        </p>
        <MovePad
          :turn="Math.round(one.pose.turn)"
          @nudge="nudge"
          @turn="furniture.turn"
        />
        <p
          v-if="trouble !== null"
          class="problem"
          role="status"
        >
          {{ trouble }}
        </p>
        <label
          v-if="one.piece.kind === 'table'"
          class="tick"
        ><input
          type="checkbox"
          :checked="furniture.together.value"
          @change="furniture.join(!furniture.together.value)"
        ><span>Stoelen schuiven mee</span></label>
        <div class="actions">
          <button
            v-for="o in furniture.others.value"
            :key="o.id"
            type="button"
            @click="furniture.swap(o.id)"
          >
            Wissel met {{ o.name.toLowerCase() }}
          </button>
          <button
            type="button"
            @click="furniture.present(one.piece.id, false)"
          >
            Weghalen
          </button>
        </div>
      </template>

      <template v-else>
        <h3>Andere opstellingen</h3>
        <p
          v-if="furniture.proposals.value === null"
          role="status"
        >
          Opstellingen uitrekenen…
        </p>
        <p v-else-if="furniture.proposals.value.length === 0">
          Met deze meubels past er geen andere opstelling.
        </p>
        <ul
          v-else
          class="ideas"
        >
          <li
            v-for="p in furniture.proposals.value"
            :key="p.id"
          >
            <span>
              {{ p.name }}
              <small
                v-for="g in p.good"
                :key="g"
              >+ {{ g }}</small>
              <small
                v-for="l in p.less"
                :key="l"
              >− {{ l }}</small>
            </span>
            <button
              type="button"
              :aria-label="`${p.name} proberen`"
              :aria-pressed="furniture.tried.value === p.id"
              @click="furniture.attempt(p)"
            >
              {{ furniture.tried.value === p.id ? 'In beeld' : 'Proberen' }}
            </button>
          </li>
        </ul>
        <h3>Zelf schuiven</h3>
        <p class="note">
          Tik een meubel aan in het beeld, of kies het hier.
        </p>
        <ul>
          <li
            v-for="s in there"
            :key="s.piece.id"
          >
            <button
              type="button"
              class="pick"
              @click="edit.choose(`piece:${s.piece.id}`)"
            >
              {{ s.piece.name }}
            </button>
          </li>
          <li v-if="chairs.length > 0">
            <details>
              <summary>Losse eetstoelen ({{ chairs.length }})</summary>
              <button
                v-for="s in chairs"
                :key="s.piece.id"
                type="button"
                class="pick"
                @click="edit.choose(`piece:${s.piece.id}`)"
              >
                {{ s.piece.name }}
              </button>
            </details>
          </li>
        </ul>
        <template v-if="gone.length > 0">
          <h3>Weggehaald</h3>
          <ul>
            <li
              v-for="s in gone"
              :key="s.piece.id"
            >
              <span>{{ s.piece.name }}</span>
              <button
                type="button"
                :aria-label="`${s.piece.name} terugzetten`"
                @click="furniture.present(s.piece.id, true)"
              >
                Terugzetten
              </button>
            </li>
          </ul>
        </template>
        <template v-if="furniture.changed.value">
          <div class="actions">
            <button
              type="button"
              @click="furniture.clear()"
            >
              Proef wissen
            </button>
          </div>
          <p class="note">
            Licht en schaduw van verplaatste meubels zijn een benadering. Blijft het zo staan, zeg het dan tegen Claude: die rekent het licht precies uit.
          </p>
        </template>
      </template>
    </template>
  </div>
</template>

<style scoped>
.furniture {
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
  padding: 0 0 0 8px;
  font-size: 0.875rem;
}

li:has(.pick) {
  padding: 0;
}

.ideas li {
  padding-block: 6px;
}

small {
  display: block;
  color: var(--color-text-muted);
}

details {
  width: 100%;
}

summary {
  min-height: var(--target-min);
  padding: 0 8px;
  line-height: var(--target-min);
  cursor: pointer;
}

button {
  flex: none;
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

button[aria-pressed='true'] {
  border-color: var(--color-inverse-bg);
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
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

.which {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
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
