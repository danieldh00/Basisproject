<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import type { ListItem } from '@/api/lists'

import ListStatus from '../components/ListStatus.vue'
import { useEmbedded } from '../embed'
import { listIcon } from '../lists/icon'
import { groupByShop, subtitle } from '../lists/project'
import { addItem, clearCompleted, loaded, moveItem, namesFor, setDone, shopFor, startSync, view } from '../lists/store'

/**
 * One list (ADR 0073): add with suggestions while typing, tick off, shops as groups, templates, "Legen". Everything
 * here works without bereik. The new item field empties at once and keeps the focus, so you can type the next one.
 */
const props = defineProps<{ id: string }>()
const { embedded, root, title } = useEmbedded()

const typed = ref('')
const shop = ref('')
const shopTouched = ref(false)
const active = ref(-1)
const input = ref<HTMLInputElement | null>(null)

onMounted(startSync)

const list = computed(() => view.value?.lists.find((candidate) => candidate.id === props.id) ?? null)
const items = computed<ListItem[]>(() => view.value?.items[props.id] ?? [])
const open = computed(() => items.value.filter((item) => item.status === 'open'))
const done = computed(() => items.value.filter((item) => item.status === 'done'))
const shops = computed(() => view.value?.stores[props.id] ?? [])
const groups = computed(() => (view.value === null ? [] : groupByShop(view.value, props.id, open.value)))
const templates = computed(() => view.value?.templates[props.id] ?? [])
const suggestions = computed(() => namesFor(props.id, typed.value))

/** The shop follows the typed name until it is chosen by hand. */
function onType(): void {
  active.value = -1
  if (!shopTouched.value) shop.value = list.value?.stores_enabled === true ? (shopFor(props.id, typed.value) ?? '') : ''
}

function pick(name: string): void {
  typed.value = name
  shopTouched.value = false
  onType()
  active.value = -1
}

function submit(): void {
  const name = typed.value.trim()
  if (name === '') return
  addItem(props.id, name, { store: shop.value === '' ? null : shop.value })
  typed.value = ''
  shop.value = ''
  shopTouched.value = false
  active.value = -1
  input.value?.focus()
}

function onKey(event: KeyboardEvent): void {
  const count = suggestions.value.length
  if (count === 0) return
  if (event.key === 'ArrowDown') {
    event.preventDefault()
    active.value = (active.value + 1) % count
  } else if (event.key === 'ArrowUp') {
    event.preventDefault()
    active.value = (active.value - 1 + count) % count
  } else if (event.key === 'Tab') {
    event.preventDefault()
    pick(suggestions.value[Math.max(active.value, 0)] ?? typed.value)
  } else if (event.key === 'Enter' && active.value >= 0) {
    event.preventDefault()
    pick(suggestions.value[active.value] ?? typed.value)
  } else if (event.key === 'Escape') {
    active.value = -1
    typed.value = ''
  }
}

function useTemplate(names: string[]): void {
  for (const name of names) addItem(props.id, name, { store: list.value?.stores_enabled === true ? shopFor(props.id, name) : null })
}

/** Up or down in the whole list: the item goes behind the one two places up, or behind the next one. */
function move(item: ListItem, by: -1 | 1): void {
  const all = items.value
  const at = all.findIndex((candidate) => candidate.id === item.id)
  if (by === -1 && at > 0) moveItem(item.id, all[at - 2]?.id ?? null)
  const next = all[at + 1]
  if (by === 1 && next !== undefined) moveItem(item.id, next.id)
}

