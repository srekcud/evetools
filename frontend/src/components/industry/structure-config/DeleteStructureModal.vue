<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'

defineProps<{
  show: boolean
  structureName: string
  failed: boolean
}>()

defineEmits<{
  cancel: []
  confirm: []
}>()

const { t } = useI18n()
</script>

<template>
  <BaseModal
    :show="show"
    :title="t('industry.structures.deleteTitle')"
    panel-class="border-slate-700 max-w-md p-6"
    @close="$emit('cancel')"
  >
    <template #title="{ titleId }">
      <h3 :id="titleId" class="text-lg font-semibold text-slate-200 mb-2">{{ t('industry.structures.deleteTitle') }}</h3>
    </template>
    <p class="text-slate-400 mb-6">
      {{ t('industry.structures.deleteConfirm', { name: structureName }) }}
    </p>
    <p v-if="failed" role="alert" data-testid="structure-delete-error" class="text-sm text-red-400 mb-6">
      {{ t('industry.structures.deleteError') }}
    </p>
    <div class="flex gap-3">
      <button
        @click="$emit('cancel')"
        class="flex-1 py-2 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300"
      >
        {{ t('common.actions.cancel') }}
      </button>
      <button
        @click="$emit('confirm')"
        class="flex-1 py-2 bg-red-600 hover:bg-red-500 rounded-lg text-white font-medium"
      >
        {{ t('common.actions.delete') }}
      </button>
    </div>
  </BaseModal>
</template>
