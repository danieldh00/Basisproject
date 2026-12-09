<script setup lang="ts">
import { attachmentUrl, safeArtifactUrl, type ReportAttachment } from '@/api/reports'

/**
 * Mockup options large and side by side (design "Meldingen C"). "Kies deze optie" only while the question is open and
 * the user may choose (the reporter, or the owner).
 */
const props = defineProps<{ reportId: string; options: readonly ReportAttachment[]; canChoose: boolean; busy: boolean }>()
const emit = defineEmits<{ choose: [attachment: ReportAttachment] }>()
</script>

<template>
  <section
    class="options"
    aria-labelledby="options-heading"
  >
    <h3 id="options-heading">
      Opties
    </h3>
    <ul>
      <li
        v-for="option in props.options"
        :key="option.id"
        class="option"
      >
        <a
          :href="attachmentUrl(props.reportId, option.id)"
          target="_blank"
          rel="noopener noreferrer"
          class="image-link"
        >
          <img
            :src="attachmentUrl(props.reportId, option.id)"
            :alt="`Optie ${option.label ?? ''}: ${option.title ?? ''}`"
            :width="option.width"
            :height="option.height"
            loading="lazy"
          >
        </a>
        <p class="label">
          <strong>Optie {{ option.label }}</strong> {{ option.title }}
        </p>
        <a
          v-if="safeArtifactUrl(option.artifact_url)"
          :href="safeArtifactUrl(option.artifact_url) ?? undefined"
          target="_blank"
          rel="noopener noreferrer"
          class="artifact"
        >Bekijk het ontwerp op claude.ai</a>
        <button
          v-if="props.canChoose"
          type="button"
          class="btn btn-primary"
          :disabled="props.busy"
          @click="emit('choose', option)"
        >
          Kies deze optie
        </button>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.options {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

h3 {
  margin: 0;
  font-size: 1rem;
}

ul {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.option {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: 10px;
  background: var(--color-surface);
}

.image-link {
  display: block;
  border-radius: var(--radius-sm);
  overflow: hidden;
  background: var(--color-column);
}

img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 4 / 3;
  object-fit: contain;
}

.label {
  margin: 0;
  overflow-wrap: anywhere;
}

.artifact {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  font-size: 0.875rem;
}

.option .btn {
  margin-top: auto;
}
</style>
