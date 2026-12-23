<script setup lang="ts">
import { roomSize } from './model/rooms'
import type { HouseModel, Room } from './model/schema'

/** The house without 3D, for a browser that cannot show it. */
defineProps<{ model: HouseModel }>()

const metres = new Intl.NumberFormat('nl-NL', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const area = (room: Room): string => `${metres.format(roomSize(room).area)} m²`
</script>

<template>
  <section class="card list">
    <h1>{{ model.name }}</h1>
    <p>Dit toestel kan het 3D-huis niet tonen. Hieronder staan de kamers per verdieping.</p>
    <slot />
    <template
      v-for="level in model.levels"
      :key="level.id"
    >
      <h2>{{ level.name }}</h2>
      <ul>
        <li
          v-for="room in level.rooms"
          :key="room.id"
        >
          <span>{{ room.name }}</span>
          <span>{{ area(room) }}{{ room.estimated ? ' (geschat)' : '' }}</span>
        </li>
      </ul>
    </template>
  </section>
</template>

<style scoped>
.list {
  justify-self: center;
  width: 100%;
  /* The hourly forecast scrolls inside the card; without this it made the page wider than a phone in the morning. */
  min-width: 0;
  max-width: 560px;
}

h2 {
  margin: 20px 0 4px;
  font-size: 1.0625rem;
}

ul {
  margin: 0;
  padding: 0;
  list-style: none;
}

li {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 8px 0;
  border-bottom: 1px solid var(--color-border);
}
</style>
