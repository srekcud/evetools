<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'

defineProps<{
  show: boolean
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
    :title="t('industry.structures.editCorpTitle')"
    panel-class="border-amber-700/50 max-w-md p-6"
    @close="$emit('cancel')"
  >
    <template #title="{ titleId }">
      <div class="flex items-center gap-3 mb-4">
        <div class="p-2 bg-amber-500/20 rounded-lg">
          <svg class="w-6 h-6 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
          </svg>
        </div>
        <h3 :id="titleId" class="text-lg font-semibold text-slate-200">{{ t('industry.structures.editCorpTitle') }}</h3>
      </div>
    </template>
    <p class="text-slate-400 mb-2">
      {{ t('industry.structures.editCorpWarning1') }}
    </p>
    <p class="text-slate-400 mb-6">
      {{ t('industry.structures.editCorpWarning2') }}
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
        class="flex-1 py-2 btn-warning"
      >
        {{ t('common.actions.confirm') }}
      </button>
    </div>
  </BaseModal>
</template>
