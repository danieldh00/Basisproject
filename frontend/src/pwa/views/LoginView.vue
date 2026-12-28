<script setup lang="ts">
import { nextTick, ref, useTemplateRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { completeTwoFactorChallenge, login } from '@/api/auth'
import { useSubmit } from '@/composables/useSubmit'
import { refreshSession } from '@/session'

import { clientFor } from '../client'
import { resetConfig } from '../state'
import { claimCachedData, clearCachedAnswers } from '../updates'

/** Sign-in in the app: e-mail and password, then the authenticator code. Same server session as the desktop app. */
const route = useRoute()
const router = useRouter()
const { busy, error, run } = useSubmit()
const client = clientFor(null)

const step = ref<'password' | 'code'>('password')
const email = ref('')
const password = ref('')
const remember = ref(true)
const code = ref('')
const codeInput = useTemplateRef<HTMLInputElement>('codeInput')

async function finish(): Promise<void> {
  const ok = await run(async () => {
    const user = await refreshSession(client)
    if (user !== null) await claimCachedData(user.id)
  })
  if (!ok) return
  resetConfig()
  const target = typeof route.query.terug === 'string' && route.query.terug.startsWith('/') && !route.query.terug.startsWith('//') ? route.query.terug : '/'
  await router.replace(target)
}

async function submitPassword(): Promise<void> {
  const result = { needsCode: false }
  // Another person may have used this device before: their cached answers go first. The lists wait until it is known who
  // signs in, because changes that were not sent yet exist only here.
  await clearCachedAnswers()
  const ok = await run(async () => {
    result.needsCode = (await login(email.value, password.value, remember.value, client)).two_factor
  })
  password.value = ''
  if (!ok) return
  if (result.needsCode) {
    step.value = 'code'
    await nextTick()
    codeInput.value?.focus()
  } else {
    await finish()
  }
}

async function submitCode(): Promise<void> {
  const value = code.value.replace(/\s/g, '')
  const ok = await run(() => completeTwoFactorChallenge({ code: value }, client))
  code.value = ''
  if (ok) await finish()
}
</script>

<template>
  <main class="page bare">
    <img
      src="/icon.svg"
      alt=""
      width="56"
      height="56"
      class="logo"
    >
    <form
      v-if="step === 'password'"
      class="form"
      novalidate
      @submit.prevent="submitPassword"
    >
      <h1>Inloggen</h1>
      <div>
        <label for="email">E-mailadres</label>
        <input
          id="email"
          v-model="email"
          class="input"
          type="email"
          autocomplete="username"
          inputmode="email"
          autocapitalize="none"
          required
        >
      </div>
      <div>
        <label for="password">Wachtwoord</label>
        <input
          id="password"
          v-model="password"
          class="input"
          type="password"
          autocomplete="current-password"
          required
        >
      </div>
      <label class="check">
        <input
          v-model="remember"
          type="checkbox"
        >
        Ingelogd blijven
      </label>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <button
        class="btn primary"
        type="submit"
        :disabled="busy"
      >
        Inloggen
      </button>
    </form>
    <form
      v-else
      class="form"
      novalidate
      @submit.prevent="submitCode"
    >
      <h1>Code uit je app</h1>
      <div>
        <label for="code">Zescijferige code</label>
        <input
          id="code"
          ref="codeInput"
          v-model="code"
          class="input"
          inputmode="numeric"
          autocomplete="one-time-code"
          maxlength="8"
          required
        >
      </div>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <button
        class="btn primary"
        type="submit"
        :disabled="busy"
      >
        Bevestigen
      </button>
    </form>
  </main>
</template>

<style scoped>
.logo {
  align-self: center;
  border-radius: var(--radius-sm);
}

.check {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: var(--target-min);
  font-weight: 400;
}

.check input {
  width: 24px;
  height: 24px;
}
</style>
