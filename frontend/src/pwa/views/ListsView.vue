<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRouter } from 'vue-router'

import { saveListOrder } from '@/api/lists'

import { clientFor } from '../client'
import { useEmbedded } from '../embed'
import { listIcon } from '../lists/icon'
import { subtitle } from '../lists/project'
import { adopt, createList, deleteList, loaded, startSync, view } from '../lists/store'
import ListStatus from '../components/ListStatus.vue'
import { offline } from '../state'

/**
 * Lijstjes (ADR 0073): every list with its count, newest changes first in sync; a new list can be made without bereik.
 * Moving a list up or down is shared by everyone who sees it and needs a connection.
 */
const router = useRouter()
// Beside an opened item (tablet) the next one takes its place, so "back" leaves the item.
const { embedded, root } = useEmbedded()
const name = ref('')
const error = ref<string | null>(null)
const lists = computed(() => view.value?.lists ?? [])

onMounted(startSync)

function add(): void {
  const value = name.value.trim()
  if (value === '') return
  const id = createList(value)
  name.value = ''
  void router.push({ name: 'list', params: { id } })
}

async function move(id: string, by: -1 | 1): Promise<void> {
  const ids = lists.value.map((list) => list.id)
  const at = ids.indexOf(id)
  const to = at + by
  if (at < 0 || to < 0 || to >= ids.length) return
  ids.splice(to, 0, ...ids.splice(at, 1))
  error.value = null
  try {
    adopt(await saveListOrder(ids, clientFor('lists')))
  } catch {
    error.value = 'Verplaatsen mislukt.'
  }
}

function remove(id: string, title: string): void {
  if (window.confirm(`Lijstje "${title}" verwijderen? De items verdwijnen ook.`)) deleteList(id)
}
</script>

<template>
  <component
    :is="root"
    class="page wide"
  >
    <ListStatus />
    <p
      v-if="!loaded"
      class="hint"
    >
      Laden…
    </p>
    <ul
      v-else
      class="list"
    >
      <li
        v-for="list in lists"
        :key="list.id"
        class="row"
      >
        <RouterLink
          :to="{ name: 'list', params: { id: list.id } }"
          :replace="embedded"
          :class="{ 'router-link-active': $route.params.id === list.id }"
          class="grow list-link"
        >
          <span
            class="icon"
            aria-hidden="true"
          >{{ listIcon(list.name) }}</span>
          <span class="grow">
            <span class="title">{{ list.name }}</span>
            <span class="meta">{{ subtitle(list) }}</span>
          </span>
        </RouterLink>
        <template v-if="!embedded">
          <button
            type="button"
            class="btn small"
            :disabled="offline"
            :aria-label="`${list.name} omhoog`"
            @click="move(list.id, -1)"
          >
            ↑
          </button>
          <button
            type="button"
            class="btn small"
            :disabled="offline"
            :aria-label="`${list.name} omlaag`"
            @click="move(list.id, 1)"
          >
            ↓
          </button>
          <button
            v-if="list.can_manage"
            type="button"
            class="btn small"
            :aria-label="`${list.name} verwijderen`"
            @click="remove(list.id, list.name)"
          >
            ✕
          </button>
        </template>
      </li>
    </ul>
    <p
      v-if="error"
      class="form-error"
      role="alert"
    >
      {{ error }}
    </p>
    <form
      class="form add"
      @submit.prevent="add"
    >
      <input
        v-model="name"
        class="input"
        type="text"
        maxlength="80"
        placeholder="Nieuw lijstje…"
        aria-label="Naam van het nieuwe lijstje"
        enterkeyhint="done"
      >
      <button
        type="submit"
        class="btn primary"
        :disabled="name.trim() === ''"
      >
        Toevoegen
      </button>
    </form>
  </component>
</template>

<style scoped>
.list-link { display: flex; align-items: center; gap: 8px; color: inherit; text-decoration: none; min-width: 0; }
.add { flex-direction: row; gap: 8px; }
.add .input { flex: 1; min-width: 0; }
.icon { font-size: var(--text-2xl); }
.small { min-width: var(--target-min); }
</style>
