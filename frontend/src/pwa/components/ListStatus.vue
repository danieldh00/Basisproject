<script setup lang="ts">
import { refusedLine, statusLine } from '../lists/store'

/**
 * The one status line of the lists: only offline, or a failed sync with changes waiting. Never "Synchroniseren…".
 * And for a moment a line when the server refused a change.
 */
</script>

<template>
  <p
    v-if="statusLine"
    class="notice"
    role="status"
  >
    {{ statusLine }}
  </p>
  <p
    v-if="refusedLine"
    class="notice"
    role="status"
  >
    {{ refusedLine }}
  </p>
</template>
