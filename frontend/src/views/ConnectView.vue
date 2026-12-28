<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPendingAuthorization, type PendingAuthorization } from '@/api/oauth'
import { isRecipes, session } from '@/session'

/**
 * Consent screen of the MCP connector (ADR 0019): Claude asks for access, the owner allows or refuses.
 * Both buttons are plain HTML forms to /oauth/authorize, because the answer is a redirect back to Claude
 * that only a real navigation can follow (fetch cannot). The layout follows the sign-in card.
 */
const pending = ref<PendingAuthorization | null>(null)
const error = ref<string | null>(null)
const loading = ref(true)
const isOwner = computed(() => session.user?.role === 'owner')

onMounted(async () => {
  try {
    pending.value = await fetchPendingAuthorization()
  } catch (e) {
    if (!(e instanceof ApiError)) throw e
    error.value = e.status === 404
      ? 'Er wacht geen koppelverzoek. Start het koppelen opnieuw vanuit Claude.'
      : e.userMessage
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="connect">
    <section
      class="card"
      aria-labelledby="connect-title"
    >
      <h1 id="connect-title">
        Claude koppelen
      </h1>
      <p
        v-if="loading"
        class="hint"
        role="status"
      >
        Koppelverzoek ophalen…
      </p>
      <p
        v-else-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <template v-else-if="pending">
        <p>
          <strong>{{ pending.client_name }}</strong>
          <template v-if="pending.redirect_host">
            ({{ pending.redirect_host }})
          </template>
          vraagt toegang tot je dashboard:
        </p>
        <ul
          v-if="isRecipes"
          class="scopes"
        >
          <li>Je eigen recepten en wijnen lezen en bijwerken</li>
        </ul>
        <ul
          v-else
          class="scopes"
        >
          <li
            v-for="scope in pending.scopes"
            :key="scope.id"
          >
            {{ scope.description }}
          </li>
        </ul>
        <p class="hint">
          {{ isRecipes ? 'Recepten en wijnen' : 'Projecten, taken, ideeën en recepten' }} verwijderen of archiveren kan Claude niet<template v-if="isOwner">; onderdelen van je huis
            (/huis) aanpassen en weghalen wel</template>. Elke wijziging komt in het auditlog.
          <template v-if="isOwner">
            Intrekken kan per app bij Instellingen → AI-koppeling.
          </template>
          <template v-else>
            Intrekken kan door je wachtwoord te wijzigen.
          </template>
        </p>
        <div class="actions">
          <form
            method="post"
            action="/oauth/authorize"
          >
            <input
              type="hidden"
              name="_token"
              :value="pending.csrf_token"
            >
            <input
              type="hidden"
              name="auth_token"
              :value="pending.auth_token"
            >
            <button
              class="btn btn-primary"
              type="submit"
            >
              Toestaan
            </button>
          </form>
          <form
            method="post"
            action="/oauth/authorize"
          >
            <input
              type="hidden"
              name="_method"
              value="DELETE"
            >
            <input
              type="hidden"
              name="_token"
              :value="pending.csrf_token"
            >
            <input
              type="hidden"
              name="auth_token"
              :value="pending.auth_token"
            >
            <button
              class="btn btn-secondary"
              type="submit"
            >
              Weigeren
            </button>
          </form>
        </div>
      </template>
    </section>
  </div>
</template>

<style scoped>
.connect {
  display: flex;
  justify-content: center;
  padding: 72px 0;
}

.connect .card {
  width: 100%;
  max-width: 400px;
  padding: 32px;
}

h1 {
  margin-bottom: 16px;
}

.scopes {
  margin: 8px 0 16px;
  padding-left: 20px;
}

.actions {
  display: flex;
  gap: 8px;
  margin-top: 16px;
}
</style>
