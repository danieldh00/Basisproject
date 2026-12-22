<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { addListTemplate } from '@/api/lists'

import { clientFor } from '../client'
import { useEmbedded } from '../embed'
import { adopt } from '../lists/store'
import { offline, useDirty } from '../state'

/** A new template (ADR 0073): a name and one item per line. Needs a connection, like in the add-on. */
const props = defineProps<{ id: string }>()
const router = useRouter()
const { root } = useEmbedded()
const name = ref('')
const lines = ref('')
const error = ref<string | null>(null)
const saving = ref(false)

const items = computed(() => lines.value.split('\n').map((line) => line.trim()).filter((line) => line !== ''))
useDirty(() => name.value !== '' || lines.value !== '')

async function save(): Promise<void> {
  if (name.value.trim() === '' || items.value.length === 0) return
  saving.value = true
  error.value = null
  try {
    adopt(await addListTemplate(props.id, name.value.trim(), items.value, clientFor('lists')))
    await router.replace({ name: 'list-settings', params: { id: props.id } })
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Opslaan mislukt.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <component
    :is="root"
    class="page"
  >
    <form
      class="form"
      @submit.prevent="save"
    >
      <label>Naam
        <input
          v-model="name"
          class="input"
          type="text"
          maxlength="60"
          placeholder="Pasta-avond"
          required
        ></label>
      <label>Items (één per regel)
        <textarea
          v-model="lines"
          class="input"
          rows="8"
          placeholder="Spaghetti&#10;Gehakt&#10;Tomatenblokjes"
        /></label>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <p
        v-if="offline"
        class="hint"
      >
        Een sjabloon opslaan kan alleen met verbinding.
      </p>
      <button
        type="submit"
        class="btn primary"
        :disabled="offline || saving || name.trim() === '' || items.length === 0"
      >
        Opslaan
      </button>
    </form>
  </component>
</template>
