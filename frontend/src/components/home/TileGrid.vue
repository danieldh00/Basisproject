<script setup lang="ts">
import { computed } from 'vue'

import HomeTile from './HomeTile.vue'
import { fillRows, type Tile } from './tiles'

/** The buttons of a start screen, on the dashboard and in the phone app. */
const props = defineProps<{ tiles: readonly Tile[] }>()
const filled = computed(() => fillRows(props.tiles))
</script>

<template>
  <nav aria-label="Onderdelen">
    <ul class="tiles">
      <li
        v-for="tile in filled"
        :key="tile.key"
        :class="tile.size"
      >
        <HomeTile :tile="tile" />
      </li>
    </ul>
  </nav>
</template>

<style scoped>
/* Tiles of three sizes; without the kitchen part the smaller ones move up (dense). */
.tiles {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  grid-auto-flow: dense;
  grid-auto-rows: minmax(128px, auto);
  gap: 12px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.large,
.tiles:not(:has(.large)) > :last-child:nth-child(odd),
.tiles:has(.large) > :last-child:nth-child(even) {
  grid-column: span 2;
}

@media (width >= 720px) {
  .tiles {
    grid-auto-rows: minmax(168px, auto);
    gap: 18px;
  }
}

@media (width >= 1100px) {
  .tiles {
    grid-template-columns: repeat(4, minmax(0, 1fr));
  }

  .tiles > .large {
    grid-row: span 2;
  }

  .tiles > li:not(.large) {
    grid-column: span 1;
  }

  .tiles > li.wide {
    grid-column: span 2;
  }
}
</style>
