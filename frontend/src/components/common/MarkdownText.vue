<script setup lang="ts">
import { computed, h, type VNode } from 'vue'

import { parseMarkdown, type Inline } from '@/markdown'

import TaggedText from './TaggedText.vue'

/** Renders report/task text as markdown. Output is built from VNodes (text only): no v-html, no raw HTML (ADR 0042). `tags` (@name, ADR 0088) are highlighted. */
const props = withDefaults(defineProps<{ text: string; tags?: readonly string[] }>(), { tags: () => [] })

const blocks = computed(() => parseMarkdown(props.text))

function inline(nodes: Inline[]): (VNode | string)[] {
  return nodes.map((node) => {
    switch (node.type) {
      case 'text': return props.tags.length === 0 ? node.text : h(TaggedText, { text: node.text, tags: props.tags })
      case 'code': return h('code', node.text)
      case 'strong': return h('strong', inline(node.children))
      case 'em': return h('em', inline(node.children))
      case 'link': return h('a', { href: node.href, target: '_blank', rel: 'noopener noreferrer' }, inline(node.children))
    }
  })
}

const Render = () =>
  blocks.value.map((block) => {
    switch (block.type) {
      case 'heading': return h(`h${String(block.level)}`, inline(block.children))
      case 'paragraph': return h('p', inline(block.children))
      case 'code': return h('pre', h('code', block.text))
      case 'list': return h(block.ordered ? 'ol' : 'ul', block.items.map((item) => h('li', inline(item))))
    }
  })

</script>

<template>
  <div class="markdown">
    <Render />
  </div>
</template>

<style scoped>
.markdown {
  overflow-wrap: anywhere;
}

.markdown :deep(> :first-child) { margin-top: 0; }
.markdown :deep(> :last-child) { margin-bottom: 0; }
.markdown :deep(p), .markdown :deep(ul), .markdown :deep(ol), .markdown :deep(pre) { margin: 0 0 8px; }
.markdown :deep(p) { white-space: pre-wrap; }
.markdown :deep(h3), .markdown :deep(h4), .markdown :deep(h5) { margin: 12px 0 4px; font-size: var(--text-base); }
.markdown :deep(ul), .markdown :deep(ol) { padding-left: 1.4em; }
.markdown :deep(code) { font-family: ui-monospace, monospace; font-size: 0.9em; background: var(--color-code); padding: 0 4px; border-radius: var(--radius-xs); }
.markdown :deep(pre) { overflow-x: auto; padding: 8px; background: var(--color-code); border-radius: var(--radius-xs); }
.markdown :deep(pre code) { background: none; padding: 0; }
</style>
