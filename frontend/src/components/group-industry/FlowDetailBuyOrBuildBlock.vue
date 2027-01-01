<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { REALIZED_SLOT_HOUR, useProjectSetupStore } from '@/stores/group-industry/projectSetup'
import type { BomItem, SetupSourcingChoice, SourcingOption, SourcingRow } from '@/stores/group-industry/types'
import { projectRefusalMessage } from '@/utils/projectRefusal'
import { sourcingComparisonOf, sourcingRowOfDecisions } from './projectFlowCardDetail'
import { useFlowDetailFormat } from './useFlowDetailFormat'

const props = defineProps<{
  projectId: string
  line: BomItem
  canSwitch: boolean
  blacklistTypeIds: number[]
  afterSwitch: () => void
}>()

const CHOICES: SetupSourcingChoice[] = ['build', 'jita', 'structure']

const { t } = useI18n()
const { detailText, iskOrUnknown, numberOrUnknown } = useFlowDetailFormat()
const setupStore = useProjectSetupStore()
const projectStore = useGroupProjectStore()

const slotHourOn = ref(setupStore.slotHourOption !== '')
const slotHourMode = ref<'realized' | 'entered'>(setupStore.slotHourOption === '' || setupStore.slotHourOption === REALIZED_SLOT_HOUR ? 'realized' : 'entered')
const slotHourEntered = ref(setupStore.slotHourOption === REALIZED_SLOT_HOUR ? '' : setupStore.slotHourOption)
const isApplyingSlotHour = ref(false)
const isAwaitingConfirmation = ref(false)
const isSwitching = ref(false)
const switchError = ref<string | null>(null)

const row = computed(() => sourcingRowOfDecisions(setupStore.decisions, props.projectId, props.line.typeId))
const typeLabel = computed(() => row.value?.typeName ?? props.line.typeName)
const isExcluded = computed(() => props.blacklistTypeIds.includes(props.line.typeId))
const switchLabel = computed(() => (isExcluded.value ? detailText('buyOrBuild.switch.toBuild') : detailText('buyOrBuild.switch.toBuy')))
const switchConfirmation = computed(() => (isExcluded.value
  ? detailText('buyOrBuild.switch.confirmToBuild', { name: typeLabel.value })
  : detailText('buyOrBuild.switch.confirmToBuy', { name: typeLabel.value })))
const comparison = computed(() => (row.value === undefined ? { state: 'none' as const } : sourcingComparisonOf(row.value)))
const presentOptions = computed(() => CHOICES.flatMap((choice) => {
  const option = row.value?.options[choice]
  return option === undefined ? [] : [{ choice, option }]
}))

function stockText(option: SourcingOption): string {
  return option.availableQuantity === null
    ? detailText('buyOrBuild.stockUnknown')
    : detailText('buyOrBuild.onSaleOnly', { quantity: numberOrUnknown(option.availableQuantity) })
}

function gapText(gap: number | null): string {
  if (gap === null) return detailText('unknown')
  return gap > 0 ? `+ ${iskOrUnknown(gap)}` : iskOrUnknown(gap)
}

const slotHourUnavailableText = computed(() => {
  const reason = setupStore.decisions?.slotHourUnavailableReason ?? null
  return reason === null ? null : detailText(`buyOrBuild.slotHour.unavailable.${reason}`)
})
const slotHourEnteredIsValid = computed(() => slotHourMode.value === 'realized' || (slotHourEntered.value !== '' && Number(slotHourEntered.value) >= 0))
const slotHourOptionToApply = computed(() => {
  if (!slotHourOn.value) return ''
  return slotHourMode.value === 'realized' ? REALIZED_SLOT_HOUR : slotHourEntered.value
})

function slotHourFigureOf(option: SourcingOption): string | null {
  if (setupStore.decisions?.slotHourValue === null || setupStore.decisions?.slotHourValue === undefined) return null
  if (option.slotHours === null || option.slotCost === null) return detailText('buyOrBuild.slotHour.hoursUnknown')
  return detailText('buyOrBuild.slotHour.figure', {
    hours: numberOrUnknown(option.slotHours, 1),
    value: iskOrUnknown(setupStore.decisions.slotHourValue),
    cost: iskOrUnknown(option.slotCost),
  })
}

