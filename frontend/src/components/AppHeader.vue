<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { fetchWaitingCount } from '@/api/reports'
import { partIcons } from '@/components/icons'
import SearchBox from '@/components/search/SearchBox.vue'
import { useSubmit } from '@/composables/useSubmit'
import { endPushOnSignOut } from '@/pwa/push'
import { clearCachedData } from '@/pwa/updates'

import { isBuilder, isMember, isRecipes, session, signOut } from '@/session'
import { theme, toggleTheme } from '@/theme'

interface NavItem {
  label: string
  icon: string
  to: { name: string }
  /** Also active on these sub-paths (routes that are no child of the item's route). */
  prefix?: string
}

/** Main navigation. Add an item here when a feature adds a top-level route. */
const items: readonly NavItem[] = [
  // Lijstjes has a button on the start screen instead of its own menu item, so Overzicht stays lit there.
  { label: 'Overzicht', icon: partIcons.home, to: { name: 'home' }, prefix: '/lijstjes' },
  { label: 'Projecten', icon: partIcons.projects, to: { name: 'projects' } },
  { label: 'Ideeën', icon: partIcons.ideas, to: { name: 'ideas' } },
  { label: 'Taken', icon: partIcons.tasks, to: { name: 'reports' } },
  { label: 'Status', icon: partIcons.monitors, to: { name: 'monitors' } },
  // The collection screens are no child route of the overview, so this item is also active on its sub-paths.
  { label: 'Bronnen', icon: partIcons.sources, to: { name: 'external-sources' }, prefix: '/bronnen/' },
  // Koppelingen, bron-instellingen and account security live under Instellingen (ADR 0025), with its own side menu.
  { label: 'Instellingen', icon: partIcons.settings, to: { name: 'settings' }, prefix: '/instellingen/' },
]

/** A member sees only Projecten, Taken and their own account (ADR 0026, ADR 0029). */
const visibleItems = computed(() =>
  isBuilder.value || isRecipes.value
    ? [{ label: 'Account', icon: partIcons.account, to: { name: 'security' }, prefix: '/instellingen/' }]
    : isMember.value
    ? [
        { label: 'Projecten', icon: partIcons.projects, to: { name: 'projects' } },
        { label: 'Taken', icon: partIcons.tasks, to: { name: 'reports' } },
        { label: 'Status', icon: partIcons.monitors, to: { name: 'monitors' } },
        { label: 'Account', icon: partIcons.account, to: { name: 'security' }, prefix: '/instellingen/' },
      ]
    : items,
)

const router = useRouter()
const route = useRoute()

/**
 * Phone (< 720 px, ADR 0032): the menu folds behind a "Menu" button, so the screen starts with content instead of
 * three rows of links. On wider screens the button is hidden by CSS and the menu is always shown.
 */
const menuOpen = ref(false)
const toggleButton = useTemplateRef<HTMLButtonElement>('toggle')

/** Escape closes the unfolded menu and puts the focus back on its button (disclosure pattern). */
async function closeMenu(): Promise<void> {
  if (!menuOpen.value) return
  menuOpen.value = false
  await nextTick()
  toggleButton.value?.focus()
}

watch(
  () => route.fullPath,
  () => (menuOpen.value = false),
)

/** Label of the current main-menu item, shown on the folded menu button so it is clear which screen is open. */
const currentLabel = computed(
  () => visibleItems.value.find((item) => activeByPrefix(item) || route.matched.some((r) => r.name === item.to.name))?.label,
)

function activeByPrefix(item: NavItem): boolean {
  return item.prefix !== undefined && route.path.startsWith(item.prefix)
}

/**
 * Number of reports with an open question for the signed-in user (ADR 0035). Refreshed on every navigation and when the
 * window gets the focus back, so an answered question disappears without a reload. A failed request keeps the last
 * value: the counter is a hint, the inbox itself stays the source.
 */
