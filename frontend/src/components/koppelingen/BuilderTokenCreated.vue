<script setup lang="ts">
import { computed, ref } from 'vue'

import { mcpConfig, type CreatedBuilderToken } from '@/api/builderTokens'

/**
 * The new bouwtoken, shown once (ADR 0034): the token itself and a ready-to-copy MCP configuration. After closing it
 * is gone for good; only the last four characters stay visible in the list.
 */
const props = defineProps<{ created: CreatedBuilderToken }>()
defineEmits<{ close: [] }>()

const config = computed(() => mcpConfig(props.created))
const copied = ref<'token' | 'config' | null>(null)

async function copy(what: 'token' | 'config'): Promise<void> {
  try {
    await navigator.clipboard.writeText(what === 'token' ? props.created.token : config.value)
    copied.value = what
  } catch {
    // The text stays visible to copy by hand.
  }
}

function selectAll(event: Event): void {
  const target = event.target
  if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement) target.select()
}
</script>

<template>
  <section
    class="created"
    role="status"
    aria-labelledby="bouwtoken-nieuw"
  >
    <h3 id="bouwtoken-nieuw">
      Bouwtoken voor {{ created.data.user_name }}
    </h3>
    <p class="status">
      Kopieer het nu: je ziet dit token maar één keer. Bewaar het als geheim (bijvoorbeeld in de instellingen van de
      geplande taak), nooit in een openbare repo.
    </p>

    <label for="bouwtoken-waarde">Token</label>
    <input
      id="bouwtoken-waarde"
      class="input mono"
      type="text"
      readonly
      :value="created.token"
      @focus="selectAll"
    >
    <button
      type="button"
      class="btn btn-secondary"
      @click="copy('token')"
    >
      {{ copied === 'token' ? 'Gekopieerd' : 'Token kopiëren' }}
    </button>

    <label for="bouwtoken-config">MCP-configuratie (.mcp.json)</label>
    <textarea
      id="bouwtoken-config"
      class="input mono"
      readonly
      rows="10"
      :value="config"
      @focus="selectAll"
    />
    <button
      type="button"
      class="btn btn-secondary"
      @click="copy('config')"
    >
      {{ copied === 'config' ? 'Gekopieerd' : 'Configuratie kopiëren' }}
    </button>

    <button
      type="button"
      class="btn btn-primary"
      @click="$emit('close')"
    >
      Ik heb het token bewaard
    </button>
  </section>
</template>

<style scoped>
.created {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 14px;
  border-radius: var(--radius-sm);
  outline: 2px solid var(--color-accent);
}

h3 {
  margin: 0;
  font-size: var(--text-base);
}

.status {
  margin: 0;
}

.mono {
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: var(--text-sm);
}

textarea.mono {
  resize: vertical;
  white-space: pre;
}
</style>
