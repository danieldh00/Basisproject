<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink, RouterView, useRoute, useRouter } from 'vue-router'

import { ApiError } from '@/api/errors'
import { saveListOrder } from '@/api/lists'
import { provideEmbedded } from '@/pwa/embed'
import { listIcon } from '@/pwa/lists/icon'
import { subtitle } from '@/pwa/lists/project'
import { adopt, createList, loaded, startSync, stopSync, view } from '@/pwa/lists/store'
import { PANEL_FULL_SCREEN } from '@/router/scroll'

/**
 * Lijstjes on the desktop (ADR 0075): every list on the left, the opened one beside it. The panel shows the screens of the
 * phone app on the same local copy and write queue, so both apps always behave the same.
 */
const route = useRoute()
const router = useRouter()
provideEmbedded()

const name = ref('')
const error = ref<string | null>(null)
const lists = computed(() => view.value?.lists ?? [])
const selectedId = computed(() => (typeof route.params.id === 'string' ? route.params.id : null))
const panelOpen = computed(() => route.name !== 'lists')

onMounted(startSync)
onBeforeUnmount(stopSync)

/** A wide screen has room for a list right away, so it opens the first one; a phone starts with the overview. */
watch(
  () => (panelOpen.value ? undefined : lists.value[0]?.id),
  (first) => {
    const narrow = typeof window.matchMedia === 'function' && window.matchMedia(PANEL_FULL_SCREEN).matches
    if (first !== undefined && !narrow) void router.replace({ name: 'list', params: { id: first } })
  },
  { immediate: true },
)

function add(): void {
  const value = name.value.trim()
  if (value === '') return
  name.value = ''
  void router.push({ name: 'list', params: { id: createList(value) } })
}

async function move(id: string, by: -1 | 1): Promise<void> {
  const ids = lists.value.map((list) => list.id)
  const at = ids.indexOf(id)
  const to = at + by
  if (at < 0 || to < 0 || to >= ids.length) return
  ids.splice(to, 0, ...ids.splice(at, 1))
  error.value = null
  try {
    adopt(await saveListOrder(ids))
  } catch (e) {
    error.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
  }
}
</script>

<template>
  <div class="head">
    <h1>Lijstjes</h1>
  </div>
  <div
    class="layout"
    :class="{ 'with-panel': panelOpen }"
  >
    <section
      class="list-area"
      aria-label="Alle lijstjes"
    >
      <p
        v-if="!loaded"
        class="hint"
      >
        Lijstjes laden…
      </p>
      <p
        v-else-if="lists.length === 0"
        class="hint"
      >
        Nog geen lijstjes. Maak hieronder je eerste lijstje.
      </p>
      <ul
        v-else
        class="lists"
      >
        <li
          v-for="(list, index) in lists"
          :key="list.id"
          :class="{ selected: list.id === selectedId }"
        >
          <RouterLink
            :to="{ name: 'list', params: { id: list.id } }"
            class="list-link"
            :aria-current="list.id === selectedId ? 'true' : undefined"
          >
            <span
              class="icon"
              aria-hidden="true"
            >{{ listIcon(list.name) }}</span>
            <span class="text">
              <span class="name">{{ list.name }}</span>
              <span class="hint">{{ subtitle(list) }}</span>
            </span>
          </RouterLink>
          <span
            v-if="list.id === selectedId && lists.length > 1"
            class="order"
          >
            <button
              type="button"
              :disabled="index === 0"
              :aria-label="`${list.name} omhoog`"
              @click="move(list.id, -1)"
            >
              ↑
            </button>
            <button
              type="button"
              :disabled="index === lists.length - 1"
              :aria-label="`${list.name} omlaag`"
              @click="move(list.id, 1)"
            >
              ↓
            </button>
          </span>
        </li>
      </ul>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        Verplaatsen mislukt: {{ error }}
      </p>
      <form
        class="new"
        @submit.prevent="add"
      >
        <input
          v-model="name"
          class="input"
          type="text"
          maxlength="80"
          placeholder="Nieuw lijstje…"
          aria-label="Naam van het nieuwe lijstje"
        >
        <button
          type="submit"
          class="btn btn-secondary"
          :disabled="name.trim() === ''"
        >
          Toevoegen
        </button>
      </form>
    </section>

    <div
      v-if="panelOpen"
      class="panel-area card phone-screen"
    >
      <RouterLink
        v-if="route.name === 'list'"
        :to="{ name: 'lists' }"
        class="back to-overview"
      >
        ‹ Alle lijstjes
      </RouterLink>
      <RouterLink
        v-else
        :to="{ name: route.name === 'list-template-new' ? 'list-settings' : 'list', params: { id: selectedId } }"
        class="back"
      >
        ‹ {{ route.name === 'list-template-new' ? 'Terug naar instellingen' : 'Terug naar lijstje' }}
      </RouterLink>
      <RouterView :key="route.path" />
    </div>
  </div>
