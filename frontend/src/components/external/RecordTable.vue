<script setup lang="ts">
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

import type { ExternalCollection, ExternalRecord } from '@/api/externalSources'

import ChangeBadge from './ChangeBadge.vue'
import { formatValue, recordTitle, tableColumns } from './fields'

/**
 * Records as a table, columns generated from the collection's fields (design A). The first cell links to the
 * record's side panel. On narrow screens the table scrolls sideways inside its own box.
 */
const props = defineProps<{ sourceId: string; meta: ExternalCollection; records: readonly ExternalRecord[]; selectedId: string | null }>()

const columns = computed(() => tableColumns(props.meta))
const titleIsColumn = computed(() => columns.value[0]?.name === props.meta.title_field)
</script>

<template>
  <div
    class="table-wrap"
    data-layout-scroll-x
  >
    <table>
      <thead>
        <tr>
          <th
            v-if="!titleIsColumn"
            scope="col"
          >
            Record
          </th>
          <th
            v-for="field in columns"
            :key="field.name"
            scope="col"
          >
            {{ field.label }}
          </th>
          <th scope="col">
            Status
          </th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="record in records"
          :key="record.remote_id"
          :class="{ selected: record.remote_id === selectedId, deleted: record.deleted }"
        >
          <template
            v-for="(field, index) in [...(titleIsColumn ? [] : [null]), ...columns]"
            :key="field?.name ?? '-title'"
          >
            <td v-if="index === 0">
              <RouterLink
                :to="{ name: 'external-record', params: { sourceId, collection: meta.name, recordId: record.remote_id } }"
                class="open"
                :aria-current="record.remote_id === selectedId ? 'true' : undefined"
              >
                {{ field === null ? recordTitle(meta, record.data, record.remote_id) : formatValue(field, record.data[field.name]) || record.remote_id }}
              </RouterLink>
            </td>
            <td v-else-if="field !== null">
              {{ formatValue(field, record.data[field.name]) }}
            </td>
          </template>
          <td>
            <ChangeBadge :change="record.change" />
            <span
              v-if="record.deleted"
              class="muted"
            >verwijderd</span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.table-wrap {
  overflow-x: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

table {
  width: 100%;
  border-collapse: collapse;
}

th,
td {
  padding: 8px 12px;
  border-bottom: 1px solid var(--color-border);
  text-align: left;
  white-space: nowrap;
}

th {
  color: var(--color-text-muted);
  font-size: var(--text-sm);
  font-weight: 600;
}

tbody tr:last-child td {
  border-bottom: 0;
}

tr.selected td {
  background: var(--color-raised);
}

tr.selected td:first-child {
  box-shadow: inset 3px 0 var(--color-accent);
}

tr.deleted td {
  color: var(--color-text-muted);
}

.open {
  display: inline-block;
  min-height: var(--target-min);
  line-height: var(--target-min);
  vertical-align: middle;
  max-width: 320px;
  overflow: hidden;
  color: var(--color-accent);
  font-weight: 500;
  text-overflow: ellipsis;
}

.muted {
  color: var(--color-text-muted);
  font-size: var(--text-sm);
}
</style>
