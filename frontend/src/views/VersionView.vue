<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

import { fetchAppVersion, requestVersionCheck, type AppVersion } from '@/api/appVersion'
import { ApiError } from '@/api/errors'
import UpdatePanel from '@/components/update/UpdatePanel.vue'
import { formatDateTime } from '@/format'

/**
 * Versie (ADR 0044, part of Instellingen): the installed version of the dashboard and its MCP server next to the
 * latest available one, with a clear "update available". A release build is compared with the latest GitHub release, a
 * build from master with the head of master.
 */
const info = ref<AppVersion | null>(null)
const loadError = ref<string | null>(null)

async function load(): Promise<void> {
  try {
    info.value = await fetchAppVersion()
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(load)

const POLL_MS = 2000
const POLL_TRIES = 15
const checking = ref(false)
const checkNote = ref<string | null>(null)
let stopped = false
onBeforeUnmount(() => {
  stopped = true
})

/** Queues a fresh check and polls until the server has written a newer answer (the queue worker does the GitHub call). */
async function checkNow(): Promise<void> {
  checking.value = true
  checkNote.value = null
  const before = info.value?.latest?.checked_at ?? null
  try {
    await requestVersionCheck()
    for (let i = 0; i < POLL_TRIES && !stopped; i++) {
      await new Promise((resolve) => setTimeout(resolve, POLL_MS))
      await load()
      if ((info.value?.latest?.checked_at ?? null) !== before) {
        checkNote.value = null
        return
      }
    }
    if (!stopped) checkNote.value = 'Geen nieuw antwoord binnen 30 seconden. Draait de queue-worker? Probeer later opnieuw.'
  } catch (e) {
    checkNote.value = e instanceof ApiError ? e.userMessage : 'Controleren mislukt'
  } finally {
    checking.value = false
  }
}

/** What the installed version is, in words: `v1.4.2`, or for a build without a release `ontwikkelbuild (commit abcdef012345)`. */
const installedLabel = computed(() => {
  const data = info.value
  if (data === null) return ''
  if (data.commit !== null) return `ontwikkelbuild (commit ${data.commit})`
  return data.channel === 'release' ? `v${data.installed}` : data.installed
})

/** The latest available one for the installed channel, as a link target and a text. */
const latestLabel = computed(() => {
  const latest = info.value?.latest
  if (!latest) return null
  if (info.value?.channel === 'master') {
    return latest.head === null ? null : { text: `commit ${latest.head.sha.slice(0, 12)}`, url: latest.head.url, at: latest.head.at }
  }
  return latest.release === null ? null : { text: `v${latest.release.tag.replace(/^v/, '')}`, url: latest.release.url, at: latest.release.at }
})

const status = computed(() => {
  const data = info.value
  if (data === null) return null
  if (data.update_available === true) return { kind: 'update', text: 'Update beschikbaar. De server werkt zichzelf binnen een kwartier bij, of begin nu met de knop hieronder.' }
  if (data.update_available === false) return { kind: 'ok', text: 'Je draait de nieuwste versie.' }
  if (data.latest === null) return { kind: 'unknown', text: 'De nieuwste versie is nog niet opgehaald. Dat gebeurt elk kwartier.' }
  if (data.channel === 'unknown') return { kind: 'unknown', text: 'Dit is een lokale build zonder versienummer; vergelijken kan niet.' }
  return { kind: 'unknown', text: 'De nieuwste versie is niet bekend.' }
})

const errorLabels: Record<string, string> = {
  unreachable: 'GitHub is niet bereikbaar.',
  rate_limited: 'GitHub beperkt het aantal verzoeken; later weer.',
  not_found: 'De repository is niet gevonden op GitHub.',
  unauthorized: 'GitHub weigert de toegang.',
}
const checkError = computed(() => {
  const code = info.value?.latest?.error
  return code === null || code === undefined ? null : (errorLabels[code] ?? 'De laatste controle is mislukt.')
})
</script>

<template>
  <div class="head">
    <h1>Versie</h1>
  </div>
  <p class="hint intro">
    Welke versie van het dashboard nu draait en wat de nieuwste is. De server vergelijkt dit elk kwartier met GitHub.
  </p>

  <p
    v-if="loadError"
    class="form-error"
    role="alert"
  >
    Versie laden mislukt: {{ loadError }}
  </p>
  <p
    v-else-if="info === null"
    class="hint"
  >
    Versie laden…
  </p>
  <template v-else>
    <p
      v-if="status"
      class="status"
      :class="status.kind"
      role="status"
    >
      {{ status.text }}
    </p>
    <p
      v-if="info.stack_outdated === true"
      class="status update"
      role="status"
    >
      De serverinrichting (<code>ops/compose.yaml</code>, met PostgreSQL en de tunnel) hoort bij een andere versie en werkt zichzelf niet bij. Draai op de server <code>0003-repo-bijwerken.sh</code> met de commit van deze versie; de stappen staan in <code>ops/README.md</code>.
    </p>
    <dl class="facts">
      <div>
        <dt>Geïnstalleerd</dt>
        <dd>{{ installedLabel }}</dd>
      </div>
      <div>
        <dt>Nieuwste beschikbaar</dt>
        <dd v-if="latestLabel">
          <a
            :href="latestLabel.url"
            target="_blank"
            rel="noopener noreferrer"
          >{{ latestLabel.text }}</a>
          <span class="hint"> · {{ formatDateTime(latestLabel.at) }}</span>
        </dd>
        <dd v-else>
          Onbekend
        </dd>
      </div>
      <div>
        <dt>MCP-server</dt>
        <dd>{{ info.mcp }}</dd>
      </div>
      <div v-if="info.latest">
        <dt>Laatst gecontroleerd</dt>
        <dd>{{ formatDateTime(info.latest.checked_at) }}</dd>
      </div>
    </dl>
    <p
      v-if="checkError"
      class="form-error"
      role="alert"
    >
      {{ checkError }} De gegevens hierboven kunnen verouderd zijn.
    </p>
    <p class="check">
      <button
        type="button"
        class="btn"
        :disabled="checking"
        @click="checkNow"
      >
        {{ checking ? 'Bezig met controleren…' : 'Controleer op nieuwe versie' }}
      </button>
    </p>
    <p
      v-if="checkNote"
      class="form-error"
      role="alert"
    >
      {{ checkNote }}
    </p>
    <UpdatePanel
      :update-available="info.update_available"
      @finished="load"
    />
  </template>
</template>

<style scoped>
.intro {
  max-width: 70ch;
  margin: 0 0 16px;
}

.status {
  margin: 0 0 16px;
  padding: 12px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}

.status.update {
  outline: 2px solid var(--color-accent);
  font-weight: 600;
}

.facts {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
  gap: 12px;
  margin: 0;
}

.facts > div {
  padding: 14px 16px;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  box-shadow: var(--shadow-card);
}

dt {
  font-size: var(--text-md);
  color: var(--color-text-muted, inherit);
}

dd {
  margin: 4px 0 0;
  font-size: var(--text-lg);
  overflow-wrap: anywhere;
}

.check {
  margin: 16px 0;
}

.hint {
  margin: 0;
}
</style>