</template>

<style scoped>
.layout {
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.list-area {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-width: 0;
}

.lists {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.lists > li {
  display: flex;
  align-items: center;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

.lists > li.selected {
  border-color: var(--color-accent);
  box-shadow: 0 0 0 1px var(--color-accent);
}

.list-link {
  display: flex;
  flex: 1 1 auto;
  align-items: center;
  gap: 12px;
  min-width: 0;
  padding: 12px 16px;
  color: var(--color-text);
  text-decoration: none;
}

.icon {
  font-size: var(--text-xl);
}

.text {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.name {
  font-weight: 600;
  overflow-wrap: anywhere;
}

.order {
  display: flex;
  flex: none;
  padding-right: 8px;
}

.order button {
  width: 36px;
  height: var(--target-min);
  border: 0;
  background: none;
  color: var(--color-text-muted);
  font: inherit;
  cursor: pointer;
}

.order button:disabled {
  opacity: 0.35;
  cursor: default;
}

.new {
  display: flex;
  gap: 8px;
}

.new .input {
  flex: 1 1 auto;
  width: 100%;
  min-width: 0;
}

.back {
  display: inline-flex;
  align-items: center;
  align-self: flex-start;
  min-height: var(--target-min);
}

.panel-area {
  display: flex;
  flex-direction: column;
  gap: 8px;
  min-width: 0;
}

@media (width < 1024px) {
  .panel-area {
    padding: 14px;
  }
}

@media (width >= 1024px) {
  .layout.with-panel {
    display: grid;
    grid-template-columns: 340px minmax(0, 1fr);
    align-items: start;
  }

  .to-overview {
    display: none;
  }
}
</style>

<!-- The phone screens bring their own scoped styles but lean on the shared classes of `pwa.css`; these are their desktop
     counterparts, only inside the panel. -->
<style>
.phone-screen .page {
  display: flex;
  flex-direction: column;
  gap: 16px;
  min-width: 0;
}

.phone-screen .list {
  display: flex;
  flex-direction: column;
  margin: 0;
  padding: 0;
  list-style: none;
}

.phone-screen .row {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 48px;
  border-top: 1px solid var(--color-border);
}

.phone-screen .grow {
  flex: 1 1 auto;
  min-width: 0;
}

.phone-screen .title {
  font-weight: 500;
  overflow-wrap: anywhere;
}

.phone-screen .meta {
  color: var(--color-text-muted);
  font-size: var(--text-md);
}

.phone-screen .groups {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr));
  align-items: start;
  gap: 8px 32px;
}

.phone-screen .btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  align-self: flex-start;
  border: 1px solid var(--color-border-strong);
  background: var(--color-surface);
  color: var(--color-text);
  text-decoration: none;
  white-space: nowrap;
}

.phone-screen .btn.primary {
  border-color: var(--color-accent);
  background: var(--color-fill);
  color: var(--color-fill-text);
}

.phone-screen .btn:disabled {
  cursor: default;
}

.phone-screen .btn.small {
  padding: 0 12px;
}

.phone-screen .row .btn.small {
  border-color: transparent;
  color: var(--color-text-muted);
}

.phone-screen .form {
  gap: 12px;
}

.phone-screen .form.add {
  flex-flow: row wrap;
  gap: 8px;
}

.phone-screen .form.add .input {
  flex: 1 1 200px;
}

.phone-screen .form.add .shop {
  flex: 0 1 180px;
}

.phone-screen .page > .head {
  flex-wrap: wrap;
}

.phone-screen .form label {
  display: block;
}

.phone-screen .form label .input {
  display: block;
  width: 100%;
  margin-top: 4px;
  font-weight: 400;
}

.phone-screen textarea.input {
  padding: 10px 12px;
  resize: vertical;
}

.phone-screen .switch input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
}

.phone-screen .notice {
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--radius-sm);
  background: var(--color-highlight);
}
</style>
