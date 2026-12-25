<script setup lang="ts">
import type { Appliance } from '@/api/recipes'

/**
 * A small flat drawing per cooking device (ADR 0054), used on the appliance tiles. Decorative: the tile has the name.
 */
defineProps<{ appliance: Appliance }>()
</script>

<template>
  <svg
    viewBox="0 0 300 150"
    class="art"
    data-layout-ignore
    preserveAspectRatio="xMidYMid slice"
    aria-hidden="true"
  >
    <rect
      width="300"
      height="150"
      fill="#fff7ed"
    />
    <template v-if="appliance === 'kamado'">
      <path
        d="M118 30c-8-10 8-14 0-26M150 28c-8-10 8-14 0-26M182 30c-8-10 8-14 0-26"
        fill="none"
        stroke="#a8a29e"
        stroke-width="3"
        stroke-linecap="round"
      />
      <path
        d="M120 128l-14 16M180 128l14 16"
        stroke="#57534e"
        stroke-width="5"
        stroke-linecap="round"
      />
      <path
        d="M95 66c0-24 25-34 55-34s55 10 55 34c0 40-25 66-55 66S95 106 95 66z"
        fill="#9a3412"
      />
      <path
        d="M95 66h110"
        stroke="#292524"
        stroke-width="5"
      />
      <rect
        x="141"
        y="22"
        width="18"
        height="12"
        rx="3"
        fill="#292524"
      />
      <circle
        cx="150"
        cy="82"
        r="20"
        fill="#fff7ed"
      />
      <path
        d="M150 82l9-11"
        stroke="#b91c1c"
        stroke-width="3"
        stroke-linecap="round"
      />
    </template>
    <template v-else-if="appliance === 'instant_pot_pro'">
      <rect
        x="82"
        y="40"
        width="136"
        height="14"
        rx="7"
        fill="#57534e"
      />
      <rect
        x="92"
        y="54"
        width="116"
        height="78"
        rx="10"
        fill="#d6d3d1"
      />
      <rect
        x="108"
        y="70"
        width="84"
        height="30"
        rx="6"
        fill="#292524"
      />
      <text
        x="150"
        y="92"
        font-size="18"
        font-weight="700"
        text-anchor="middle"
        fill="#fdba74"
      >10:00</text>
      <circle
        cx="124"
        cy="116"
        r="6"
        fill="#c2410c"
      />
      <circle
        cx="176"
        cy="116"
        r="6"
        fill="#78716c"
      />
    </template>
    <template v-else-if="appliance === 'le_creuset'">
      <path
        d="M82 70h136v42a20 20 0 01-20 20H102a20 20 0 01-20-20z"
        fill="#ea580c"
      />
      <path
        d="M76 58a74 16 0 01148 0v14H76z"
        fill="#c2410c"
      />
      <circle
        cx="150"
        cy="38"
        r="9"
        fill="#292524"
      />
      <rect
        x="62"
        y="82"
        width="22"
        height="9"
        rx="4"
        fill="#292524"
      />
      <rect
        x="216"
        y="82"
        width="22"
        height="9"
        rx="4"
        fill="#292524"
      />
    </template>
    <template v-else-if="appliance === 'stainless_pan'">
      <path
        d="M128 56c-6-10 6-14 0-24M156 54c-6-10 6-14 0-24"
        fill="none"
        stroke="#a8a29e"
        stroke-width="3"
        stroke-linecap="round"
      />
      <path
        d="M70 74h160l-12 38H82z"
        fill="#a8a29e"
      />
      <ellipse
        cx="150"
        cy="74"
        rx="80"
        ry="12"
        fill="#d6d3d1"
      />
      <path
        d="M230 78h58"
        stroke="#57534e"
        stroke-width="8"
        stroke-linecap="round"
      />
      <rect
        x="60"
        y="116"
        width="180"
        height="16"
        rx="4"
        fill="#292524"
      />
      <ellipse
        cx="150"
        cy="124"
        rx="56"
        ry="4"
        fill="#ea580c"
      />
    </template>
    <template v-else>
      <path
        d="M80 74h140a70 50 0 01-140 0z"
        fill="#e7e5e4"
      />
      <ellipse
        cx="150"
        cy="74"
        rx="70"
        ry="10"
        fill="#4d7c0f"
      />
      <circle
        cx="130"
        cy="73"
        r="3"
        fill="#a3e635"
      />
      <circle
        cx="160"
        cy="76"
        r="3"
        fill="#dc2626"
      />
      <path
        d="M200 40l50 30"
        stroke="#78716c"
        stroke-width="6"
        stroke-linecap="round"
      />
    </template>
  </svg>
</template>

<style scoped>
.art {
  display: block;
  width: 100%;
  height: 100%;
  border-radius: 10px;
}
</style>
