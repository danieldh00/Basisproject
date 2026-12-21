<script setup lang="ts">
import { statusLine } from '../lists/store'

/** The one status line of the lists: only offline, or a failed sync with changes waiting. Never "Synchroniseren…". */
</script>

<template>
  <p
    v-if="statusLine"
    class="notice"
    role="status"
  >
    {{ statusLine }}
  </p>
</template>
