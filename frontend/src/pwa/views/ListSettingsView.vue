<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { addListStore, fetchListPeople, removeListStore, removeListTemplate, saveDefaultSharing, saveListMembers, saveListSettings } from '@/api/lists'
import type { ListPerson, ListSnapshot } from '@/api/lists'
import { session } from '@/session'

import { clientFor } from '../client'
import ListStatus from '../components/ListStatus.vue'
import { useEmbedded } from '../embed'
import { adopt, deleteList, renameList, view } from '../lists/store'
import { offline } from '../state'

/**
 * Settings of one list (ADR 0073). Renaming works without bereik like everything on the list; shops, templates, the two
 * switches and sharing need a connection and answer with the new snapshot. Both switches are always sent together.
 */
const props = defineProps<{ id: string }>()
const router = useRouter()
const { root } = useEmbedded()
const client = clientFor('lists')

const list = computed(() => view.value?.lists.find((candidate) => candidate.id === props.id) ?? null)
const shops = computed(() => view.value?.stores[props.id] ?? [])
const templates = computed(() => view.value?.templates[props.id] ?? [])
const name = ref(list.value?.name ?? '')
const newShop = ref('')
const error = ref<string | null>(null)
const people = ref<ListPerson[]>([])
const isOwner = computed(() => session.user?.role === 'owner')

onMounted(async () => {
  if (isOwner.value && !offline.value) {
    try {
      people.value = await fetchListPeople(client)
    } catch {
      people.value = []
    }
  }
})

async function online(action: () => Promise<ListSnapshot>): Promise<void> {
  error.value = null
  try {
    adopt(await action())
  } catch (caught) {
    error.value = caught instanceof ApiError ? caught.userMessage : 'Opslaan mislukt.'
  }
}

function saveName(): void {
  const value = name.value.trim()
  if (value !== '' && list.value !== null && value !== list.value.name) renameList(props.id, value)
}

function toggle(field: 'templates_enabled' | 'stores_enabled', value: boolean): Promise<void> {
  const current = list.value
  if (current === null) return Promise.resolve()
  return online(() => saveListSettings(props.id, { templates_enabled: current.templates_enabled, stores_enabled: current.stores_enabled, [field]: value }, client))
}

async function addShop(): Promise<void> {
  const value = newShop.value.trim()
  if (value === '') return
  await online(() => addListStore(props.id, value, client))
  newShop.value = ''
}

function share(userId: string, on: boolean): Promise<void> {
  const current = new Set(list.value?.shared_with ?? [])
  if (on) current.add(userId)
  else current.delete(userId)
  return online(() => saveListMembers(props.id, [...current], client))
}

/** All my lists, new ones included. The box moves at once and goes back when saving fails. */
async function shareAll(userId: string, on: boolean): Promise<void> {
  const before = people.value
  people.value = before.map((person) => (person.id === userId ? { ...person, all_lists: on } : person))
  await online(() => saveDefaultSharing(people.value.filter((person) => person.all_lists).map((person) => person.id), client))
  if (error.value !== null) people.value = before
}

function removeList(): void {
  if (list.value !== null && window.confirm(`Lijstje "${list.value.name}" verwijderen? De items verdwijnen ook.`)) {
    deleteList(props.id)
    void router.replace({ name: 'lists' })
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
      v-if="list === null"
      class="hint"
    >
      Dit lijstje bestaat niet (meer).
    </p>
    <template v-else>
      <form
        class="form"
        @submit.prevent="saveName"
      >
        <label>Naam
          <input
            v-model="name"
            class="input"
            type="text"
            maxlength="80"
            @blur="saveName"
          ></label>
      </form>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>

      <section class="card">
        <label class="switch">
          <input
            type="checkbox"
            :checked="list.stores_enabled"
            :disabled="offline"
            @change="toggle('stores_enabled', ($event.target as HTMLInputElement).checked)"
          >
          Winkels
        </label>
        <template v-if="list.stores_enabled">
          <ul class="list">
            <li
              v-for="shop in shops"
              :key="shop.id"
              class="row"
            >
              <span class="grow">{{ shop.name }}</span>
              <button
                type="button"
                class="btn small"
                :disabled="offline"
                :aria-label="`Winkel ${shop.name} verwijderen`"
                @click="online(() => removeListStore(id, shop.id, client))"
              >
                ✕
              </button>
            </li>
          </ul>
          <form
            class="form add"
            @submit.prevent="addShop"
          >
            <input
              v-model="newShop"
              class="input"
              type="text"
              maxlength="60"
              placeholder="Nieuwe winkel…"
              aria-label="Naam van de nieuwe winkel"
            >
            <button
              type="submit"
              class="btn"
              :disabled="offline || newShop.trim() === ''"
            >
              Toevoegen
            </button>
          </form>
        </template>
      </section>

      <section class="card">
        <label class="switch">
          <input
            type="checkbox"
            :checked="list.templates_enabled"
            :disabled="offline"
            @change="toggle('templates_enabled', ($event.target as HTMLInputElement).checked)"
          >
          Sjablonen
        </label>
        <template v-if="list.templates_enabled">
          <ul class="list">
            <li
              v-for="template in templates"
              :key="template.id"
              class="row"
            >
              <span class="grow">{{ template.name }} <span class="meta">{{ template.items.length }} items</span></span>
              <button
                type="button"
                class="btn small"
                :disabled="offline"
                :aria-label="`Sjabloon ${template.name} verwijderen`"
                @click="online(() => removeListTemplate(id, template.id, client))"
              >
                ✕
              </button>
            </li>
          </ul>
          <RouterLink
            :to="{ name: 'list-template-new', params: { id } }"
            class="btn"
          >
            Nieuw sjabloon
          </RouterLink>
        </template>
      </section>

      <section
        v-if="isOwner && people.length > 0"
        class="card"
      >
        <h2>Delen met</h2>
        <label
          v-for="person in people"
          :key="person.id"
          class="switch"
        >
          <input
            type="checkbox"
            :checked="list.shared_with.includes(person.id)"
            :disabled="offline"
            @change="share(person.id, ($event.target as HTMLInputElement).checked)"
          >
          {{ person.name }}
        </label>
        <h2 class="all">
          Al mijn lijstjes delen met
        </h2>
        <label
          v-for="person in people"
          :key="`all-${person.id}`"
          class="switch"
        >
          <input
            type="checkbox"
            :checked="person.all_lists"
            :disabled="offline"
            @change="shareAll(person.id, ($event.target as HTMLInputElement).checked)"
          >
          {{ person.name }}
        </label>
        <p class="hint">
          Geldt ook voor nieuwe lijstjes. Zet je dit uit, dan blijven de lijstjes die al gedeeld zijn gedeeld.
        </p>
      </section>

      <button
        v-if="list.can_manage"
        type="button"
        class="btn"
        @click="removeList"
      >
        Lijstje verwijderen
      </button>
    </template>
  </component>
</template>

<style scoped>
.switch { display: flex; align-items: center; gap: 10px; padding: 8px 0; font-weight: 600; }
.switch input { flex: none; width: 24px; height: 24px; margin: 0; }
.add { display: flex; gap: 8px; margin-top: 8px; }
.add .input { flex: 1; min-width: 0; }
.small { min-width: var(--target-min); }
h2 { margin: 0 0 4px; font-size: var(--text-base); }
h2.all { margin-top: 12px; }
</style>
