<script setup lang="ts">
import { onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchStatus, type ApiStatus } from '@/api/status'

const apiStatus = ref<ApiStatus | null>(null)
const error = ref<string | null>(null)

onMounted(async () => {
  try {
    apiStatus.value = await fetchStatus()
  } catch (e) {
    error.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
})
</script>

<template>
  <h1>Dashboard</h1>
  <p v-if="apiStatus">
    API bereikbaar, versie {{ apiStatus.version }}.
  </p>
  <p
    v-else-if="error"
    role="alert"
  >
    API niet bereikbaar: {{ error }}
  </p>
  <p v-else>
    API controleren…
  </p>
</template>
