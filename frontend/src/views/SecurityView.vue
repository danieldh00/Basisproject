<script setup lang="ts">
import { computed } from 'vue'

import AccessCheck from '@/components/security/AccessCheck.vue'
import NotificationSettings from '@/components/security/NotificationSettings.vue'
import OtherSessions from '@/components/security/OtherSessions.vue'
import PasswordChange from '@/components/security/PasswordChange.vue'
import TwoFactorSetup from '@/components/security/TwoFactorSetup.vue'
import { useSubmit } from '@/composables/useSubmit'
import { refreshSession, session } from '@/session'

/**
 * Account security: mandatory two-factor authentication, password change, signing out elsewhere and (owner) the Access
 * switch.
 */
const twoFactorEnabled = computed(() => session.user?.two_factor_enabled === true)
const isOwner = computed(() => session.user?.role === 'owner')
const { error, run } = useSubmit()

/** After a 2FA change the session must reflect it, otherwise the guard keeps the owner here. */
async function onChanged(): Promise<void> {
  await run(async () => {
    await refreshSession()
  })
}
</script>

<template>
  <h1>Beveiliging</h1>
  <p
    v-if="error"
    class="form-error"
    role="alert"
  >
    {{ error }} Herlaad de pagina om het opnieuw te proberen.
  </p>
  <div class="sections">
    <TwoFactorSetup
      :enabled="twoFactorEnabled"
      @changed="onChanged"
    />
    <PasswordChange v-if="twoFactorEnabled" />
    <NotificationSettings v-if="twoFactorEnabled" />
    <OtherSessions v-if="twoFactorEnabled" />
    <AccessCheck v-if="twoFactorEnabled && isOwner" />
  </div>
</template>

<style scoped>
.sections {
  columns: 380px 2;
  column-gap: 20px;
}

/* Cards of unequal height fill the columns, instead of leaving a hole beside the tallest. */
.sections > * {
  margin-bottom: 20px;
  break-inside: avoid;
}
</style>
