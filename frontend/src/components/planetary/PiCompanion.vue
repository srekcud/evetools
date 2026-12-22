<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import PiCompanionLoading from '@/components/planetary/PiCompanionLoading.vue'
import PiCompanionTransfers from '@/components/planetary/PiCompanionTransfers.vue'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { usePiCompanionPlan } from '@/composables/usePiCompanionPlan'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { MAX_SUPPLY_DAYS, NO_ROUNDING_STEP } from '@/utils/planetarySupply'

export type PiCompanionSize = 'bar' | 'column'

type PiCompanionTab = 'transfers' | 'loading'

const PI_ICON_TYPE_ID = 2256
const ICON_SIZE = 64
const WHOLE_NUMBER = 0

const props = withDefaults(defineProps<{ size: PiCompanionSize; notice?: string | null }>(), { notice: null })
const emit = defineEmits<{ 'toggle-size': []; 'open-stock': [] }>()

const { t } = useI18n()
const { formatNumber } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const supplyStore = usePlanetarySupplyStore()
const plan = usePiCompanionPlan()

const activeTab = ref<PiCompanionTab>('transfers')

const isBar = computed(() => props.size === 'bar')
const transfersLeft = computed(() => plan.summary.value.transfersTotal - plan.summary.value.transfersDone)
const launchpadsLeft = computed(() => plan.summary.value.launchpadsTotal - plan.summary.value.launchpadsLoaded)
const stepLabel = computed(() => (supplyStore.roundingStep === NO_ROUNDING_STEP ? t('pi.supply.roundingNone') : formatNumber(supplyStore.roundingStep, WHOLE_NUMBER)))
const refillText = computed(() => t('piCompanion.refill', {
  days: plan.isDaysValid.value ? formatNumber(plan.days.value) : plan.rawDays.value,
  step: stepLabel.value,
}))
const showsLoadingMessage = computed(() => !plan.isLoaded.value && plan.error.value === null && plan.isLoading.value)
const showsEmptyMessage = computed(() => plan.isLoaded.value && !plan.hasFedLaunchpad.value)
const showsTabs = computed(() => plan.isLoaded.value && plan.hasFedLaunchpad.value && plan.isDaysValid.value)
</script>

