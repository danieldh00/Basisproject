<script setup lang="ts">
import { computed, nextTick, onMounted, useTemplateRef, watch } from 'vue'
import { RouterLink, RouterView, useRoute } from 'vue-router'
import { isBuilder, isMember, isRecipes, session } from '@/session'

/**
 * Instellingen (ADR 0025): everything that is set up once lives here, apart from the daily screens.
 * A side menu on the left (on a narrow screen one row that scrolls sideways), the chosen part on the right with its own
 * list and side panel. Add a part here and as a child route of `/instellingen`.
 */
const parts = [
  { label: 'Koppelingen', hint: 'GitHub, Microsoft 365, bouwtokens', to: { name: 'koppelingen' } },
  { label: 'Bronnen', hint: 'Andere apps en hun tokens', to: { name: 'external-sources-manage' } },
  { label: 'Tags', hint: 'Namen en kleuren', to: { name: 'tags' } },
  { label: 'AI-koppeling', hint: 'Claude en andere AI-apps', to: { name: 'mcp-clients' } },
  { label: 'Gebruikers', hint: 'Wie welke projecten ziet', to: { name: 'users' } },
  { label: 'App', hint: 'Telefoon-app, onderdelen en rollen', to: { name: 'pwa-settings' } },
  { label: 'Maillog', hint: 'Verstuurde mails en fouten', to: { name: 'mail-log' } },
  { label: 'Versie', hint: 'Geïnstalleerd en nieuwste', to: { name: 'app-version' } },
  { label: 'Account en beveiliging', hint: 'Tweestaps, wachtwoord', to: { name: 'security' } },
] as const

// Without 2FA the guard only allows Account en beveiliging, so the other parts would just bounce back.
// A member or builder only has their own account here (ADR 0026).
const onlyAccount = computed(() => session.user?.two_factor_enabled === false || isMember.value || isBuilder.value || isRecipes.value)
const visibleParts = computed(() => (onlyAccount.value ? parts.filter((part) => part.to.name === 'security') : parts))

const route = useRoute()
const list = useTemplateRef<HTMLUListElement>('list')

/** The row of a narrow screen starts at the left; bring the open part into view. Only the row moves, never the page. */
function showActive(): void {
  const row = list.value
  const active = row?.querySelector<HTMLElement>('.active')
  if (row && active) row.scrollLeft = active.offsetLeft - (row.clientWidth - active.offsetWidth) / 2
}

watch(() => route.path, () => nextTick(showActive))
onMounted(() => {
  showActive()
  // The names are wider once the font is there.
  void (document as { fonts?: FontFaceSet }).fonts?.ready.then(showActive)
})
</script>

<template>
  <div class="settings">
    <nav
      class="settings-nav"
      aria-label="Instellingen"
    >
      <p class="eyebrow">
        Instellingen
      </p>
      <ul
        ref="list"
        data-layout-scroll-x
      >
        <li
          v-for="part in visibleParts"
          :key="part.label"
        >
          <!-- The parts are nested routes, so RouterLink marks a part active on its sub-pages too. On those it also
               says aria-current="page" (not RouterLink's default, which only marks the exact page): the part is
               where the owner is. -->
          <RouterLink
            v-slot="{ href, navigate, isActive }"
            :to="part.to"
            custom
          >
            <a
              :href="href"
              class="part"
              :class="{ active: isActive }"
              :aria-current="isActive ? 'page' : undefined"
              @click="navigate"
            >
              <span class="label">{{ part.label }}</span>
              <span class="hint">{{ part.hint }}</span>
            </a>
          </RouterLink>
        </li>
      </ul>
    </nav>
    <div class="settings-content">
      <RouterView />
    </div>
  </div>
</template>

<style scoped>
.settings {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 20px 28px;
}

.settings-nav {
  flex: 1 1 100%;
  min-width: 0;
}

.eyebrow {
  margin: 0 0 8px;
  color: var(--color-text-muted);
  font-size: var(--text-sm);
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

ul {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.part {
  display: flex;
  flex-direction: column;
  justify-content: center;
  min-height: var(--target-min);
  padding: 6px 12px;
  border-radius: var(--radius-sm);
  color: var(--color-text);
  text-decoration: none;
}

.part:hover {
  background: var(--color-column);
}

.part.active {
  background: var(--color-selected);
  box-shadow: var(--shadow-card);
}

.part.active .label {
  color: var(--color-accent);
}

.label {
  font-weight: 500;
}

.hint {
  color: var(--color-text-muted);
  font-size: var(--text-sm);
}

.settings-content {
  display: flex;
  flex-direction: column;
  gap: 16px;
  flex: 999 1 560px;
  min-width: 0;
}

/* Narrow screen: the parts as one row above the content that scrolls sideways, without the explanation. */
@media (width < 1024px) {
  .eyebrow,
  .hint {
    display: none;
  }

  ul {
    position: relative;
    flex-wrap: nowrap;
    margin: 0 calc(-1 * var(--space-page));
    padding: 4px var(--space-page);
    overflow-x: auto;
    scrollbar-width: none;
  }

  .part {
    white-space: nowrap;
  }
}

@media (width >= 1024px) {
  .settings-nav {
    flex: 0 0 220px;
    position: sticky;
    top: 16px;
  }

  ul {
    flex-direction: column;
  }
}
</style>
