<script setup lang="ts">
import PwaSettingsForm from '@/components/pwa/PwaSettingsForm.vue'

/** App (ADR 0053, part of Instellingen): switches and roles for the mobile app under /pwa. */
</script>

<template>
  <div class="head">
    <h1>App</h1>
  </div>
  <p class="hint intro">
    De app voor op je telefoon staat op <code>/pwa</code>. Hier zet je de app en elk onderdeel aan of uit en kies je welke rollen een onderdeel mogen gebruiken. Wat uit staat of niet voor een rol is, wordt ook door de server geweigerd.
  </p>
  <PwaSettingsForm />
</template>
