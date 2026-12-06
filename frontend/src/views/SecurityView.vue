<script setup lang="ts">
import { computed } from 'vue'

import PasswordChange from '@/components/security/PasswordChange.vue'
import TwoFactorSetup from '@/components/security/TwoFactorSetup.vue'
import { refreshSession, session } from '@/session'

/** Account security: mandatory two-factor authentication and password change. */
const twoFactorEnabled = computed(() => session.user?.two_factor_enabled === true)
</script>

<template>
  <h1>Beveiliging</h1>
  <div class="sections">
    <TwoFactorSetup
      :enabled="twoFactorEnabled"
      @changed="refreshSession()"
    />
    <PasswordChange v-if="twoFactorEnabled" />
  </div>
</template>

<style scoped>
.sections {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr));
  gap: 20px;
  align-items: start;
}
</style>