async function applySlotHour(): Promise<void> {
  if (!slotHourEnteredIsValid.value) return
  isApplyingSlotHour.value = true
  try {
    setupStore.rememberSlotHourOption(slotHourOptionToApply.value)
    await setupStore.fetchSourcingDecisions(props.projectId, undefined, true)
  } finally {
    isApplyingSlotHour.value = false
  }
}

function askToSwitch(): void {
  isAwaitingConfirmation.value = true
}

function cancelSwitch(): void {
  isAwaitingConfirmation.value = false
}

function failureMessageOf(error: unknown): string {
  return error instanceof Error && error.message !== '' ? projectRefusalMessage(error.message, t) : detailText('buyOrBuild.switch.error')
}

async function confirmSwitch(sourcingRow: SourcingRow): Promise<void> {
  const blacklistTypeIds = isExcluded.value
    ? props.blacklistTypeIds.filter(typeId => typeId !== sourcingRow.typeId)
    : [...props.blacklistTypeIds, sourcingRow.typeId]
  isSwitching.value = true
  switchError.value = null
  try {
    await projectStore.updateProject(props.projectId, { blacklistTypeIds })
    props.afterSwitch()
    await setupStore.fetchSourcingDecisions(props.projectId, undefined, true)
  } catch (error) {
    switchError.value = failureMessageOf(error)
  } finally {
    isSwitching.value = false
    isAwaitingConfirmation.value = false
  }
}
</script>

