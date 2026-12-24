<script setup lang="ts">
import { ref, computed, onMounted, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { VOLUME_UNIT } from '@/composables/useFormatters'
import { useIndustryStore } from '@/stores/industry'
import { isValidationError } from '@/services/api'
import IskInput from '@/components/common/IskInput.vue'

const { t } = useI18n()
const uid = useId()
const store = useIndustryStore()

const exportCostPerM3 = ref<number | null>(800)
const jumpBridgeCostPerM3 = ref<number | null>(50)
const hasBothCosts = computed(() => exportCostPerM3.value !== null && jumpBridgeCostPerM3.value !== null)
const loaded = ref(false)
const saving = ref(false)
const saved = ref(false)
const saveErrorKey = ref<string | null>(null)

onMounted(async () => {
  if (loaded.value) return
  await store.fetchUserSettings()
  if (store.userSettings) {
    exportCostPerM3.value = store.userSettings.exportCostPerM3
    jumpBridgeCostPerM3.value = store.userSettings.jumpBridgeCostPerM3
  }
  loaded.value = true
})

async function save(): Promise<void> {
  if (exportCostPerM3.value === null || jumpBridgeCostPerM3.value === null) return
  saving.value = true
  saved.value = false
  saveErrorKey.value = null
  try {
    await store.updateUserSettings({
      exportCostPerM3: exportCostPerM3.value,
      jumpBridgeCostPerM3: jumpBridgeCostPerM3.value,
    })
    saved.value = true
    setTimeout(() => { saved.value = false }, 2000)
  } catch (e) {
    saveErrorKey.value = isValidationError(e)
      ? 'industry.config.feesErrors.invalid'
      : 'industry.config.feesErrors.failed'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="bg-slate-900 rounded-xl border border-slate-800 px-6 py-4">
    <h4 class="text-sm font-medium text-slate-300 mb-4">{{ t('industry.config.feesTitle') }}</h4>
    <div class="flex items-end gap-6 flex-wrap">
      <div class="w-48">
        <label :for="`${uid}-export-cost`" class="block text-xs text-slate-500 mb-1">{{ t('industry.config.exportCost') }}</label>
        <div class="relative">
          <IskInput
            v-model="exportCostPerM3"
            :id="`${uid}-export-cost`"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm focus:outline-hidden focus:border-cyan-500 font-mono"
          />
          <span class="absolute right-3 top-[1.125rem] -translate-y-1/2 text-sm text-slate-500">ISK/{{ VOLUME_UNIT }}</span>
        </div>
      </div>
      <div class="w-48">
        <label :for="`${uid}-jump-bridge-cost`" class="block text-xs text-slate-500 mb-1">{{ t('industry.config.jumpBridgeCost') }}</label>
        <div class="relative">
          <IskInput
            v-model="jumpBridgeCostPerM3"
            :id="`${uid}-jump-bridge-cost`"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm focus:outline-hidden focus:border-cyan-500 font-mono"
          />
          <span class="absolute right-3 top-[1.125rem] -translate-y-1/2 text-sm text-slate-500">ISK/{{ VOLUME_UNIT }}</span>
        </div>
      </div>
      <div class="flex items-center gap-3">
        <button
          @click="save"
          :disabled="saving || !hasBothCosts"
          class="px-4 py-2 btn-primary disabled:bg-cyan-600/50 text-sm transition-colors disabled:cursor-not-allowed"
        >
          {{ saving ? t('common.actions.loading') : t('common.actions.save') }}
        </button>
        <Transition name="fade">
          <span v-if="saved" class="text-xs text-emerald-400">{{ t('settings.marketStructureSaved') }}</span>
        </Transition>
      </div>
    </div>
    <p v-if="saveErrorKey" role="alert" data-testid="fees-save-error" class="mt-3 text-xs text-red-400">
      {{ t(saveErrorKey) }}
    </p>
  </div>
</template>
