<script setup lang="ts">
import { ref } from 'vue'

import { importLists } from '@/api/lists'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Koppelingen → Boodschappenlijst: loads the export of the old list app (export-lijstjes.js) into the dashboard
 * (ADR 0073), so nobody needs a command line. Safe to repeat: an existing list is skipped unless "vervangen" is on.
 */
const replace = ref(false)
const report = ref<string[]>([])
const fileError = ref<string | null>(null)
const submit = useSubmit()

async function onFile(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.item(0) ?? null
  report.value = []
  fileError.value = null
  if (file === null) return
  let exported: unknown
  try {
    exported = JSON.parse(await file.text())
  } catch {
    fileError.value = 'Dit is geen geldig JSON-bestand.'
    input.value = ''
    return
  }
  await submit.run(async () => {
    report.value = await importLists(exported, replace.value)
  })
  input.value = ''
}
</script>

<template>
  <section
    class="import"
    aria-labelledby="lijstjes-import-titel"
  >
    <h3 id="lijstjes-import-titel">
      Lijstjes importeren
    </h3>
    <p class="hint">
      Kies het exportbestand van de oude lijstenapp. Lijsten die al in het dashboard staan, blijven ongemoeid.
    </p>
    <label for="lijstjes-import-bestand">Exportbestand (.json)</label>
    <input
      id="lijstjes-import-bestand"
      class="input"
      type="file"
      accept="application/json,.json"
      :disabled="submit.busy.value"
      @change="onFile"
    >
    <label class="check">
      <input
        v-model="replace"
        type="checkbox"
      >
      Bestaande lijsten vervangen (wijzigingen in het dashboard gaan verloren)
    </label>
    <p
      v-if="fileError || submit.error.value"
      class="form-error"
      role="alert"
    >
      {{ fileError ?? submit.error.value }}
    </p>
    <ul
      v-if="report.length > 0"
      class="report"
      role="status"
    >
      <li
        v-for="line in report"
        :key="line"
      >
        {{ line }}
      </li>
    </ul>
  </section>
</template>

<style scoped>
.import {
  display: grid;
  gap: 0.5rem;
  margin-top: 1.5rem;
  padding-top: 1rem;
  border-top: 1px solid var(--border, currentColor);
}

h3 {
  margin: 0;
  font-size: 1rem;
}

.check {
  display: flex;
  gap: 0.5rem;
  align-items: center;
}

.report {
  margin: 0;
  padding-left: 1.25rem;
}
</style>
