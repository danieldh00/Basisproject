<script setup lang="ts">
import { computed, ref, useTemplateRef } from 'vue'

import type { HouseContext } from './context'
import { filterNames, type Filter } from './model/devices'
import type { HouseModel } from './model/schema'
import DaySlider from './panels/DaySlider.vue'
import { hasSheet, type Panels, type Screen } from './usePanels'
import type { Visit } from './useVisit'

/** The bar under the picture: what to show, the moment of the day and the levels. */
const props = defineProps<{
  model: HouseModel
  context: HouseContext | null
  screen: Screen
  panels: Panels
  visit: Visit
  /** The edit mode is on. */
  editing: boolean
  side: 'back' | 'front'
  note: string | null
}>()
const energy = defineModel<boolean>('energy', { required: true })
const filter = defineModel<Filter | null>('filter', { required: true })

const foot = useTemplateRef<HTMLDivElement>('foot')
const level = computed(() => props.visit.view.value.level)
const cut = computed(() => props.visit.view.value.cut ?? null)
const sheet = computed(() => hasSheet(props.screen))
const moment = computed(() => props.context?.data.moment ?? null)
/** On a phone the time slider waits behind a button. */
const timing = ref(false)
const sliding = computed(() => moment.value !== null && !props.editing && (!sheet.value || ((props.screen === 'tall' || timing.value || !moment.value.live.value) && props.panels.open.value.length === 0)))
/** Closing the slider on a phone goes back to the present, so an old moment never stays unnoticed. */
function toggleTime(): void {
  timing.value = !sliding.value
  if (!timing.value) moment.value?.back()
}

defineExpose({ root: foot })
</script>

<template>
  <div
    ref="foot"
    class="foot"
  >
    <div
      v-show="!sheet || panels.open.value.length === 0"
      class="extra"
      :class="{ only: sliding && screen === 'phone' }"
    >
      <button
        v-if="context?.file.energy !== undefined"
        type="button"
        class="glass chip"
        :aria-pressed="energy"
        @click="energy = !energy"
      >
        <span class="long">Stroom volgen</span><span class="short">Stroom</span>
      </button>
      <button
        v-if="moment !== null && screen === 'phone'"
        type="button"
        class="glass chip clock"
        :aria-pressed="sliding"
        @click="toggleTime"
      >
        Tijd
      </button>
      <button
        v-if="filter !== null"
        type="button"
        class="glass chip"
        @click="filter = null"
      >
        Alleen {{ filterNames[filter].toLowerCase() }}<span aria-hidden="true">×</span><span class="visually-hidden">, filter weghalen</span>
      </button>
      <button
        v-if="level === null && cut === null"
        type="button"
        class="glass chip"
        @click="visit.turnRound"
      >
        {{ side === 'back' ? 'Voorkant' : 'Achterkant' }}
      </button>
      <button
        v-if="cut !== null"
        type="button"
        class="glass chip"
        @click="visit.otherSide"
      >
        Andere kant
      </button>
      <button
        v-if="!editing"
        type="button"
        class="glass chip"
        :aria-pressed="cut !== null"
        @click="visit.toggleCut"
      >
        Doorsnede
      </button>
      <button
        v-if="context !== null || model.estimates.length > 0"
        type="button"
        class="glass chip"
        :aria-pressed="visit.isOpen('info')"
        @click="panels.toggle('info')"
      >
        Uitleg
      </button>
      <button
        v-if="context !== null && !editing && (screen !== 'phone' || level !== null)"
        type="button"
        class="glass chip"
        @click="visit.startEditing"
      >
        Indelen
      </button>
    </div>

    <DaySlider
      v-if="moment !== null && sliding"
      class="glass time"
      :moment="moment"
      :place="model.outside.location"
      :note="note"
    />

    <nav
      class="glass levels"
      aria-label="Verdieping"
    >
      <button
        type="button"
        :aria-current="level === null && cut === null ? 'true' : undefined"
        @click="visit.goTo(null)"
      >
        Buiten
      </button>
      <button
        v-for="(l, i) in model.levels"
        :key="l.id"
        type="button"
        :aria-label="l.name"
        :aria-current="level === i ? 'true' : undefined"
        @click="visit.goTo(i)"
      >
        <span class="long">{{ l.name }}</span>
        <span class="short">{{ l.short ?? l.name }}</span>
      </button>
    </nav>
  </div>
</template>

<style scoped src="./chips.css"></style>
<style scoped>
.foot {
  position: absolute;
  z-index: 2;
  inset: auto 0 0;
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 12px;
  padding: 0 max(24px, env(safe-area-inset-right)) max(20px, env(safe-area-inset-bottom)) max(24px, env(safe-area-inset-left));
  pointer-events: none;
}

.foot > * {
  pointer-events: auto;
}

.time {
  flex: 0 100 430px;
  min-width: 320px;
  order: 1;
}

.levels {
  display: flex;
  order: 2;
  gap: 2px;
  padding: 4px;
  border-radius: 28px;
}

.levels button {
  min-height: var(--target-min);
  padding: 0 16px;
  border: 0;
  background: none;
  border-radius: var(--radius-pill);
  color: var(--color-text);
  font: inherit;
  font-size: 0.9375rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.levels button[aria-current] {
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
}

.short {
  display: none;
}

.extra {
  flex: 1 1 auto;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.extra.only > :not(.clock) {
  display: none;
}

@media (width < 1500px) {
  .levels .long {
    display: none;
  }

  .levels .short {
    display: inline;
  }
}

/* One row of buttons beside the time slider. */
@media (700px <= width < 1500px) {
  .extra .long {
    display: none;
  }

  .extra .short {
    display: inline;
  }

  .extra .chip {
    padding: 0 13px;
  }

  .time {
    flex-basis: 320px;
  }
}

/* A phone on its side: still one row. */
@media (width >= 700px) and (height < 500px) {
  .extra {
    gap: 6px;
  }

  .extra .chip,
  .levels button {
    padding: 0 9px;
    font-size: 0.875rem;
  }
}

@media (width < 700px), (orientation: portrait) {
  .foot {
    flex-direction: column;
    align-items: stretch;
    padding-inline: max(12px, env(safe-area-inset-left));
  }

  .time {
    flex: none;
    min-width: 0;
    width: 100%;
    max-width: 520px;
    margin-inline: auto;
  }

  .extra {
    justify-content: center;
  }

  .levels {
    width: 100%;
    max-width: 520px;
    margin-inline: auto;
  }

  .levels button {
    flex: 1;
    padding: 0 6px;
  }
}

@media (width < 400px) {
  .extra {
    gap: 6px;
  }
}

@media (width < 560px) {
  .levels button {
    font-size: 0.8125rem;
  }

  .long {
    display: none;
  }

  .short {
    display: inline;
  }
}
</style>