function clear(): void {
  if (window.confirm(`${String(done.value.length)} afgevinkte items verwijderen?`)) clearCompleted(props.id)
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
    <p
      v-else-if="list === null"
      class="hint"
    >
      Dit lijstje bestaat niet (meer). <RouterLink :to="{ name: 'lists' }">
        Naar alle lijstjes
      </RouterLink>
    </p>
    <template v-else>
      <header class="head">
        <div class="names">
          <component
            :is="title"
            class="list-name"
          >
            {{ listIcon(list.name) }} {{ list.name }}
          </component>
          <span class="hint">{{ subtitle(list) }}</span>
        </div>
        <RouterLink
          :to="{ name: 'list-settings', params: { id } }"
          class="btn small"
          aria-label="Instellingen van dit lijstje"
        >
          {{ embedded ? 'Instellingen' : '⚙' }}
        </RouterLink>
      </header>

      <form
        class="form add"
        @submit.prevent="submit"
      >
        <input
          ref="input"
          v-model="typed"
          class="input"
          type="text"
          maxlength="200"
          placeholder="Toevoegen…"
          aria-label="Nieuw item"
          autocomplete="off"
          enterkeyhint="done"
          role="combobox"
          :aria-expanded="suggestions.length > 0"
          @input="onType"
          @keydown="onKey"
        >
        <select
          v-if="list.stores_enabled && shops.length > 0"
          v-model="shop"
          class="input shop"
          aria-label="Winkel"
          @change="shopTouched = true"
        >
          <option value="">
            Geen winkel
          </option>
          <option
            v-for="option in shops"
            :key="option.id"
            :value="option.name"
          >
            {{ option.name }}
          </option>
        </select>
        <button
          type="submit"
          class="btn primary"
          :disabled="typed.trim() === ''"
        >
          {{ embedded ? 'Toevoegen' : '+' }}
        </button>
      </form>
      <ul
        v-if="suggestions.length > 0"
        class="suggest"
        role="listbox"
      >
        <li
          v-for="(name, index) in suggestions"
          :key="name"
        >
          <button
            type="button"
            role="option"
            :aria-selected="index === active"
            :class="{ on: index === active }"
            @click="pick(name)"
          >
            {{ name }}
          </button>
        </li>
      </ul>

      <section
        v-if="list.templates_enabled && templates.length > 0"
        aria-label="Snel toevoegen"
      >
        <h2>Snel toevoegen</h2>
        <div class="chips">
          <button
            v-for="template in templates"
            :key="template.id"
            type="button"
            class="chip"
            @click="useTemplate(template.items)"
          >
            {{ template.name }}
          </button>
        </div>
      </section>

      <p
        v-if="items.length === 0"
        class="hint"
      >
        Nog niets op dit lijstje.
      </p>
      <div class="groups">
        <section
          v-for="group in groups"
          :key="group.store ?? ''"
          :aria-label="group.store ?? 'Zonder winkel'"
        >
          <h2 v-if="groups.length > 1 || group.store !== null">
            {{ group.store ?? 'Zonder winkel' }}
          </h2>
          <ul class="list">
            <li
              v-for="item in group.items"
              :key="item.id"
              class="row"
            >
              <button
                type="button"
                class="tick"
                :aria-label="`${item.name} afvinken`"
                @click="setDone(item.id, true)"
              />
              <RouterLink
                :to="{ name: 'list-item', params: { id, item: item.id } }"
                class="grow item-link"
              >
                <span class="title">{{ item.name }}</span>
                <span
                  v-if="item.note || item.due_date"
                  class="meta"
                >{{ [item.due_date, item.note].filter(Boolean).join(' · ') }}</span>
              </RouterLink>
              <button
                type="button"
                class="btn small"
                :aria-label="`${item.name} omhoog`"
                @click="move(item, -1)"
              >
                ↑
              </button>
              <button
                type="button"
                class="btn small"
                :aria-label="`${item.name} omlaag`"
                @click="move(item, 1)"
              >
                ↓
              </button>
            </li>
          </ul>
        </section>
      </div>

      <section
        v-if="done.length > 0"
        aria-label="Afgevinkt"
      >
        <h2>
          Afgevinkt
          <button
            type="button"
            class="btn small"
            @click="clear"
          >
            Legen
          </button>
        </h2>
        <ul class="list">
          <li
            v-for="item in done"
            :key="item.id"
            class="row done"
          >
            <button
              type="button"
              class="tick on"
              :aria-label="`${item.name} weer openen`"
              @click="setDone(item.id, false)"
            />
            <RouterLink
              :to="{ name: 'list-item', params: { id, item: item.id } }"
              class="grow item-link"
            >
              <span class="title">{{ item.name }}</span>
              <span
                v-if="item.store"
                class="meta"
              >{{ item.store }}</span>
            </RouterLink>
          </li>
        </ul>
      </section>
    </template>
  </component>
</template>

<style scoped>
.head { display: flex; align-items: center; gap: 10px; }
.names { flex: 1; min-width: 0; }
.head .list-name { margin: 0; font-size: var(--text-xl); }
.add { flex-flow: row wrap; gap: 8px; }
.add .input { flex: 1 1 130px; min-width: 0; }
.add .shop { flex: 1 1 120px; }
.add .btn { flex: none; }
.suggest { margin: 0; padding: 4px; list-style: none; border: 1px solid var(--color-border); border-radius: var(--radius-md); background: var(--color-surface); }
.suggest button { width: 100%; padding: 10px; border: 0; background: none; text-align: left; font: inherit; border-radius: var(--radius-sm); }
.suggest button.on { background: var(--color-highlight); }
h2 { display: flex; align-items: center; justify-content: space-between; margin: 16px 0 6px; font-size: var(--text-base); }
.groups { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); align-items: start; column-gap: 24px; }
.chips { display: flex; flex-wrap: wrap; gap: 8px; }
.chip { padding: 8px 14px; border: 1px solid var(--color-border); border-radius: var(--radius-pill); background: var(--color-surface); font: inherit; }
.tick { width: 30px; height: 30px; flex: 0 0 30px; margin: 7px; border: 2px solid var(--color-text-muted); border-radius: 50%; background: none; }
.tick.on { background: var(--color-text-muted); }
.item-link { display: flex; flex-direction: column; justify-content: center; min-height: var(--target-min); color: inherit; text-decoration: none; min-width: 0; }
.row.done .title { text-decoration: line-through; color: var(--color-text-muted); }
.small { min-width: var(--target-min); }
</style>
