<script setup lang="ts">
import type { WeatherIcon } from '../model/weather'

/** Small weather drawings; the text next to it always says the same in words. */
withDefaults(defineProps<{ icon: WeatherIcon; size?: number }>(), { size: 24 })
const cloudy: WeatherIcon[] = ['partly', 'cloud', 'fog', 'rain', 'storm', 'snow']
</script>

<template>
  <svg
    aria-hidden="true"
    data-layout-ignore
    viewBox="0 0 48 48"
    :width="size"
    :height="size"
    fill="none"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <g v-if="icon === 'sun'">
      <circle
        cx="24"
        cy="24"
        r="9"
        fill="#f0a526"
      />
      <path
        d="M24 6v5M24 37v5M6 24h5M37 24h5M11.3 11.3l3.5 3.5M33.2 33.2l3.5 3.5M36.7 11.3l-3.5 3.5M14.8 33.2l-3.5 3.5"
        stroke="#f0a526"
        stroke-width="3"
      />
    </g>
    <path
      v-else-if="icon === 'moon'"
      d="M36 28.5A14.5 14.5 0 0 1 19.5 12 14.5 14.5 0 1 0 36 28.5z"
      fill="#8794b0"
    />
    <circle
      v-if="icon === 'partly'"
      cx="31"
      cy="17"
      r="9"
      fill="#f0a526"
    />
    <path
      v-if="cloudy.includes(icon)"
      :d="icon === 'partly' ? 'M14 38a8 8 0 0 1-.6-16 11 11 0 0 1 20.8 2.2A7 7 0 0 1 34 38z' : 'M14 31a8 8 0 0 1-.6-16 11 11 0 0 1 20.8 2.2A7 7 0 0 1 34 31z'"
      :fill="icon === 'partly' ? '#fff' : '#a9b2ba'"
      :stroke="icon === 'partly' ? '#a9b2ba' : 'none'"
      stroke-width="1.5"
    />
    <path
      v-if="icon === 'rain'"
      d="M16 36l-2 5M25 36l-2 5M34 36l-2 5"
      stroke="#3d86d8"
      stroke-width="3"
    />
    <path
      v-if="icon === 'fog'"
      d="M12 36h24M16 42h16"
      stroke="#a9b2ba"
      stroke-width="3"
    />
    <path
      v-if="icon === 'storm'"
      d="M25 30l-5 7h6l-4 7"
      stroke="#e09a12"
      stroke-width="3"
    />
    <path
      v-if="icon === 'snow'"
      d="M16 37v.1M24 41v.1M32 37v.1M20 44v.1M28 36v.1"
      stroke="#6fa3cf"
      stroke-width="4"
    />
    <path
      v-if="icon === 'wind'"
      d="M8 18h20a5 5 0 1 0-5-5M8 26h27a5 5 0 1 1-5 5M8 34h13"
      stroke="#7f8b95"
      stroke-width="3"
    />
    <path
      v-if="icon === 'unknown'"
      d="M18 19a6 6 0 1 1 8.5 5.5c-1.8.9-2.5 2-2.5 4M24 34v.1"
      stroke="#7f8b95"
      stroke-width="3"
    />
  </svg>
</template>