<template>
  <div
    data-testid="pi-companion"
    class="flex h-full w-full overflow-hidden border border-cyan-500/30 bg-slate-950 text-slate-200"
    :class="isBar ? 'items-center gap-3 px-3' : 'flex-col'"
  >
    <header
      class="flex items-center gap-2.5"
      :class="isBar ? 'min-w-0 flex-shrink-0' : 'flex-shrink-0 border-b border-slate-800 bg-gradient-to-b from-slate-900 to-slate-950 px-3 py-2.5'"
    >
      <img
        :src="getTypeIconUrl(PI_ICON_TYPE_ID, ICON_SIZE)"
        alt=""
        class="h-11 w-11 flex-shrink-0 object-contain"
        @error="onImageError"
      >
      <div class="min-w-0" :class="isBar ? 'w-48' : 'flex-1'">
        <h1 class="truncate font-bold leading-tight text-slate-100" :class="isBar ? 'text-sm' : 'text-base'">{{ t('piCompanion.title') }}</h1>
        <p class="mt-1 flex items-center gap-2 text-xs text-slate-400">
          <span
            class="inline-flex flex-shrink-0 items-center gap-1 text-xs font-semibold uppercase tracking-wider text-emerald-400"
            :title="t('groupIndustry.companion.liveTitle')"
          >
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_rgb(52_211_153)]" />
            {{ t('groupIndustry.companion.live') }}
          </span>
          <span
            class="min-w-0 truncate border px-1.5 font-mono"
            :class="plan.isDaysValid.value ? 'border-slate-700 text-slate-300' : 'border-red-500/60 text-red-400'"
            :title="t('piCompanion.refillTitle')"
            data-testid="pi-companion-refill"
          >{{ refillText }}</span>
          <button
            v-if="!isBar"
            type="button"
            class="ml-auto flex-shrink-0 border border-slate-700 px-1.5 py-px text-xs uppercase tracking-wider text-slate-300 hover:bg-slate-800"
            :aria-label="t('groupIndustry.companion.toBar')"
            :title="t('groupIndustry.companion.toBar')"
            data-testid="pi-companion-size-toggle"
            @click="emit('toggle-size')"
          >{{ t('groupIndustry.companion.collapse') }}</button>
        </p>
      </div>
    </header>

    <div v-if="isBar" class="flex min-w-0 flex-1 items-center gap-3" data-testid="pi-companion-bar">
      <div class="flex flex-shrink-0 flex-col gap-0.5 border-l border-slate-800 px-3">
        <span class="text-xs uppercase tracking-[0.14em] text-slate-500">{{ t('piCompanion.bar.transfersLeft') }}</span>
        <span class="flex items-baseline gap-1.5 font-mono text-lg text-slate-100">
          <span data-testid="pi-companion-count-transfers">{{ transfersLeft }}</span>
          <small class="text-xs text-slate-400">/ {{ plan.summary.value.transfersTotal }}</small>
        </span>
      </div>
      <div class="flex flex-shrink-0 flex-col gap-0.5 border-l border-slate-800 px-3">
        <span class="text-xs uppercase tracking-[0.14em] text-slate-500">{{ t('piCompanion.bar.launchpadsToLoad') }}</span>
        <span class="flex items-baseline gap-1.5 font-mono text-lg" :class="launchpadsLeft > 0 ? 'text-emerald-300' : 'text-slate-100'">
          <span data-testid="pi-companion-count-loading">{{ launchpadsLeft }}</span>
          <small class="text-xs text-slate-400">/ {{ plan.summary.value.launchpadsTotal }}</small>
        </span>
      </div>
      <div class="flex flex-shrink-0 flex-col gap-0.5 border-l border-slate-800 px-3">
        <span class="text-xs uppercase tracking-[0.14em] text-slate-500">{{ t('piCompanion.bar.volumeToLoad') }}</span>
        <span class="flex items-baseline gap-1.5 font-mono text-lg text-slate-100" data-testid="pi-companion-remaining-volume">
          {{ formatNumber(plan.summary.value.remainingM3, WHOLE_NUMBER) }}
          <small v-if="plan.summary.value.unknownLaunchpadCount > 0" class="font-sans text-xs italic text-slate-500">{{ t('piCompanion.bar.unknownCount', { count: plan.summary.value.unknownLaunchpadCount }) }}</small>
        </span>
      </div>
      <span class="flex-1" />
      <button
        type="button"
        class="flex-shrink-0 border border-slate-700 px-2 py-0.5 text-xs uppercase tracking-wider text-slate-300 hover:bg-slate-800"
        :aria-label="t('groupIndustry.companion.toColumn')"
        :title="t('groupIndustry.companion.toColumn')"
        data-testid="pi-companion-size-toggle"
        @click="emit('toggle-size')"
      >{{ t('groupIndustry.companion.expand') }}</button>
    </div>

    <template v-else>
      <p v-if="notice !== null" class="mx-3 mt-2 border-l-2 border-slate-700 bg-white/[0.03] px-2 py-1.5 text-xs italic text-slate-400" role="status">{{ notice }}</p>

      <div v-if="showsTabs" class="mx-3 mt-2.5 grid flex-shrink-0 grid-cols-2 border-b border-slate-800" role="tablist">
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'transfers'"
          class="relative flex items-center justify-center gap-1.5 pb-1.5 pt-1 text-xs font-semibold uppercase tracking-wider"
          :class="activeTab === 'transfers' ? 'text-slate-100' : 'text-slate-400 hover:text-slate-200'"
          data-testid="pi-companion-tab-transfers"
          @click="activeTab = 'transfers'"
        >
          {{ t('piCompanion.tabs.transfers') }}
          <span class="border border-slate-700 px-1 font-mono text-[11px] font-normal normal-case text-slate-200" data-testid="pi-companion-count-transfers">{{ transfersLeft }}</span>
          <span v-if="activeTab === 'transfers'" class="absolute inset-x-[12%] -bottom-px h-0.5 bg-cyan-400 shadow-[0_0_8px_rgb(34_211_238)]" />
        </button>
        <button
          type="button"
          role="tab"
          :aria-selected="activeTab === 'loading'"
          class="relative flex items-center justify-center gap-1.5 pb-1.5 pt-1 text-xs font-semibold uppercase tracking-wider"
          :class="activeTab === 'loading' ? 'text-slate-100' : 'text-slate-400 hover:text-slate-200'"
          data-testid="pi-companion-tab-loading"
          @click="activeTab = 'loading'"
        >
          {{ t('piCompanion.tabs.loading') }}
          <span
            class="border px-1 font-mono text-[11px] font-normal normal-case"
            :class="launchpadsLeft > 0 ? 'border-emerald-500 text-emerald-400' : 'border-slate-700 text-slate-200'"
            data-testid="pi-companion-count-loading"
          >{{ launchpadsLeft }}</span>
          <span v-if="activeTab === 'loading'" class="absolute inset-x-[12%] -bottom-px h-0.5 bg-cyan-400 shadow-[0_0_8px_rgb(34_211_238)]" />
        </button>
      </div>

      <div class="min-h-0 flex-1 overflow-y-auto px-3 pb-3 pt-1 [scrollbar-color:#273445_transparent] [scrollbar-width:thin]">
        <p v-if="plan.error.value !== null" class="mt-2 border-l-2 border-red-500 bg-red-500/10 px-2 py-1.5 text-xs text-red-300" role="alert">{{ plan.error.value }}</p>
        <p v-if="showsLoadingMessage" class="py-6 text-center text-sm text-slate-400" role="status">{{ t('piCompanion.loading') }}</p>
        <p v-else-if="showsEmptyMessage" class="py-6 text-center text-sm text-slate-400" data-testid="pi-companion-empty">{{ t('pi.supply.empty') }}</p>
        <p v-else-if="plan.isLoaded.value && !plan.isDaysValid.value" class="py-6 text-center text-sm text-red-400" data-testid="pi-companion-days-invalid">{{ t('pi.supply.daysInvalid', { max: MAX_SUPPLY_DAYS }) }}</p>
        <template v-else-if="showsTabs">
          <PiCompanionTransfers
            v-if="activeTab === 'transfers'"
            :assignment="plan.assignment.value"
            :home-unset="plan.homeUnset.value"
            :stale-holders="plan.staleHolders.value"
            @open-stock="emit('open-stock')"
          />
          <PiCompanionLoading v-else :characters="plan.characters.value" />
        </template>
      </div>

      <footer v-if="showsTabs" class="flex flex-shrink-0 flex-col gap-0.5 border-t border-slate-800 bg-slate-950 px-3 py-1.5 text-[11px] text-slate-400" data-testid="pi-companion-footer">
        <div class="flex gap-2.5">
          <span><b class="font-mono font-normal text-slate-200">{{ plan.summary.value.launchpadsLoaded }} / {{ plan.summary.value.launchpadsTotal }}</b> {{ t('piCompanion.footer.launchpads') }}</span>
          <span>·</span>
          <span><b class="font-mono font-normal text-slate-200">{{ plan.summary.value.transfersDone }} / {{ plan.summary.value.transfersTotal }}</b> {{ t('piCompanion.footer.transfers') }}</span>
        </div>
        <div class="text-[10.5px] italic text-slate-500">{{ t('piCompanion.footer.local') }}</div>
      </footer>
    </template>
  </div>
</template>
