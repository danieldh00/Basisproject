<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'

import ListStatus from '../components/ListStatus.vue'
import { useEmbedded } from '../embed'
import { editItem, removeItem, view } from '../lists/store'
import { useDirty } from '../state'

/** Edit one item (ADR 0073): name, shop, note and due date (a date only). Only what changed goes in the queue. */
const props = defineProps<{ id: string; item: string }>()
const router = useRouter()
const { root } = useEmbedded()

const original = computed(() => view.value?.items[props.id]?.find((candidate) => candidate.id === props.item) ?? null)
const shops = computed(() => view.value?.stores[props.id] ?? [])
const storesOn = computed(() => view.value?.lists.find((list) => list.id === props.id)?.stores_enabled === true)

const name = ref('')
const shop = ref('')
const note = ref('')
const due = ref('')
let filled = false
watch(original, (item) => {
  if (item === null || filled) return
  filled = true
  name.value = item.name
  shop.value = item.store ?? ''
  note.value = item.note
  due.value = item.due_date ?? ''
}, { immediate: true })

const changed = computed(() => original.value !== null && (name.value.trim() !== original.value.name || shop.value !== (original.value.store ?? '') || note.value.trim() !== original.value.note || due.value !== (original.value.due_date ?? '')))
useDirty(() => changed.value)

function back(): void {
  void router.replace({ name: 'list', params: { id: props.id } })
}

function save(): void {
  const item = original.value
  if (item === null || name.value.trim() === '') return
  const fields: Parameters<typeof editItem>[1] = {}
  if (name.value.trim() !== item.name) fields.name = name.value.trim()
  if (note.value.trim() !== item.note) fields.note = note.value.trim()
  // Without shops switched on the form has no shop field: the stored shop stays as it is.
  if (storesOn.value && shop.value !== (item.store ?? '')) fields.store = shop.value === '' ? null : shop.value
  if (due.value !== (item.due_date ?? '')) fields.due_date = due.value === '' ? null : due.value
  editItem(item.id, fields)
  back()
}

function remove(): void {
  if (original.value !== null && window.confirm(`"${original.value.name}" verwijderen?`)) {
    removeItem(original.value.id)
    back()
  }
}
</script>

<template>
  <component
    :is="root"
    class="page"
  >
    <ListStatus />
    <p
      v-if="original === null"
      class="hint"
    >
      Dit item bestaat niet (meer).
    </p>
    <form
      v-else
      class="form"
      @submit.prevent="save"
    >
      <label>Tekst
        <input
          v-model="name"
          class="input"
          type="text"
          maxlength="200"
          required
        ></label>
      <label v-if="storesOn">Winkel
        <select
          v-model="shop"
          class="input"
        >
          <option value="">Geen winkel</option>
          <option
            v-if="shop !== '' && !shops.some((option) => option.name === shop)"
            :value="shop"
          >{{ shop }}</option>
          <option
            v-for="option in shops"
            :key="option.id"
            :value="option.name"
          >{{ option.name }}</option>
        </select></label>
      <label>Omschrijving
        <textarea
          v-model="note"
          class="input"
          rows="3"
          maxlength="2000"
        /></label>
      <label>Einddatum
        <input
          v-model="due"
          class="input"
          type="date"
        ></label>
      <button
        type="submit"
        class="btn primary"
        :disabled="name.trim() === ''"
      >
        Opslaan
      </button>
      <button
        type="button"
        class="btn"
        @click="remove"
      >
        Verwijderen
      </button>
    </form>
  </component>
</template>
