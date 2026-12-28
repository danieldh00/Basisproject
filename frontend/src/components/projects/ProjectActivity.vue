<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'

import { fetchActivity, liveVersion, openPullsText, snapshotTruncatedLabels, type ProjectActivity } from '@/api/activity'
import { ApiError } from '@/api/errors'
import { githubSyncErrorLabels } from '@/api/projects'
import { formatDateTime } from '@/format'

import CiBadge from './CiBadge.vue'

/**
 * "Activiteit op GitHub" in the side panel (design B, ADR 0022): CI on the default branch, live version, latest
 * commits and open pull requests. Read-only; the queue refreshes it every 10 minutes and on "Nu synchroniseren".
 * A part without permission says so and points to Koppelingen, where the owner accepts the missing permission.
 */
const props = defineProps<{ projectId: string; issueSyncAt?: string | null }>()
const emit = defineEmits<{ loaded: [activity: ProjectActivity] }>()

const activity = ref<ProjectActivity | null>(null)
const loading = ref(true)
const loadError = ref<string | null>(null)

const version = computed(() => (activity.value === null ? null : liveVersion(activity.value)))
/** A GitHub release links to /releases/tag/; a version from a manifest file (no releases) links to /blob/. */
const fromRelease = computed(() => /^https:\/\/github\.com\/[^/]+\/[^/]+\/releases\/tag\//.test(activity.value?.release_url ?? ''))

function unavailable(part: ProjectActivity['unavailable'][number]): boolean {
  return activity.value?.unavailable.includes(part) ?? false
}

// After "Nu synchroniseren" the fetch runs in its own queue job: poll briefly until it has run.
// `issueSyncAt` is the last run of the issue sync, an approximation of that click: a scheduled issue sync
// (every 5 minutes) can also trigger a short poll that finds nothing new. Harmless: at most 10 GETs in 20 s.
const POLL_MS = 2000
const POLL_TRIES = 10
const RECENT_MS = 60_000
let pollTimer: ReturnType<typeof setTimeout> | undefined

function waitingForSync(current: ProjectActivity | null): boolean {
  if (!props.issueSyncAt) return false
  const requested = Date.parse(props.issueSyncAt)
  if (Number.isNaN(requested) || Date.now() - requested > RECENT_MS) return false
  // The activity job is queued in the same request as the issue sync; allow for the order of the two jobs.
  return current?.attempted_at == null || Date.parse(current.attempted_at) < requested - RECENT_MS / 2
}

async function load(triesLeft: number): Promise<void> {
  try {
    activity.value = await fetchActivity(props.projectId)
    loadError.value = null
    if (activity.value !== null) emit('loaded', activity.value)
  } catch (e) {
    loadError.value = e instanceof ApiError ? e.userMessage : 'Onbekende fout'
    return
  } finally {
    loading.value = false
  }
  if (triesLeft > 0 && waitingForSync(activity.value)) {
    pollTimer = setTimeout(() => void load(triesLeft - 1), POLL_MS)
  }
}

onMounted(() => load(POLL_TRIES))
onBeforeUnmount(() => {
  clearTimeout(pollTimer)
})
</script>

<template>
  <section
    class="activity"
    aria-labelledby="activiteit-titel"
  >
    <h3 id="activiteit-titel">
      Activiteit op GitHub
    </h3>
    <p
      v-if="loading"
      class="hint"
    >
      Activiteit laden…
    </p>
    <p
      v-else-if="loadError"
      class="form-error"
    >
      {{ loadError }}
    </p>
    <template v-else-if="activity === null || activity.fetched_at === null">
      <p
        v-if="activity?.error"
        class="form-error"
      >
        {{ githubSyncErrorLabels[activity.error] }}
      </p>
      <p class="hint">
        Nog niet opgehaald. Dat gebeurt binnen 10 minuten, of meteen met "Nu synchroniseren".
      </p>
    </template>
    <template v-else>
      <p
        v-if="activity.error"
        class="form-error"
      >
        {{ githubSyncErrorLabels[activity.error] }}
      </p>
      <div class="facts">
        <div class="fact">
          <span class="label">CI op {{ activity.default_branch ?? 'de hoofdbranch' }}</span>
          <span v-if="unavailable('ci')">Geen toegang</span>
          <template v-else-if="activity.ci_state !== null">
            <CiBadge :state="activity.ci_state" />
            <a
              v-if="activity.ci_url"
              :href="activity.ci_url"
              target="_blank"
              rel="noopener noreferrer"
            >Run bekijken</a>
          </template>
          <span v-else>Onbekend</span>
        </div>
        <div class="fact">
          <span class="label">Live versie</span>
          <span v-if="unavailable('release')">Geen toegang</span>
          <template v-else-if="version !== null && activity.release_url">
            <a
              class="version"
              :href="activity.release_url"
              target="_blank"
              rel="noopener noreferrer"
            >{{ activity.release_tag }}</a>
            <span class="meta">
              <template v-if="activity.release_at">{{ fromRelease ? 'release' : 'versie' }} {{ formatDateTime(activity.release_at) }}</template>
              <template v-if="(activity.commits_since_release ?? 0) > 0"> · {{ activity.commits_since_release }} commits erna</template>
            </span>
          </template>
          <span v-else>Geen release of versie gevonden</span>
        </div>
      </div>

      <div>
        <h4>Laatste commits</h4>
        <p
          v-if="unavailable('commits')"
          class="hint"
        >
          Geen toegang.
        </p>
        <ul v-else-if="activity.commits.length > 0">
          <li
            v-for="commit in activity.commits"
            :key="commit.sha"
          >
            <a
              :href="commit.url"
              target="_blank"
              rel="noopener noreferrer"
            >{{ commit.message }}</a>
            <span class="meta">{{ commit.author ?? 'onbekend' }} · {{ formatDateTime(commit.at) }}</span>
          </li>
        </ul>
        <p
          v-else
          class="hint"
        >
          Geen commits.
        </p>
      </div>

      <div>
        <h4>Open pull requests<template v-if="activity.open_pulls !== null"> · {{ openPullsText(activity.open_pulls) }}</template></h4>
        <p
          v-if="unavailable('pulls')"
          class="hint"
        >
          Geen toegang.
        </p>
        <ul v-else-if="activity.pulls.length > 0">
          <li
            v-for="pull in activity.pulls"
            :key="pull.number"
          >
            <a
              :href="pull.url"
              target="_blank"
              rel="noopener noreferrer"
            >#{{ pull.number }} {{ pull.title }}</a>
            <span class="meta">{{ pull.draft ? 'concept · ' : '' }}{{ pull.author ?? 'onbekend' }} · {{ formatDateTime(pull.at) }}</span>
          </li>
        </ul>
        <p
          v-else
          class="hint"
        >
          Geen open pull requests.
        </p>
      </div>

      <p
        v-if="activity.unavailable.length > 0"
        class="hint"
      >
        Voor de onderdelen zonder toegang mist de GitHub App een leesrecht. Accepteer het onder
        <RouterLink :to="{ name: 'koppelingen' }">
          Koppelingen
        </RouterLink>.
      </p>
      <div>
        <h4>Context voor Claude</h4>
        <p
          v-if="activity.repo_snapshot === null"
          class="hint"
        >
          Nog niet gelezen. Dat gebeurt binnen 10 minuten.
        </p>
        <template v-else>
          <p class="hint">
            {{ activity.repo_snapshot.feature_count ?? 0 }} features in docs/features<template v-if="activity.repo_snapshot.fetched_at">, gelezen {{ formatDateTime(activity.repo_snapshot.fetched_at) }}</template>.
            <template v-if="(activity.repo_snapshot.feature_count ?? 0) === 0">
              Zonder die map leest Claude alleen README, STAND en paden.
            </template>
          </p>
          <p
            v-if="activity.repo_snapshot.truncated"
            class="form-error"
          >
            Onvolledig: {{ activity.repo_snapshot.truncated_reason ? snapshotTruncatedLabels[activity.repo_snapshot.truncated_reason] : 'een deel is weggelaten' }}.
          </p>
          <p
            v-if="activity.repo_snapshot.error"
            class="form-error"
          >
            {{ githubSyncErrorLabels[activity.repo_snapshot.error] }}
          </p>
        </template>
      </div>

      <p
        v-if="activity.fetched_at"
        class="hint"
      >
        Bijgewerkt {{ formatDateTime(activity.fetched_at) }}, elke 10 minuten automatisch.
      </p>
    </template>
  </section>
</template>

<style scoped>
.activity {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3,
h4 {
  margin: 0;
}

h3 {
  font-size: var(--text-base);
}

h4 {
  margin-bottom: 4px;
  font-size: var(--text-md);
}

.facts {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 10px;
}

.fact {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
  padding: 10px 12px;
  border-radius: var(--radius-sm);
  background: var(--color-bg);
  min-width: 0;
  overflow-wrap: anywhere;
}

.label,
.meta {
  font-size: var(--text-xs);
  color: var(--color-text-muted);
}

.version {
  font-weight: 600;
}

ul {
  margin: 0;
  padding: 0;
  list-style: none;
}

li {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 8px 0;
  border-top: 1px solid var(--color-border);
  overflow-wrap: anywhere;
}

a {
  color: inherit;
}
</style>
