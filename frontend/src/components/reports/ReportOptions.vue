<script setup lang="ts">
import ImageLightbox from './ImageLightbox.vue'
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
        <ImageLightbox
          :src="attachmentUrl(props.reportId, option.id)"
          :alt="`Optie ${option.label ?? ''}: ${option.title ?? ''}`"
          :width="option.width"
          :height="option.height"
        />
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
  font-size: var(--text-base);
}

ul {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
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
  border-radius: var(--radius-sm);
  background: var(--color-surface);
}

.label {
  margin: 0;
  overflow-wrap: anywhere;
}

.artifact {
  display: inline-flex;
  align-items: center;
  min-height: var(--target-min);
  font-size: var(--text-md);
}

.option .btn {
  margin-top: auto;
}
</style>
