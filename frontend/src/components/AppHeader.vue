<script setup lang="ts">
import { RouterLink, useRoute, useRouter } from 'vue-router'

import SearchBox from '@/components/search/SearchBox.vue'
import { useSubmit } from '@/composables/useSubmit'
import { computed } from 'vue'

import { isBuilder, isMember, session, signOut } from '@/session'

interface NavItem {
  label: string
  to: { name: string }
  /** Also active on these sub-paths (routes that are no child of the item's route). */
  prefix?: string
}

/** Main navigation. Add an item here when a feature adds a top-level route. */
const items: readonly NavItem[] = [
  { label: 'Overzicht', to: { name: 'home' } },
  { label: 'Projecten', to: { name: 'projects' } },
  { label: 'Ideeën', to: { name: 'ideas' } },
  { label: 'Meldingen', to: { name: 'reports' } },
  // The collection screens are no child route of the overview, so this item is also active on its sub-paths.
  { label: 'Bronnen', to: { name: 'external-sources' }, prefix: '/bronnen/' },
  // Koppelingen, bron-instellingen and account security live under Instellingen (ADR 0025), with its own side menu.
  { label: 'Instellingen', to: { name: 'settings' }, prefix: '/instellingen/' },
]

/** A member sees only Projecten, Meldingen and their own account (ADR 0026, ADR 0029). */
const visibleItems = computed(() =>
  isBuilder.value
    ? [{ label: 'Account', to: { name: 'security' }, prefix: '/instellingen/' }]
    : isMember.value
    ? [
        { label: 'Projecten', to: { name: 'projects' } },
        { label: 'Meldingen', to: { name: 'reports' } },
        { label: 'Account', to: { name: 'security' }, prefix: '/instellingen/' },
      ]
    : items,
)

const router = useRouter()
const route = useRoute()

function activeByPrefix(item: NavItem): boolean {
  return item.prefix !== undefined && route.path.startsWith(item.prefix)
}

const { busy, error, run } = useSubmit()

/** Only leaves the page once the server ended the session; otherwise says so (no false sense of safety). */
async function onSignOut(): Promise<void> {
  const ok = await run(() => signOut())
  if (ok) await router.replace({ name: 'login' })
}
</script>

<template>
  <header class="app-header">
    <span class="brand">Dashboard</span>
    <SearchBox v-if="session.user && !isMember && !isBuilder" />
    <nav
      v-if="session.user"
      aria-label="Hoofdmenu"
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
            {{ item.label }}
          </RouterLink>
        </li>
        <li>
          <button
            class="nav-link sign-out"
            type="button"
            :disabled="busy"
            @click="onSignOut"
          >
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
  max-width: var(--content-max);
  margin: 0 auto;
  padding: 16px var(--space-page) 0;
}

.brand {
  flex: 1 1 auto;
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  font-weight: 700;
  font-size: 1.125rem;
}

ul {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.nav-link {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  padding: 0 14px;
  border-radius: var(--radius-pill);
  color: var(--color-text-muted);
  text-decoration: none;
}

.nav-link.router-link-active {
  background: var(--color-inverse-bg);
  color: var(--color-inverse-text);
  font-weight: 500;
}

.sign-out-error {
  flex-basis: 100%;
  margin: 0;
}

.sign-out {
  border: 0;
  background: none;
  font: inherit;
  cursor: pointer;
}
</style>