<template>
  <div>
    <p v-if="row === undefined" data-testid="flow-detail-buy-or-build-none" class="text-slate-400">{{ detailText('buyOrBuild.none') }}</p>

    <template v-else>
      <div class="mb-1.5 flex flex-wrap items-center gap-x-2 gap-y-1">
        <span
          v-if="isExcluded"
          data-testid="flow-detail-buy-or-build-excluded"
          class="rounded-sm border border-amber-500/40 bg-amber-500/10 px-1.5 text-xs text-amber-300"
        >{{ detailText('buyOrBuild.excluded') }}</span>
        <span
          v-if="comparison.state === 'onRecommended'"
          data-testid="flow-detail-buy-or-build-on-recommended"
          class="text-emerald-300"
        >{{ detailText('buyOrBuild.onRecommended') }}</span>
        <span
          v-else-if="comparison.state === 'off'"
          data-testid="flow-detail-buy-or-build-gap"
          class="text-amber-300"
        >{{ detailText('buyOrBuild.gap', { amount: gapText(comparison.gap) }) }}</span>
      </div>

      <ul class="space-y-1">
        <li
          v-for="{ choice, option } in presentOptions"
          :key="choice"
          :data-testid="`flow-detail-buy-or-build-option-${choice}`"
          :data-chosen="String(row.chosen === choice)"
          :data-recommended="String(row.recommended === choice)"
          class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5 border-l-2 pl-2"
          :class="row.chosen === choice ? 'border-cyan-400 text-slate-100' : 'border-slate-700 text-slate-400'"
        >
          <span class="min-w-[8.5rem] font-medium">{{ detailText(`buyOrBuild.options.${choice}`) }}</span>
          <span class="tabular-nums">{{ iskOrUnknown(option.total) }}</span>
          <span class="tabular-nums text-slate-500">{{ detailText('buyOrBuild.perUnit', { amount: iskOrUnknown(option.perUnit) }) }}</span>
          <span
            v-if="row.chosen === choice"
            class="rounded-sm border border-cyan-500/40 bg-cyan-500/10 px-1.5 text-xs text-cyan-300"
          >{{ detailText('buyOrBuild.chosen') }}</span>
          <span
            v-if="row.recommended === choice"
            class="rounded-sm border border-amber-500/40 bg-amber-500/10 px-1.5 text-xs text-amber-300"
          >{{ detailText('buyOrBuild.recommended') }}</span>
          <span v-if="!option.eligible" class="text-amber-400">{{ stockText(option) }}</span>
          <span
            v-if="choice === 'build' && slotHourFigureOf(option) !== null"
            :data-testid="`flow-detail-buy-or-build-slot-hour-${choice}`"
            class="w-full text-xs text-slate-400"
          >{{ slotHourFigureOf(option) }}</span>
        </li>
      </ul>

      <div data-testid="flow-detail-slot-hour" class="mt-2 space-y-1 border-t border-slate-800 pt-2 text-slate-300">
        <label class="flex items-center gap-2">
          <input v-model="slotHourOn" type="checkbox" data-testid="flow-detail-slot-hour-toggle" :disabled="isApplyingSlotHour" @change="applySlotHour">
          <span>{{ detailText('buyOrBuild.slotHour.toggle') }}</span>
        </label>
        <div v-if="slotHourOn" class="flex flex-wrap items-center gap-x-3 gap-y-1 pl-6">
          <label class="flex items-center gap-1">
            <input v-model="slotHourMode" type="radio" value="realized" data-testid="flow-detail-slot-hour-realized">
            <span>{{ detailText('buyOrBuild.slotHour.realized') }}</span>
          </label>
          <label class="flex items-center gap-1">
            <input v-model="slotHourMode" type="radio" value="entered" data-testid="flow-detail-slot-hour-entered">
            <span>{{ detailText('buyOrBuild.slotHour.entered') }}</span>
          </label>
          <input
            v-if="slotHourMode === 'entered'"
            v-model="slotHourEntered"
            type="number"
            min="0"
            step="1000"
            data-testid="flow-detail-slot-hour-input"
            :aria-label="detailText('buyOrBuild.slotHour.inputLabel')"
            class="w-32 rounded-sm border border-slate-600 bg-slate-900 px-1.5 py-0.5 text-right tabular-nums"
          >
          <button
            type="button"
            data-testid="flow-detail-slot-hour-apply"
            :disabled="isApplyingSlotHour || !slotHourEnteredIsValid"
            class="rounded-sm border border-cyan-500/40 px-2 py-0.5 text-cyan-300 hover:bg-cyan-500/10 disabled:cursor-not-allowed disabled:opacity-50"
            @click="applySlotHour"
          >{{ detailText('buyOrBuild.slotHour.apply') }}</button>
        </div>
        <p v-if="slotHourUnavailableText !== null" data-testid="flow-detail-slot-hour-unavailable" role="status" class="pl-6 text-amber-300">{{ slotHourUnavailableText }}</p>
      </div>

      <div
        v-if="switchError !== null"
        data-testid="flow-detail-buy-or-build-switch-error"
        role="alert"
        class="mt-2 border border-red-500/30 bg-red-500/10 p-2 text-red-300"
      >
        <p class="font-semibold">{{ detailText('buyOrBuild.switch.error') }}</p>
        <p class="mt-0.5 break-words">{{ switchError }}</p>
      </div>

      <button
        v-if="canSwitch"
        type="button"
        data-testid="flow-detail-buy-or-build-switch"
        :disabled="isSwitching"
        class="mt-2 block rounded-sm border border-cyan-500/40 px-2 py-1 text-cyan-300 hover:bg-cyan-500/10 disabled:cursor-not-allowed disabled:opacity-50"
        @click="askToSwitch"
      >{{ switchLabel }}</button>

      <div
        v-if="canSwitch && isAwaitingConfirmation"
        data-testid="flow-detail-buy-or-build-switch-confirmation"
        role="group"
        class="mt-2 space-y-2 border border-amber-500/40 bg-amber-500/10 p-2 text-slate-200"
      >
        <p>{{ switchConfirmation }}</p>
        <div class="flex gap-2">
          <button
            type="button"
            data-testid="flow-detail-buy-or-build-switch-confirm"
            :disabled="isSwitching"
            class="rounded-sm border border-cyan-500/40 bg-cyan-500/10 px-2 py-1 text-cyan-300 hover:bg-cyan-500/20 disabled:cursor-not-allowed disabled:opacity-50"
            @click="confirmSwitch(row)"
          >{{ detailText('buyOrBuild.switch.confirm') }}</button>
          <button
            type="button"
            data-testid="flow-detail-buy-or-build-switch-cancel"
            :disabled="isSwitching"
            class="rounded-sm border border-slate-600 px-2 py-1 text-slate-300 hover:bg-slate-700/40 disabled:cursor-not-allowed disabled:opacity-50"
            @click="cancelSwitch"
          >{{ t('common.actions.cancel') }}</button>
        </div>
      </div>
    </template>
  </div>
</template>
