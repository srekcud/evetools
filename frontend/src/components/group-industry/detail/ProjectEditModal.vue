<script setup lang="ts">
import { useId, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'
import MaxJobDurationField from '@/components/group-industry/MaxJobDurationField.vue'
import SafetyMarginField from '@/components/group-industry/SafetyMarginField.vue'
import ProjectFixedRunsField from '@/components/group-industry/ProjectFixedRunsField.vue'
import ProducerCharactersSelect from '@/components/group-industry/ProducerCharactersSelect.vue'
import SellStructureSelect from '@/components/group-industry/SellStructureSelect.vue'
import type { ProjectEditForm } from '@/composables/useGroupIndustryDetailEdit'

defineProps<{
  show: boolean
  isSaving: boolean
  error: string | null
  feesUnknown: boolean
  isCompleted: boolean
  currentSellStructure: { id: number; name: string } | null
}>()

const emit = defineEmits<{
  close: []
  save: []
}>()

const form = defineModel<ProjectEditForm>('form', { required: true })

const { t } = useI18n()
const editNameFieldId = useId()
const editContainerNameFieldId = useId()
const editContainerNamesField = useTemplateRef<HTMLTextAreaElement>('editContainerNamesField')
const editBrokerFeeFieldId = useId()
const editSalesTaxFieldId = useId()

function focusContainerNames(): void {
  editContainerNamesField.value?.focus()
}

defineExpose({ focusContainerNames })
</script>

<template>
  <!-- Edit Project Modal -->
  <BaseModal
    :show="show"
    :title="t('groupIndustry.detail.editProject')"
    panel-class="border-slate-700 max-w-md"
    @close="emit('close')"
  >
    <!-- Header -->
    <template #title="{ titleId }">
      <div class="px-6 py-5 border-b border-slate-800 flex items-center justify-between">
        <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.detail.editProject') }}</h2>
        <button
          class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 flex items-center justify-center text-slate-400 hover:text-slate-200 transition-colors"
          @click="emit('close')"
          :aria-label="t('common.actions.close')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>
    </template>

    <!-- Body -->
    <div class="px-6 py-5 space-y-4">
      <div>
        <label :for="editNameFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.name') }}</label>
        <input
          :id="editNameFieldId"
          v-model="form.name"
          type="text"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none"
          :placeholder="t('groupIndustry.detail.editFields.namePlaceholder')"
        />
      </div>
      <div>
        <label :for="editContainerNameFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.containerName') }}</label>
        <textarea
          :id="editContainerNameFieldId"
          ref="editContainerNamesField"
          v-model="form.containerNames"
          rows="3"
          class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none"
          :placeholder="t('groupIndustry.detail.editFields.containerPlaceholder')"
        />
      </div>
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label :for="editBrokerFeeFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.brokerFee') }}</label>
          <input
            :id="editBrokerFeeFieldId"
            v-model.number="form.brokerFeePercent"
            type="number"
            step="0.01"
            min="0"
            max="100"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none"
          />
        </div>
        <div>
          <label :for="editSalesTaxFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.salesTax') }}</label>
          <input
            :id="editSalesTaxFieldId"
            v-model.number="form.salesTaxPercent"
            type="number"
            step="0.01"
            min="0"
            max="100"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none"
          />
        </div>
      </div>
      <p v-if="feesUnknown" class="text-xs text-amber-400">{{ t('groupIndustry.detail.editFields.feesUnknownHint') }}</p>
      <SellStructureSelect
        v-model="form.sellStructureId"
        :current-structure="currentSellStructure"
        :disabled="isCompleted"
        :preselect-preferred="false"
      />
      <p v-if="form.sellStructureId === null" data-testid="sell-structure-unset" class="text-xs text-slate-500">{{ t('groupIndustry.sellStructure.notSet') }}</p>
      <ProducerCharactersSelect v-model="form.producerCharacterIds" :disabled="isCompleted" />
      <MaxJobDurationField v-model="form.maxJobDurationDays" :disabled="isCompleted" />
      <SafetyMarginField v-model="form.rawMaterialSafetyMarginPercent" :disabled="isCompleted" />
      <ProjectFixedRunsField v-model="form.fixedRuns" :disabled="isCompleted" />
      <div>
        <label class="flex items-center gap-2.5 cursor-pointer">
          <input
            v-model="form.private"
            data-testid="edit-project-private"
            type="checkbox"
            class="w-3.5 h-3.5 rounded border-slate-600 bg-slate-800 accent-cyan-500 cursor-pointer"
          />
          <span class="text-sm font-medium text-slate-400">{{ t('groupIndustry.detail.editFields.private') }}</span>
        </label>
        <p class="text-xs text-slate-500 mt-1.5">{{ t('groupIndustry.modals.newProject.privateHint') }}</p>
      </div>

      <p v-if="error" class="text-sm text-red-400">{{ error }}</p>
    </div>

    <!-- Footer -->
    <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-end gap-3">
      <button
        class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
        @click="emit('close')"
      >
        {{ t('common.actions.cancel') }}
      </button>
      <button
        class="px-6 py-2.5 btn-primary text-sm flex items-center gap-2 transition-all disabled:opacity-50"
        :disabled="isSaving"
        @click="emit('save')"
      >
        <svg v-if="isSaving" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
        {{ t('common.actions.save') }}
      </button>
    </div>
  </BaseModal>
</template>
