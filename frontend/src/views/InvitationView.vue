<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

import { acceptInvitation } from '@/api/users'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Invitation of a member (ADR 0026): choose a password with the one-time link. Afterwards the member signs in
 * and sets up two-step verification first. E-mail and token come in the fragment (#email=…&token=…), which the browser
 * never sends to a server, so they stay out of access logs; they leave the address bar at once (history, screenshots).
 */
const route = useRoute()
const { busy, error, fieldError, run } = useSubmit()
const fromLink = new URLSearchParams(route.hash.replace(/^#/, ''))
const email = ref(fromLink.get('email') ?? '')
const token = fromLink.get('token') ?? ''
const password = ref('')
const confirmation = ref('')
const done = ref(false)

onMounted(() => {
  window.history.replaceState(window.history.state, '', route.path)
})

async function submit(): Promise<void> {
  const ok = await run(() =>
    acceptInvitation({ email: email.value, token, password: password.value, password_confirmation: confirmation.value }),
  )
  password.value = ''
  confirmation.value = ''
  if (ok) done.value = true
}
</script>

<template>
  <div class="login">
    <div
      v-if="done"
      class="card form"
      role="status"
    >
      <h1>Wachtwoord ingesteld</h1>
      <p>Log nu in. Daarna stel je tweestapsverificatie in met een authenticator-app; dat is verplicht.</p>
      <RouterLink
        :to="{ name: 'login' }"
        class="btn btn-primary"
      >
        Naar inloggen
      </RouterLink>
    </div>
    <p
      v-else-if="token === ''"
      class="card form-error"
      role="alert"
    >
      Deze link is onvolledig. Vraag een nieuwe uitnodiging aan.
    </p>
    <form
      v-else
      class="card form"
      novalidate
      @submit.prevent="submit"
    >
      <h1>Welkom</h1>
      <p class="hint">
        Kies een wachtwoord voor {{ email }} (minstens 12 tekens).
      </p>
      <label for="new-password">Wachtwoord</label>
      <input
        id="new-password"
        v-model="password"
        class="input"
        type="password"
        autocomplete="new-password"
        required
        :aria-invalid="fieldError('password') ? 'true' : undefined"
        :aria-describedby="fieldError('password') ? 'new-password-error' : undefined"
      >
      <p
        v-if="fieldError('password')"
        id="new-password-error"
        class="field-error"
      >
        {{ fieldError('password') }}
      </p>
      <label for="new-password-confirmation">Wachtwoord herhalen</label>
      <input
        id="new-password-confirmation"
        v-model="confirmation"
        class="input"
        type="password"
        autocomplete="new-password"
        required
      >
      <p
        v-if="error && !fieldError('password')"
        class="form-error"
        role="alert"
      >
        {{ fieldError('token') ?? error }}
      </p>
      <button
        class="btn btn-primary"
        type="submit"
        :disabled="busy || password === '' || confirmation === ''"
      >
        Wachtwoord instellen
      </button>
    </form>
  </div>
</template>

<style scoped>
.login {
  display: flex;
  justify-content: center;
  padding: 72px 0;
}

.login .card {
  width: 100%;
  max-width: 400px;
  padding: 32px;
}

h1 {
  margin-bottom: 16px;
}

.btn-primary {
  margin-top: 16px;
}
</style>
