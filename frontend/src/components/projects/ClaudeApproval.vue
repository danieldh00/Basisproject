<script setup lang="ts">
import { setClaudeApproval, type Project } from '@/api/projects'
import PasswordConfirm from '@/components/security/PasswordConfirm.vue'
import { usePasswordGuard } from '@/composables/usePasswordGuard'
import { useSubmit } from '@/composables/useSubmit'

/**
 * "Claude mag goedkeuren via MCP" (ADR 0094), per project, only for the owner. It saves at once and asks for the password
 * first, apart from the project form: a release may follow an approval.
 */
const props = defineProps<{ project: Project }>()
const emit = defineEmits<{ saved: [project: Project] }>()

const saving = useSubmit()
const { asking, guarded, confirmed } = usePasswordGuard(saving)

async function toggle(event: Event): Promise<void> {
  const box = event.target as HTMLInputElement
  const enabled = box.checked
  // The box follows what the server stored, also when saving fails or waits for the password.
  box.checked = props.project.claude_may_approve
  const id = props.project.id
  await guarded(async () => {
    emit('saved', await setClaudeApproval(id, enabled))
  })
}
</script>

<template>
  <section
    class="claude-approval"
    aria-labelledby="claude-akkoord-titel"
  >
    <h3 id="claude-akkoord-titel">
      Goedkeuren door Claude
    </h3>
    <label class="switch">
      <input
        type="checkbox"
        :checked="project.claude_may_approve"
        :disabled="saving.busy.value || asking"
        aria-describedby="claude-akkoord-uitleg"
        @change="toggle"
      >
      Claude mag goedkeuren via MCP
    </label>
    <p
      id="claude-akkoord-uitleg"
      class="hint"
    >
      Claude mag een melding op "te testen" dan zelf goedkeuren, met een testverslag. Dat telt als akkoord voor een release. De eigenaar en testers kunnen het intrekken tot de melding klaar is.
    </p>
    <p
      v-if="saving.error.value"
      class="form-error"
      role="alert"
    >
      {{ saving.error.value }}
    </p>
    <PasswordConfirm
      v-if="asking"
      @confirmed="confirmed"
      @cancel="asking = false"
    />
  </section>
</template>

<style scoped>
.claude-approval {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding-top: 16px;
  border-top: 1px solid var(--color-border);
}

h3 {
  margin: 0;
  font-size: 1rem;
}

.switch {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}

.switch input {
  flex: none;
  width: 24px;
  height: 24px;
  margin: 0;
  accent-color: var(--color-accent);
}

.hint {
  margin: 0;
}
</style>
