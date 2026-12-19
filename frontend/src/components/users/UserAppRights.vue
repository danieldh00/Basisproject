<script setup lang="ts">
import { ref, watch } from 'vue'

import { ApiError } from '@/api/errors'
import { fetchPwaUserRights, pwaPartLabels, pwaPartNames, pwaRightModes, savePwaUserRights, type PwaPartName, type PwaRightMode, type PwaUserRights } from '@/api/pwa'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { useSubmit } from '@/composables/useSubmit'

/**
 * Per-user rights for the mobile app (ADR 0065), part of the user panel: per part follow the role, always allow or
 * never allow. The role's own answer is shown as a hint so an exception is easy to spot. The server enforces it.
 */
const props = defineProps<{ userId: string }>()

const rights = ref<PwaUserRights | null>(null)
const draft = ref<Record<PwaPartName, PwaRightMode> | null>(null)
const loading = useSubmit()
const saving = useSubmit()
const confirming = ref(false)
const saved = ref(false)

const modeLabels: Record<PwaRightMode, string> = { follow: 'Volgt rol', allow: 'Aan', deny: 'Uit' }

async function load(): Promise<void> {
  rights.value = null
  draft.value = null
  saved.value = false
  const id = props.userId
  await loading.run(async () => {
    const answer = await fetchPwaUserRights(id)
    // The panel may have switched to another user while this was loading.
    if (id !== props.userId) return
    rights.value = answer
    draft.value = { ...answer.parts }
  })
}

watch(() => props.userId, load, { immediate: true })

async function save(): Promise<void> {
  const current = draft.value
  if (current === null) return
  let expired = false
  saved.value = false
  const ok = await saving.run(async () => {
    try {
      const answer = await savePwaUserRights(props.userId, current)
      rights.value = answer
      draft.value = { ...answer.parts }
    } catch (e) {
      if (!(e instanceof ApiError && e.status === 423)) throw e
      expired = true
    }
  })
  confirming.value = expired
  saved.value = ok && !expired
}

async function onConfirmed(): Promise<void> {
  confirming.value = false
  await save()
}

function setMode(part: PwaPartName, mode: PwaRightMode): void {
  if (draft.value === null) return
  draft.value[part] = mode
  saved.value = false
}

function roleHint(part: PwaPartName): string {
  return rights.value?.role_allows[part] ? 'Rol: aan' : 'Rol: uit'
}
</script>

<template>
  <section
    class="app-rights"
    aria-labelledby="app-rechten-titel"
  >
    <h3 id="app-rechten-titel">
      App-rechten
    </h3>
    <p
      v-if="loading.error.value"
      class="form-error"
      role="alert"
    >
      {{ loading.error.value }}
    </p>
    <p
      v-else-if="draft === null"
      class="hint"
    >
      Laden…
    </p>
    <template v-else>
      <p class="hint">
        Volgt rol: wat Instellingen → App voor leden zegt. Aan of Uit wint daarvan, maar niet van de schakelaar van het onderdeel zelf.
      </p>
      <div
        v-for="part in pwaPartNames"
        :key="part"
        class="row"
        role="radiogroup"
        :aria-label="pwaPartLabels[part].label"
      >
        <span class="name">
          {{ pwaPartLabels[part].label }}
          <span class="hint">{{ roleHint(part) }}</span>
        </span>
        <span class="seg">
          <button
            v-for="mode in pwaRightModes"
            :key="mode"
            type="button"
            role="radio"
            class="seg-btn"
            :class="{ on: draft[part] === mode, allow: mode === 'allow', deny: mode === 'deny' }"
            :aria-checked="draft[part] === mode"
            @click="setMode(part, mode)"
          >
            {{ modeLabels[mode] }}
          </button>
        </span>
      </div>
      <p
        v-if="saving.error.value"
        class="form-error"
        role="alert"
      >
        {{ saving.error.value }}
      </p>
      <p
        v-if="saved"
        role="status"
      >
        Opgeslagen.
      </p>
      <button
        type="button"
        class="btn btn-secondary"
        :disabled="saving.busy.value"
        @click="save"
      >
        App-rechten opslaan
      </button>
    </template>
    <PasswordConfirm
      v-if="confirming"
      @confirmed="onConfirmed"
      @cancel="confirming = false"
    />
  </section>
</template>

<style scoped>
.app-rights {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3 {
  margin: 0;
  font-size: 1rem;
}

.row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 6px 0;
  border-top: 1px solid var(--color-border);
}

.name {
  display: flex;
  flex-direction: column;
}

.seg {
  display: inline-flex;
  gap: 2px;
  padding: 3px;
  border-radius: var(--radius-sm);
  background: var(--color-border);
}

/* Targets of at least 24 px (WCAG 2.2). */
.seg-btn {
  min-height: var(--target-min);
  padding: 0 10px;
  border: 0;
  border-radius: var(--radius-sm);
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
}

.seg-btn.on {
  background: var(--color-surface, #fff);
  box-shadow: 0 1px 2px rgb(0 0 0 / 12%);
}
</style>
