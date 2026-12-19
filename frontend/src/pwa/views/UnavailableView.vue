<script setup lang="ts">
import { computed } from 'vue'

import { session } from '@/session'

import { pwaConfig } from '../state'

/** Shown instead of the app when it cannot be used: builder account, 2FA missing, or the module is off. */
const reason = computed(() => {
  const user = session.user
  if (user?.role === 'builder') return 'Dit account werkt via Claude en heeft geen app.'
  if (user !== null && !user.two_factor_enabled) return 'Stel eerst tweestapsverificatie in op een computer. Daarna werkt de app.'
  if (pwaConfig.loaded && !pwaConfig.enabled) return 'De app staat uit of is niet beschikbaar voor jouw account.'
  return 'De app is nu niet beschikbaar.'
})
</script>

<template>
  <main class="page bare">
    <h1>Niet beschikbaar</h1>
    <p>{{ reason }}</p>
  </main>
</template>
