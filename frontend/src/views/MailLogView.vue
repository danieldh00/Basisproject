<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { ApiError } from '@/api/errors'
import { fetchMailLog, type MailLogEntry } from '@/api/mailLog'
import { formatDateTime } from '@/format'

/**
 * Maillog (ADR 0049, part of Instellingen): the latest send attempts of outgoing mail, newest first, with the status
 * and the error of a failed one. A mail about a report links to that report. Kept out of the report screens on purpose.
 */
const entries = ref<MailLogEntry[] | null>(null)
const failedOnly = ref(false)
const loadError = ref<string | null>(null)

async function load(): Promise<void> {
  loadError.value = null
  try {
    entries.value = await fetchMailLog(failedOnly.value)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}

onMounted(load)
watch(failedOnly, load)
</script>

<template>
  <div class="head">
    <h1>Maillog</h1>
  </div>
  <p class="hint intro">
    Welke mails het dashboard heeft verstuurd en of dat gelukt is. Regels ouder dan 90 dagen verdwijnen vanzelf. Bij een
    mislukte poging probeert de wachtrij het later opnieuw; een geslaagde poging staat dan als aparte regel.
  </p>
  <label class="filter">
    <input
      v-model="failedOnly"
      type="checkbox"
    >
    Alleen mislukte
  </label>

  <p
    v-if="loadError"
    class="form-error"
    role="alert"
  >
    Maillog laden mislukt: {{ loadError }}
  </p>
  <p
    v-else-if="entries === null"
    class="hint"
  >
    Maillog laden…
  </p>
  <p
    v-else-if="entries.length === 0"
    class="hint"
  >
    Nog geen mails.
  </p>
  <ul
    v-else
    class="log"
  >
    <li
      v-for="entry in entries"
      :key="entry.id"
      :class="entry.status"
    >
      <div class="line">
        <span
          class="badge"
          :class="entry.status"
        >{{ entry.status === 'sent' ? 'Verstuurd' : 'Mislukt' }}</span>
        <span class="subject">{{ entry.subject }}</span>
      </div>
      <div class="meta hint">
        {{ formatDateTime(entry.created_at) }} · aan {{ entry.recipients }}
        <template v-if="entry.report">
          ·
          <RouterLink :to="{ name: 'project-report', params: { id: entry.report.project_id, reportId: entry.report.id } }">
            {{ entry.report.code }}
          </RouterLink>
        </template>
      </div>
      <p
        v-if="entry.error"
        class="form-error error"
      >
        {{ entry.error }}
      </p>
    </li>
  </ul>
</template>

<style scoped>
.intro {
  max-width: 70ch;
  margin: 0 0 16px;
}

.filter {
  display: inline-flex;
  gap: 8px;
  align-items: center;
  margin: 0 0 12px;
}

.log {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.log li {
  padding: 12px 16px;
  border-radius: 10px;
  background: var(--color-surface);
  box-shadow: 0 1px 2px rgb(41 37 36 / 8%);
}

.line {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 12px;
  align-items: baseline;
}

.subject {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.badge {
  font-size: 0.8125rem;
  font-weight: 600;
}

.badge.failed {
  color: var(--color-danger, #b91c1c);
}

.meta,
.error {
  margin: 4px 0 0;
  overflow-wrap: anywhere;
}
</style>
