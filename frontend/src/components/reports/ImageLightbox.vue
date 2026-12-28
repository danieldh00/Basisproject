<script setup lang="ts">
import { nextTick, ref } from 'vue'

/**
 * An image that opens full size in a dialog on click (also by keyboard). The dialog closes on Escape, on the close
 * button or a click outside the image; it is a native `<dialog>`, so focus and the backdrop come for free.
 */
const props = defineProps<{ src: string; alt: string; width?: number | null; height?: number | null }>()

const dialog = ref<HTMLDialogElement | null>(null)

async function open(): Promise<void> {
  dialog.value?.showModal()
  await nextTick()
}

function onBackdrop(event: MouseEvent): void {
  if (event.target === dialog.value) dialog.value?.close()
}
</script>

<template>
  <button
    type="button"
    class="thumb"
    :aria-label="`${props.alt} (vergroten)`"
    @click="open"
  >
    <img
      :src="props.src"
      :alt="props.alt"
      :width="props.width ?? undefined"
      :height="props.height ?? undefined"
      loading="lazy"
    >
  </button>
  <dialog
    ref="dialog"
    class="lightbox"
    :aria-label="props.alt"
    @click="onBackdrop"
  >
    <img
      :src="props.src"
      :alt="props.alt"
    >
    <button
      type="button"
      class="btn lightbox-close"
      @click="dialog?.close()"
    >
      Sluiten
    </button>
  </dialog>
</template>

<style scoped>
.thumb {
  display: block;
  width: 100%;
  padding: 0;
  border: 0;
  background: none;
  cursor: zoom-in;
}

.thumb img {
  display: block;
  width: 100%;
  height: auto;
}

.lightbox {
  max-width: 96vw;
  max-height: 96vh;
  padding: 12px;
  border: 0;
  border-radius: var(--radius-sm);
  background: var(--color-surface);
  overflow: auto;
}

.lightbox::backdrop {
  background: var(--color-backdrop);
}

.lightbox img {
  display: block;
  max-width: 100%;
  height: auto;
}

.lightbox-close {
  margin-top: 10px;
}
</style>
