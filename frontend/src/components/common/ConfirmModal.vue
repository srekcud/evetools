<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'

const { t } = useI18n()

interface Props {
  show: boolean
  title: string
  subtitle?: string
  message?: string
  confirmLabel?: string
  confirmColor?: 'red' | 'emerald' | 'cyan'
  isLoading?: boolean
  confirmDisabled?: boolean
  size?: 'sm' | 'md'
  icon?: 'delete' | 'check'
  testId?: string
  confirmTestId?: string
  cancelTestId?: string
}

const props = withDefaults(defineProps<Props>(), {
  subtitle: undefined,
  message: undefined,
  confirmLabel: undefined,
  confirmColor: 'red',
  isLoading: false,
  confirmDisabled: false,
  size: 'sm',
  icon: 'delete',
  testId: undefined,
  confirmTestId: undefined,
  cancelTestId: undefined,
})

const emit = defineEmits<{
  confirm: []
  cancel: []
}>()

const colorMap: Record<string, { border: string; shadow: string; iconBg: string; iconText: string; btn: string }> = {
  red:     { border: 'border-red-500/30',     shadow: 'shadow-red-500/10',     iconBg: 'bg-red-500/20 border-red-500/30',     iconText: 'text-red-400',     btn: 'btn-danger' },
  emerald: { border: 'border-emerald-500/30', shadow: 'shadow-emerald-500/10', iconBg: 'bg-emerald-500/20 border-emerald-500/30', iconText: 'text-emerald-400', btn: 'btn-success' },
  cyan:    { border: 'border-cyan-500/30',    shadow: 'shadow-cyan-500/10',    iconBg: 'bg-cyan-500/20 border-cyan-500/30',    iconText: 'text-cyan-400',    btn: 'btn-primary' },
}

function colors() {
  return colorMap[props.confirmColor] ?? colorMap.red
}
</script>

<template>
  <BaseModal
    :show="show"
    :title="title"
    :description="message"
    role="alertdialog"
    :panel-class="`${colors().border} ${colors().shadow} ${size === 'md' ? 'max-w-lg' : 'max-w-sm'}`"
    @close="emit('cancel')"
  >
    <template #title="{ titleId, descriptionId }">
      <div class="p-6 text-center" :data-testid="testId">
        <div
          class="w-12 h-12 rounded-full border flex items-center justify-center mx-auto mb-4"
          :class="colors().iconBg"
        >
          <!-- Delete icon -->
          <svg v-if="icon === 'delete'" class="w-6 h-6" :class="colors().iconText" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
          </svg>
          <!-- Check icon -->
          <svg v-else class="w-6 h-6" :class="colors().iconText" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
        </div>
        <h3 :id="titleId" class="text-lg font-semibold text-slate-100 mb-2">{{ title }}</h3>
        <p v-if="subtitle" class="text-sm text-slate-400 mb-1">{{ subtitle }}</p>
        <p v-if="message" :id="descriptionId" class="text-xs text-slate-500">{{ message }}</p>
        <div v-if="$slots.default" class="text-left">
          <slot />
        </div>
      </div>
    </template>
    <div class="px-6 pb-6 flex items-center gap-3">
      <button
        :data-testid="cancelTestId"
        @click="emit('cancel')"
        class="flex-1 px-4 py-2.5 rounded-lg text-sm text-slate-400 hover:text-white hover:bg-slate-800 border border-slate-700 transition-colors"
      >{{ t('common.actions.cancel') }}</button>
      <button
        :data-testid="confirmTestId"
        @click="emit('confirm')"
        :disabled="isLoading || confirmDisabled"
        class="flex-1 px-4 py-2.5 disabled:bg-slate-700 disabled:text-slate-500 text-sm transition-colors flex items-center justify-center gap-2"
        :class="colors().btn"
      >
        <LoadingSpinner v-if="isLoading" size="sm" />
        {{ confirmLabel || t('common.actions.confirm') }}
      </button>
    </div>
  </BaseModal>
</template>
