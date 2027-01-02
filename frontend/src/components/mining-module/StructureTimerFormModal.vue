<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'
import FormField from '@/components/common/FormField.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import MiningSolarSystemSearch, { type SolarSystemResult } from '@/components/mining-operation/MiningSolarSystemSearch.vue'
import type { NewStructureTimer, StructureTimerKind } from '@/composables/useStructureTimers'

const STRUCTURE_NAME_MAX_LENGTH = 120
const NOTE_MAX_LENGTH = 255
const KINDS: StructureTimerKind[] = ['armor', 'hull', 'other']
const UTC_SUFFIX = ':00+00:00'

const props = defineProps<{
  show: boolean
  corporations: { id: number; label: string }[]
  submit: (timer: NewStructureTimer) => Promise<void>
}>()

const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()

const corporationId = ref<number | null>(null)
const kind = ref<StructureTimerKind>('armor')
const system = ref<SolarSystemResult | null>(null)
const structureName = ref('')
const exitAt = ref('')
const note = ref('')
const failure = ref<string | null>(null)
const submitting = ref(false)
const systemError = ref<string | null>(null)
const exitAtError = ref<string | null>(null)

const selectedCorporationId = computed(() => corporationId.value ?? props.corporations[0]?.id ?? null)

function blankToNull(text: string): string | null {
  const trimmed = text.trim()
  return trimmed === '' ? null : trimmed
}

async function save(): Promise<void> {
  systemError.value = system.value === null ? t('miningModule.structures.timers.form.systemRequired') : null
  exitAtError.value = exitAt.value === '' ? t('miningModule.structures.timers.form.exitAtRequired') : null
  const solarSystem = system.value
  const corporation = selectedCorporationId.value
  if (solarSystem === null || exitAt.value === '' || corporation === null) return

  failure.value = null
  submitting.value = true
  try {
    await props.submit({
      corporationId: corporation,
      kind: kind.value,
      solarSystemId: solarSystem.solarSystemId,
      structureName: blankToNull(structureName.value),
      exitAt: `${exitAt.value}${UTC_SUFFIX}`,
      note: blankToNull(note.value),
    })
    emit('close')
  } catch (cause) {
    failure.value = cause instanceof Error ? cause.message : String(cause)
  } finally {
    submitting.value = false
  }
}

watch(() => props.show, show => {
  if (!show) return
  corporationId.value = null
  kind.value = 'armor'
  system.value = null
  structureName.value = ''
  exitAt.value = ''
  note.value = ''
  failure.value = null
  systemError.value = null
  exitAtError.value = null
})
</script>

<template>
  <BaseModal :show="show" :title="t('miningModule.structures.timers.form.title')" panel-class="max-w-lg border-slate-700" @close="emit('close')">
    <template #title="{ titleId }">
      <h2 :id="titleId" class="truncate px-6 pt-6 font-display text-xl font-bold text-slate-100">{{ t('miningModule.structures.timers.form.title') }}</h2>
    </template>

    <form class="space-y-4 p-6" data-testid="timer-form" @submit.prevent="save">
      <FormField v-if="corporations.length > 1" :label="t('miningModule.structures.timers.form.corporation')">
        <template #default="{ id }">
          <select :id="id" v-model="corporationId" name="corporationId" class="w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
            <option v-for="corporation in corporations" :key="corporation.id" :value="corporation.id">{{ corporation.label }}</option>
          </select>
        </template>
      </FormField>

      <FormField :label="t('miningModule.structures.timers.form.kind')">
        <template #default="{ id }">
          <select :id="id" v-model="kind" name="kind" class="w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100">
            <option v-for="option in KINDS" :key="option" :value="option">{{ t(`miningModule.structures.timers.kind.${option}`) }}</option>
          </select>
        </template>
      </FormField>

      <div>
        <MiningSolarSystemSearch v-model="system" :label="t('miningModule.structures.timers.form.system')" :none-label="t('miningModule.structures.timers.form.systemNone')" />
        <p v-if="systemError !== null" role="alert" data-testid="timer-system-error" class="mt-1 text-xs text-red-400">{{ systemError }}</p>
      </div>

      <FormField :label="t('miningModule.structures.timers.form.structureName')">
        <template #default="{ id }">
          <input :id="id" v-model="structureName" name="structureName" type="text" autocomplete="off" :maxlength="STRUCTURE_NAME_MAX_LENGTH" class="w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100" />
        </template>
      </FormField>

      <FormField :label="t('miningModule.structures.timers.form.exitAt')" :error="exitAtError" error-test-id="timer-exit-at-error">
        <template #default="{ id, describedBy, invalid }">
          <input :id="id" v-model="exitAt" name="exitAt" type="datetime-local" :aria-describedby="describedBy" :aria-invalid="invalid" class="w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100" />
        </template>
      </FormField>

      <FormField :label="t('miningModule.structures.timers.form.note')">
        <template #default="{ id }">
          <input :id="id" v-model="note" name="note" type="text" autocomplete="off" :maxlength="NOTE_MAX_LENGTH" class="w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-slate-100" />
        </template>
      </FormField>

      <p v-if="failure !== null" class="text-sm text-red-400" role="alert" data-testid="timer-form-error">{{ failure }}</p>

      <div class="flex justify-end gap-3">
        <button type="button" class="rounded-md border border-slate-700 px-4 py-2 text-sm text-slate-300 hover:bg-slate-800" @click="emit('close')">{{ t('common.actions.cancel') }}</button>
        <button type="submit" :disabled="submitting" class="flex items-center gap-2 rounded-md btn-primary px-4 py-2 text-sm disabled:cursor-not-allowed disabled:opacity-50">
          <LoadingSpinner v-if="submitting" size="sm" />
          {{ t('miningModule.structures.timers.form.submit') }}
        </button>
      </div>
    </form>
  </BaseModal>
</template>