const waitingCount = ref(0)
/** Request counter: only the newest request may set the value (navigation and focus can overlap). */
let waitingRequest = 0

async function refreshWaiting(): Promise<void> {
  const request = ++waitingRequest
  // Without 2FA the server refuses everything but the account itself.
  if (!session.user?.two_factor_enabled || isBuilder.value || isRecipes.value) {
    waitingCount.value = 0
    return
  }
  try {
    const count = await fetchWaitingCount()
    if (request === waitingRequest) waitingCount.value = count
  } catch {
    // Keep the last value; the inbox shows the truth.
  }
}

// Separate sources: one getter with an array would also fire when only the user object was replaced.
watch([() => route.fullPath, () => session.user?.id, () => session.user?.two_factor_enabled], () => void refreshWaiting(), { immediate: true })
function onWindowFocus(): void {
  void refreshWaiting()
}

onMounted(() => {
  window.addEventListener('focus', onWindowFocus)
})
onBeforeUnmount(() => {
  window.removeEventListener('focus', onWindowFocus)
})

const { busy, error, run } = useSubmit()

/** Only leaves the page once the server ended the session; otherwise says so (no false sense of safety). */
async function onSignOut(): Promise<void> {
  const ok = await run(async () => {
    await endPushOnSignOut()
    await signOut()
  })
  if (!ok) return
  // Same as in the phone app: the local copy of the lists does not stay behind in the browser.
  await clearCachedData()
  await router.replace({ name: 'login' })
}
</script>

<template>
  <header class="app-header">
    <span class="brand">
      <img
        src="/icon.svg"
        alt=""
        width="44"
        height="44"
      >
      <span class="brand-name">Dashboard</span>
    </span>
    <button
      v-if="session.user"
      ref="toggle"
      type="button"
      class="btn btn-secondary menu-toggle"
      aria-controls="hoofdmenu"
      :aria-expanded="menuOpen"
      @click="menuOpen = !menuOpen"
      @keydown.esc="closeMenu"
    >
      <span aria-hidden="true">{{ menuOpen ? '✕' : '☰' }}</span>
      Menu<template v-if="currentLabel && !menuOpen">: {{ currentLabel }}</template>
    </button>
    <SearchBox v-if="session.user && !isMember && !isBuilder && !isRecipes" />
    <nav
      v-if="session.user"
      id="hoofdmenu"
      aria-label="Hoofdmenu"
      :class="{ open: menuOpen }"
      @keydown.esc="closeMenu"
    >
      <ul>
        <li
          v-for="item in visibleItems"
          :key="item.label"
        >
          <RouterLink
            :to="item.to"
            class="nav-link"
            :class="{ 'router-link-active': activeByPrefix(item) }"
          >
            <svg
              class="nav-icon"
              aria-hidden="true"
              viewBox="0 0 24 24"
            ><path :d="item.icon" /></svg>
            {{ item.label }}
            <template v-if="item.to.name === 'reports' && waitingCount > 0">
              <span
                class="nav-badge"
                aria-hidden="true"
              >{{ waitingCount }}</span>
              <span class="visually-hidden">({{ waitingCount === 1 ? '1 vraag wacht' : `${waitingCount} vragen wachten` }} op jou)</span>
            </template>
          </RouterLink>
        </li>
        <li>
          <button
            class="nav-link action"
            type="button"
            @click="toggleTheme"
          >
            <svg
              class="nav-icon"
              aria-hidden="true"
              viewBox="0 0 24 24"
            ><path :d="theme === 'light' ? partIcons.moon : partIcons.sun" /></svg>
            {{ theme === 'light' ? 'Donker' : 'Licht' }}<span class="visually-hidden">, {{ theme === 'light' ? 'donkere modus' : 'lichte modus' }} aanzetten</span>
          </button>
        </li>
        <li>
          <button
            class="nav-link action"
            type="button"
            :disabled="busy"
            @click="onSignOut"
          >
            <svg
              class="nav-icon"
              aria-hidden="true"
              viewBox="0 0 24 24"
            ><path :d="partIcons.signOut" /></svg>
            Uitloggen
          </button>
        </li>
      </ul>
    </nav>
    <p
      v-if="error"
      class="form-error sign-out-error"
      role="alert"
    >
      Uitloggen mislukt: {{ error }}
    </p>
  </header>
