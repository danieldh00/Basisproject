<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'

import { offline } from '../state'
import { isIos } from '../tablet'
import { applyUpdate, updateWaiting } from '../updates'

/**
 * Notices under the header: offline state, "Update beschikbaar" (only when a form is open, see updates.ts) and the
 * install tip on the first open. The tip is for the browser tab only, not for the installed app.
 */
const TIP_KEY = 'pwa:install-tip-seen'

interface InstallPrompt extends Event {
  prompt: () => Promise<void>
}

const standalone = ref(true)
const tipSeen = ref(true)
const installEvent = ref<InstallPrompt | null>(null)
const ios = isIos()

onMounted(() => {
  const navigatorStandalone = (navigator as Navigator & { standalone?: boolean }).standalone === true
  standalone.value = window.matchMedia('(display-mode: standalone)').matches || navigatorStandalone
  try {
    tipSeen.value = localStorage.getItem(TIP_KEY) === '1'
  } catch {
    tipSeen.value = true
  }
  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault()
    installEvent.value = event as InstallPrompt
  })
})

const showTip = computed(() => !standalone.value && !tipSeen.value)

function dismissTip(): void {
  tipSeen.value = true
  try {
    localStorage.setItem(TIP_KEY, '1')
  } catch {
    // Storage blocked: the tip returns next time, no harm.
  }
}

async function install(): Promise<void> {
  await installEvent.value?.prompt()
  installEvent.value = null
  dismissTip()
}
</script>

<template>
  <div
    v-if="offline || updateWaiting || showTip"
    class="notices"
  >
    <p
      v-if="offline"
      class="notice"
      role="status"
    >
      Je bent offline. Je ziet de laatst bekeken gegevens; wijzigen kan weer als je online bent.
    </p>
    <div
      v-if="updateWaiting"
      class="notice"
      role="status"
    >
      Update beschikbaar.
      <button
        type="button"
        class="btn primary"
        @click="applyUpdate"
      >
        Nu bijwerken
      </button>
    </div>
    <div
      v-if="showTip"
      class="notice"
    >
      <template v-if="ios">
        Zet de app op je beginscherm: tik op Delen en kies <strong>Zet op beginscherm</strong>. Alleen zo werken pushmeldingen op een iPhone of iPad.
      </template>
      <template v-else-if="installEvent">
        Installeer de app voor een eigen icoon en pushmeldingen.
      </template>
      <template v-else>
        Installeer de app via het browsermenu: <strong>App installeren</strong>.
      </template>
      <button
        v-if="installEvent"
        type="button"
        class="btn primary"
        @click="install"
      >
        Installeren
      </button>
      <button
        type="button"
        class="btn"
        @click="dismissTip"
      >
        Sluiten
      </button>
    </div>
  </div>
</template>

<style scoped>
.notices {
  display: flex;
  flex-direction: column;
  gap: 8px;
  width: 100%;
  max-width: 640px;
  margin-inline: auto;
  padding: 8px var(--gap-page) 0;
}

.notices .btn + .btn {
  margin-left: 8px;
}
</style>
