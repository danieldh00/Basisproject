<script setup lang="ts">
import { session } from '@/session'

import { hasPart } from '../state'

/**
 * Meer (ADR 0053): account and the things that belong to the app itself. Sign-out is in the avatar menu. No version
 * number here on purpose; the app updates itself.
 */
</script>

<template>
  <main class="page">
    <section class="card">
      <h2>{{ session.user?.name }}</h2>
      <p class="hint">
        {{ session.user?.email }}
      </p>
    </section>
    <section
      v-if="hasPart('push')"
      id="push"
      class="card"
    >
      <h2>Pushmeldingen</h2>
      <p class="hint">
        Komt in de volgende stap.
      </p>
    </section>
    <section class="card">
      <h2>Offline</h2>
      <p class="hint">
        Zonder verbinding zie je de laatst bekeken gegevens. Wijzigen kan alleen online, zodat niets dubbel wordt opgeslagen.
      </p>
    </section>
  </main>
</template>
