<script setup lang="ts">
import { computed, useTemplateRef } from 'vue'

import type { HouseContext } from './context'
import { degrees, watts } from './model/live'
import type { Fact } from './model/summary'
import WeatherIcon from './panels/WeatherIcon.vue'
import type { Panels } from './usePanels'

/** The bar over the top of the picture: where one is, whether it is live, what stands out, and the buttons of the panels. */
const props = defineProps<{
  title: string
  example?: boolean
  context: HouseContext | null
  connection: { live: boolean; text: string } | null
  facts: Fact[]
  panels: Panels
  isOpen: (id: string) => boolean
}>()
const emit = defineEmits<{ fact: [id: string] }>()

const head = useTemplateRef<HTMLElement>('head')
const weather = computed(() => props.context?.data.weather.value ?? null)
const use = computed(() => props.context?.data.energy.value.use ?? null)
const persons = computed(() => (props.context?.data.persons.value ?? []).filter((p) => p.home !== null).map((p) => `${p.name} ${p.home === true ? 'thuis' : 'weg'}`).join(', '))

defineExpose({
  root: head,
  /** What no name in the picture may hang behind. */
  covers: (): Element[] => [...(head.value?.querySelectorAll('h1, p, .tools, .facts button') ?? [])],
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
      <div
        v-if="facts.length > 0"
        class="facts"
        role="group"
        aria-label="Nu in huis"
        data-layout-scroll-x
      >
        <button
          v-for="f in facts"
          :key="f.id"
          type="button"
          :class="{ warning: f.warning }"
          @click="emit('fact', f.id)"
        >
          {{ f.text }}
        </button>
      </div>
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

.facts {
  display: flex;
  gap: 18px;
  overflow-x: auto;
  padding-right: 16px;
  mask-image: linear-gradient(to right, #000 calc(100% - 16px), transparent);
  scrollbar-width: none;
}

.facts button {
  flex: none;
  min-height: var(--target-min);
  padding: 0;
  border: 0;
  background: none;
  color: var(--color-text);
  font: inherit;
  font-size: 0.875rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.facts .warning::before {
  display: inline-grid;
  place-items: center;
  width: 18px;
  height: 18px;
  margin-right: 7px;
  border-radius: 50%;
  background: #d58a1e;
  color: #1f1a14;
  font-size: 0.75rem;
  font-weight: 700;
  content: '!' / '';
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
  /* A second line rather than something that is on but out of sight. */
  .facts {
    grid-column: 1 / -1;
    flex-wrap: wrap;
    gap: 0 18px;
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
