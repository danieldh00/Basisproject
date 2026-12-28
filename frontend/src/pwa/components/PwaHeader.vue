<script setup lang="ts">
import { computed, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'

import { session, signOut as endSession } from '@/session'
import { theme, toggleTheme } from '@/theme'

import { clientFor } from '../client'
import { endPushOnSignOut } from '../push'
import { resetConfig } from '../state'
import { clearCachedData } from '../updates'

/**
 * Fixed header: back arrow on detail screens, the logo (= start screen), the screen title and an avatar with the
 * initials that opens a small menu with the light mode and sign-out.
 */
const route = useRoute()
const router = useRouter()
const menuOpen = ref(false)
const error = ref<string | null>(null)

const initials = computed(() => {
  const words = (session.user?.name ?? '').split(/\s+/).filter((word) => word !== '')
  const letters = words.length > 1 ? [words[0], words[words.length - 1]] : [words[0]]
  return letters.map((word) => word?.charAt(0).toUpperCase() ?? '').join('') || '?'
})

function back(): void {
  const parent = route.name === 'report' ? 'reports' : route.meta.part === 'recipes' ? 'recipes' : 'projects'
  if (window.history.state && typeof window.history.state === 'object' && 'back' in window.history.state && window.history.state.back) router.back()
  else void router.push({ name: parent })
}

async function signOut(): Promise<void> {
  error.value = null
  await endPushOnSignOut()
  try {
    await endSession(clientFor(null))
  } catch {
    error.value = 'Uitloggen mislukt. Controleer je verbinding.'
    return
  }
  resetConfig()
  await clearCachedData()
  menuOpen.value = false
  await router.replace({ name: 'login' })
}
</script>

<template>
  <header class="head">
    <button
      v-if="route.meta.detail === true"
      type="button"
      class="icon-btn"
      aria-label="Terug"
      @click="back"
    >
      <svg
        viewBox="0 0 24 24"
        width="24"
        height="24"
        aria-hidden="true"
      ><path
        d="M15 5l-7 7 7 7"
        fill="none"
        stroke="currentColor"
        stroke-width="2.2"
        stroke-linecap="round"
        stroke-linejoin="round"
      /></svg>
    </button>
    <RouterLink
      :to="{ name: 'start' }"
      class="logo"
      aria-label="Naar het startscherm"
    >
      <img
        src="/icon.svg"
        alt=""
        width="28"
        height="28"
      >
    </RouterLink>
    <span class="screen">{{ route.meta.title ?? '' }}</span>
    <button
      type="button"
      class="avatar"
      :aria-expanded="menuOpen"
      aria-haspopup="true"
      aria-label="Account"
      @click="menuOpen = !menuOpen"
    >
      {{ initials }}
    </button>
    <div
      v-if="menuOpen"
      class="menu"
      role="group"
      aria-label="Account"
    >
      <p class="name">
        {{ session.user?.name }}
      </p>
      <p class="hint">
        {{ session.user?.email }}
      </p>
      <p
        v-if="error"
        class="form-error"
        role="alert"
      >
        {{ error }}
      </p>
      <button
        type="button"
        class="btn"
        @click="toggleTheme"
      >
        {{ theme === 'light' ? 'Donkere modus' : 'Lichte modus' }}
      </button>
      <button
        type="button"
        class="btn"
        @click="signOut"
      >
        Uitloggen
      </button>
    </div>
  </header>
</template>

<style scoped>
.head {
  position: absolute;
  z-index: 30;
  top: 0;
  left: var(--rail);
  right: 0;
  display: flex;
  align-items: center;
  gap: 8px;
  height: calc(var(--header-h) + var(--safe-top));
  padding: var(--safe-top) 12px 0;
  background: color-mix(in srgb, var(--color-bg) 90%, transparent);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  border-bottom: 1px solid var(--color-border);
}

.icon-btn {
  display: grid;
  place-items: center;
  width: var(--target-min);
  height: var(--target-min);
  margin-left: -8px;
  border: 0;
  background: transparent;
  color: var(--color-text);
}

.logo {
  display: grid;
  place-items: center;
  width: var(--target-min);
  height: var(--target-min);
}

.logo img {
  border-radius: var(--radius-xs);
}

.screen {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.avatar {
  width: 38px;
  height: 38px;
  border: 0;
  border-radius: 50%;
  background: var(--color-fill);
  color: var(--color-fill-text);
  font: inherit;
  font-size: var(--text-sm);
  font-weight: 700;
}

.menu {
  position: absolute;
  top: calc(var(--header-h) + var(--safe-top) + 6px);
  right: 12px;
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 220px;
  max-width: calc(100% - 24px);
  padding: 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  box-shadow: var(--shadow-float);
}

.name {
  font-weight: 600;
}
</style>
