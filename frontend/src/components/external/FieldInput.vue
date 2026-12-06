<script setup lang="ts">
import { computed } from 'vue'

import type { ExternalField } from '@/api/externalSources'

import type { FormValue } from './fields'

/**
 * One form control generated from a field description. Fields the source does not let us edit (or of a type the
 * dashboard does not know) are shown read-only.
 */
const props = defineProps<{ field: ExternalField; id: string; error?: string | undefined }>()
const model = defineModel<FormValue>({ required: true })

const readonly = computed(() => !props.field.editable)
const errorId = computed(() => `${props.id}-error`)
const hint = computed(() => {
  if (!props.field.known) return `Onbekend veldtype (${props.field.type}), alleen-lezen.`
  if (props.field.type === 'duration') return 'u:mm:ss, m:ss of seconden.'
  if (props.field.type === 'json') return 'JSON.'
  if (props.field.type === 'reference' && props.field.collection) return `Id uit ${props.field.collection}.`
  return null
})
const text = computed({
  get: () => (typeof model.value === 'string' ? model.value : ''),
  set: (value: string) => {
    model.value = value
  },
})
const checked = computed({
  get: () => model.value === true,
  set: (value: boolean) => {
    model.value = value
  },
})
const described = computed(() => [props.error ? errorId.value : null, hint.value ? `${props.id}-hint` : null].filter(Boolean).join(' ') || undefined)
</script>

<template>
  <div
    class="form"
    :class="{ check: field.type === 'boolean' }"
  >
    <template v-if="field.type === 'boolean'">
      <label :for="id">
        <input
          :id="id"
          v-model="checked"
          type="checkbox"
          :disabled="readonly"
          :aria-describedby="described"
        >
        {{ field.label }}
      </label>
    </template>
    <template v-else>
      <label :for="id">{{ field.label }}<span
        v-if="field.required && !readonly"
        aria-hidden="true"
      > *</span></label>
      <textarea
        v-if="field.type === 'textarea' || field.type === 'json' || !field.known"
        :id="id"
        v-model="text"
        class="input textarea"
        :class="{ mono: field.type === 'json' || !field.known }"
        rows="4"
        :readonly="readonly"
        :maxlength="field.maxLength"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="described"
      />
      <select
        v-else-if="field.type === 'enum'"
        :id="id"
        v-model="text"
        class="input"
        :disabled="readonly"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="described"
      >
        <option value="">
          —
        </option>
        <option
          v-for="option in field.options ?? []"
          :key="String(option.value)"
          :value="String(option.value)"
        >
          {{ option.label }}
        </option>
      </select>
      <input
        v-else
        :id="id"
        v-model="text"
        class="input"
        :type="field.type === 'datetime' ? 'datetime-local' : 'text'"
        :inputmode="field.type === 'number' ? 'decimal' : field.type === 'integer' ? 'numeric' : undefined"
        :readonly="readonly"
        :maxlength="field.maxLength"
        autocomplete="off"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="described"
      >
    </template>
    <p
      v-if="hint"
      :id="`${id}-hint`"
      class="hint"
    >
      {{ hint }}
    </p>
    <p
      v-if="error"
      :id="errorId"
      class="field-error"
    >
      {{ error }}
    </p>
  </div>
</template>

<style scoped>
.textarea {
  min-height: 96px;
  padding: 10px 12px;
  resize: vertical;
}

.mono {
  font-family: ui-monospace, monospace;
  font-size: 0.8125rem;
}

.input[readonly],
.input:disabled {
  background: var(--color-column);
  color: var(--color-text-muted);
}

.check label {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  min-height: var(--target-min);
}

.check input {
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}
</style>
