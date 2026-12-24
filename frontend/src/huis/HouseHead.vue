<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'

import type { HouseContext } from './context'
import LightWork from './LightWork.vue'
import type { LightNote } from './model/lightWork'
import { degrees, watts } from './model/live'
import type { OverviewLine } from './model/overview'
import WeatherIcon from './panels/WeatherIcon.vue'
import type { Panels } from './usePanels'

/** The bar over the top of the picture: where one is, whether it is live, the line of the overview, and the buttons of the panels. */
const props = defineProps<{
  title: string
  example?: boolean
  context: HouseContext | null
  connection: { live: boolean; text: string } | null
  line: OverviewLine | null
  light: LightNote | null
  panels: Panels
  isOpen: (id: string) => boolean
}>()

const head = useTemplateRef<HTMLElement>('head')
const weather = computed(() => props.context?.data.weather.value ?? null)
const use = computed(() => props.context?.data.energy.value.use ?? null)
const persons = computed(() => (props.context?.data.persons.value ?? []).filter((p) => p.home !== null).map((p) => `${p.name} ${p.home === true ? 'thuis' : 'weg'}`).join(', '))

defineExpose({
  root: head,
  /** What no name in the picture may hang behind. */
  covers: (): Element[] => [...(head.value?.querySelectorAll('h1, p, .tools, .overview, summary, .box') ?? [])],
})
</script>

<template>
  <header
    ref="head"
    class="head"
  >
    <div class="title">
      <h1>{{ title }}</h1>
      <p v-if="example">
        Verzonnen voorbeeldhuis
      </p>
      <p
        v-if="connection !== null"
        class="state"
        :class="{ live: connection.live }"
        role="status"
      >
        {{ connection.text }}<template v-if="connection.live && persons !== ''">
          · {{ persons }}
        </template>
      </p>
      <button
        v-if="line !== null"
        type="button"
        class="overview"
        :class="line.tone"
        :aria-expanded="isOpen('overview')"
        @click="panels.toggle('overview')"
      >
        <span>{{ line.text }}</span>
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="16"
          height="16"
          fill="none"
          stroke="currentColor"
          stroke-width="2.4"
          stroke-linecap="round"
          stroke-linejoin="round"
        ><path d="M9 6l6 6-6 6" /></svg>
      </button>
      <LightWork
        v-if="light !== null"
        class="light"
        :note="light"
        @show="context?.light.show()"
      />
    </div>
    <slot />
    <div
      v-if="context !== null"
      class="tools"
    >
      <button
        v-if="!isOpen('weather')"
        type="button"
        class="glass chip"
        :aria-label="weather?.temperature == null ? 'Weer openen' : `Weer openen, ${degrees(weather.temperature)}`"
        @click="panels.show('weather')"
      >
        <WeatherIcon :icon="weather?.icon ?? 'unknown'" />{{ weather?.temperature == null ? '–' : degrees(weather.temperature) }}
      </button>
      <button
        v-if="!isOpen('energy')"
        type="button"
        class="glass chip"
        :aria-label="use === null ? 'Energie openen' : `Energie openen, ${watts(use)}`"
        @click="panels.show('energy')"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="18"
          height="18"
          fill="#c98500"
        ><path d="M13 2L5 14h6l-1 8 9-13h-6z" /></svg>{{ use === null ? '–' : watts(use) }}
      </button>
      <button
        type="button"
        class="glass chip"
        aria-label="Apparaten"
        :aria-pressed="isOpen('list')"
        @click="panels.toggle('list')"
      >
        <svg
          aria-hidden="true"
          viewBox="0 0 24 24"
          width="18"
          height="18"
          fill="none"
          stroke="currentColor"
          stroke-width="2.2"
          stroke-linecap="round"
        ><path d="M10.5 17a6.5 6.5 0 1 0 0-13 6.5 6.5 0 0 0 0 13zM15.5 15.5L20 20" /></svg><span class="wide">Apparaten</span>
      </button>
    </div>
  </header>
</template>

<style scoped src="./chips.css"></style>
<style scoped>
.head {
  position: absolute;
  isolation: isolate;
  inset: 0 0 auto;
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 16px;
  padding: max(16px, env(safe-area-inset-top)) max(24px, env(safe-area-inset-right)) 0 max(24px, env(safe-area-inset-left));
  pointer-events: none;
}

h1,
p {
  margin: 0;
}

h1 {
  font-size: 1.5rem;
  line-height: 1.25;
}

.head::before {
  position: absolute;
  z-index: -1;
  inset: 0 0 -40px;
  background: linear-gradient(var(--haze) 55%, transparent);
  opacity: 0.88;
  content: '';
}

/* One more line to read. */
.head:has(.light)::before {
  background: linear-gradient(var(--haze) 72%, transparent);
}

.head > * {
  pointer-events: auto;
}

.title {
  min-width: 0;
}

.state {
  max-width: 46ch;
  font-size: 0.875rem;
}

.state.live::before {
  display: inline-block;
  width: 8px;
  height: 8px;
  margin-right: 7px;
  border-radius: 50%;
  background: #2f9e55;
  content: '';
}

.overview {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.9375rem;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
}

.overview svg {
  flex: none;
}

.overview.warning::before,
.overview.calm::before {
  display: grid;
  flex: none;
  place-items: center;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  font-size: 0.8125rem;
  font-weight: 700;
}

.overview.warning::before {
  background: #d58a1e;
  color: #1f1a14;
  content: '!' / '';
}

.overview.calm::before {
  background: #23713d;
  color: #fff;
  content: '✓' / '';
}

.tools {
  display: flex;
  flex: none;
  gap: 8px;
}

@media (width < 700px), (orientation: portrait) {
  .head {
    padding-inline: 16px;
  }
}

@media (width < 560px) {
  .wide {
    display: none;
  }

  .head {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0 8px;
  }

  .title {
    display: contents;
  }

  .title p,
  .light,
  .overview {
    grid-column: 1 / -1;
  }

  .overview {
    justify-self: start;
  }

  .tools {
    grid-area: 1 / 2;
  }

  .head h1 {
    overflow-wrap: anywhere;
    font-size: 1.25rem;
    hyphens: auto;
  }

  .tools {
    gap: 6px;
  }
}

@media (width < 400px) {
  .head h1 {
    font-size: 1rem;
  }

  .tools {
    gap: 4px;
  }
}
</style>