</template>

<style scoped>
.app-header {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 24px;
  padding: 16px var(--space-page) 0;
}

.brand {
  flex: 1 1 auto;
  display: inline-flex;
  align-items: center;
  gap: 12px;
  min-height: var(--target-min);
  font-weight: 700;
  font-size: var(--text-lg);
}

/* With a menu the logo is enough; the name is for the sign-in page. */
.app-header:has(nav) .brand-name {
  display: none;
}

.brand img {
  display: block;
  border-radius: var(--radius-sm);
}

ul {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.nav-link {
  position: relative;
  display: inline-flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: var(--target-min);
  padding: 0 14px;
  border-radius: var(--radius-sm);
  color: var(--color-text-muted);
  text-decoration: none;
}

.nav-link:hover {
  color: var(--color-text);
}

.nav-icon {
  flex: none;
  width: 22px;
  height: 22px;
  fill: none;
  stroke: currentcolor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.nav-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 1.5em;
  height: 1.5em;
  padding: 0 5px;
  border-radius: var(--radius-pill);
  background: var(--color-lit);
  color: var(--color-lit-text);
  font-size: var(--text-xs);
  font-weight: 700;
}

.nav-link.router-link-active {
  background: var(--color-selected);
  box-shadow: var(--shadow-card);
  color: var(--color-accent);
  font-weight: 500;
}

.action {
  border: 0;
  background: none;
  font: inherit;
  cursor: pointer;
}

.sign-out-error {
  flex-basis: 100%;
  margin: 0;
}

.menu-toggle {
  display: none;
}

/*
 * From 720 px: a rail on the left. The header itself has no box, its parts are placed in the grid of App.vue: logo and menu in
 * the first column, search and a message above the screen.
 */
@media (width >= 720px) {
  .app-header:has(nav) {
    display: contents;
  }

  .app-header:has(nav) .brand {
    grid-row: 1;
    grid-column: 1;
    justify-self: center;
    padding: 16px 0 12px;
  }

  .app-header:has(nav) .search-box {
    grid-row: 1;
    grid-column: 2;
    align-self: start;
    width: min(420px, 100% - 12px - var(--space-page));
    margin: 16px 0 0 12px;
  }

  .sign-out-error {
    grid-row: 2;
    grid-column: 2;
    padding-left: 12px;
  }

  nav {
    position: sticky;
    top: 12px;
    grid-row: 2 / span 2;
    grid-column: 1;
    align-self: start;
    max-height: calc(100dvh - 24px);
    padding: 3px 10px;
    overflow: hidden auto;
    scrollbar-width: none;
  }

  .nav-link {
    flex-direction: column;
    justify-content: center;
    gap: 4px;
    min-height: 60px;
    padding: 0 2px;
    border-radius: var(--radius-sm);
    font-size: var(--text-xs);
    font-weight: 500;
    text-align: center;
  }

  .nav-badge {
    position: absolute;
    top: 5px;
    right: 18px;
  }
}

/* Phone (ADR 0032): brand and menu button on one row, search under it, the menu folds open as a full-width list. */
@media (width < 720px) {
  .app-header {
    gap: 12px;
    padding-top: 12px;
  }

  .menu-toggle {
    display: inline-flex;
  }

  nav {
    display: none;
    flex-basis: 100%;
    order: 4;
  }

  nav.open {
    display: block;
  }

  ul {
    gap: 2px;
    padding: 6px;
    border: 1px solid var(--color-border);
    border-radius: var(--radius-md);
    background: var(--color-surface);
  }
}
</style>
