<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import type { InventionUnknownReason, ProfitMarginInventionOption, ProfitMarginRelic } from '@/stores/industry/types'

const props = withDefaults(defineProps<{
  baseProbability: number | null
  unknownReason: InventionUnknownReason | null
  datacores: (string | null)[]
  datacoresCostPerAttempt: number | null
  inventors: { id: string, name: string }[]
  selectedInventorId: string | null
  relics?: ProfitMarginRelic[]
  selectedRelicTypeId?: number | null
  options: ProfitMarginInventionOption[]
  bestDecryptorIndex: number
  selectedDecryptorTypeId: number | null | undefined
  effectiveInventionCost: number | null
  effectiveTotalCost: number | null
  bestMargin: number | null
}>(), {
  relics: () => [],
  selectedRelicTypeId: null,
})

const emit = defineEmits<{
  'select-decryptor': [option: ProfitMarginInventionOption]
  'select-inventor': [characterId: string | null]
  'select-relic': [relicTypeId: number]
}>()

const { t } = useI18n()
const { formatIsk } = useFormatters()
const decryptorGroupName = `decryptor-${useId()}`

function decryptorLabelOf(option: ProfitMarginInventionOption): string {
  return option.decryptorTypeId == null ? t('industry.bpcKitTab.none') : option.decryptorName
}

function isInventionBest(index: number): boolean {
  return index === props.bestDecryptorIndex
}

function isInventionSelected(option: ProfitMarginInventionOption): boolean {
  if (props.selectedDecryptorTypeId === undefined) {
    // Nothing explicitly selected yet: highlight the "best" one
    return isInventionBest(props.options.indexOf(option))
  }
  return option.decryptorTypeId === props.selectedDecryptorTypeId
}

function meTeColor(value: number): string {
  if (value < 0) return 'text-emerald-400'
  if (value > 0) return 'text-red-400'
  return 'text-slate-400'
}

function formatMeTe(value: number): string {
  if (value > 0) return `+${value}`
  if (value === 0) return '+0'
  return String(value)
}

function formatProbability(probability: number | null): string {
  if (probability == null) return t('industry.inventionUnknown.label')
  return `${(probability * 100).toFixed(1)}%`
}

function formatCost(cost: number | null): string {
  if (cost == null) return t('industry.inventionUnknown.label')
  return formatIsk(cost)
}

function onInventorChange(event: Event) {
  const characterId = (event.target as HTMLSelectElement).value
  emit('select-inventor', characterId === '' ? null : characterId)
}

function onRelicChange(event: Event) {
  emit('select-relic', Number((event.target as HTMLSelectElement).value))
}

function relicLabel(relic: ProfitMarginRelic): string {
  return t('industry.margins.relicOption', {
    name: relic.name ?? t('common.unknownName'),
    probability: formatProbability(relic.baseProbability),
    runs: relic.runs,
  })
}

function formatAttempts(attempts: number | null): string {
  if (attempts == null) return t('industry.inventionUnknown.label')
  return attempts.toFixed(1)
}

function formatCostDelta(delta: number | null): string {
  if (delta == null || delta === 0) return '—'
  return `${delta > 0 ? '+' : ''}${formatIsk(delta)}`
}

function deltaColor(delta: number | null): string {
  if (delta == null || delta === 0) return 'text-slate-500'
  return delta < 0 ? 'text-emerald-400' : 'text-red-400'
}

function formatMargin(margin: number | null): string {
  if (margin == null) return t('industry.inventionUnknown.label')
  return `${margin >= 0 ? '+' : ''}${margin.toFixed(1)}%`
}

function marginColor(margin: number | null): string {
  if (margin == null) return 'text-slate-500'
  return margin >= 0 ? 'text-emerald-400' : 'text-red-400'
}

function selectedDecryptorName(): string {
  if (props.selectedDecryptorTypeId !== undefined) {
    const chosenOption = props.options.find(option => option.decryptorTypeId === props.selectedDecryptorTypeId)
    if (chosenOption != null) return chosenOption.decryptorName
  }
  if (props.bestDecryptorIndex >= 0 && props.bestDecryptorIndex < props.options.length) {
    return props.options[props.bestDecryptorIndex].decryptorName
  }
  return t('industry.bpcKitTab.none')
}
</script>

<template>
  <div class="eve-card overflow-hidden">
    <div class="px-4 py-3 border-b border-slate-800">
      <div class="flex items-center justify-between flex-wrap gap-2">
        <div class="flex items-center gap-2">
          <svg class="w-4 h-4 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
          </svg>
          <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.margins.inventionTitle') }}</h4>
        </div>
        <div class="flex items-center gap-4 text-xs text-slate-500">
          <span>{{ t('industry.bpcKitTab.baseProbability') }}: <span class="text-cyan-400 font-mono">{{ formatProbability(props.baseProbability) }}</span></span>
          <span class="text-slate-500">|</span>
          <span>{{ t('industry.bpcKitTab.datacoresLabel') }}: <span class="text-slate-400">{{ props.datacores.map(name => name ?? t('common.unknownName')).join(' + ') }}</span></span>
          <template v-if="props.relics.length > 0">
            <span class="text-slate-500">|</span>
            <label class="flex items-center gap-1">{{ t('industry.margins.relicLabel') }}:
              <select
                data-test="relic-select"
                class="bg-slate-800 border border-slate-700 rounded-sm text-slate-200 px-1.5 py-0.5"
                :value="props.selectedRelicTypeId ?? ''"
                @change="onRelicChange"
              >
                <option v-for="relic in props.relics" :key="relic.typeId" :value="relic.typeId">{{ relicLabel(relic) }}</option>
              </select>
            </label>
          </template>
          <span class="text-slate-500">|</span>
          <label class="flex items-center gap-1">{{ t('industry.margins.inventorLabel') }}:
            <select
              data-test="inventor-select"
              class="bg-slate-800 border border-slate-700 rounded-sm text-slate-200 px-1.5 py-0.5"
              :value="props.selectedInventorId ?? ''"
              @change="onInventorChange"
            >
              <option value="">{{ t('industry.margins.withoutSkills') }}</option>
              <option v-for="inventor in props.inventors" :key="inventor.id" :value="inventor.id">{{ inventor.name }}</option>
            </select>
          </label>
          <span class="text-slate-500">|</span>
          <span>{{ t('industry.margins.datacoresCostPerAttempt') }}: <span class="text-slate-400 font-mono">{{ formatCost(props.datacoresCostPerAttempt) }}</span></span>
        </div>
      </div>
      <p v-if="props.unknownReason != null" class="mt-2 text-xs text-amber-400">
        {{ t(`industry.inventionUnknown.${props.unknownReason}`) }}
      </p>
    </div>

    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead>
          <tr class="border-b border-slate-700 text-slate-400 text-xs uppercase tracking-wider">
            <th class="text-center py-2.5 px-2 w-8"></th>
            <th class="text-left py-2.5 px-3">{{ t('industry.bpcKitTab.decryptor') }}</th>
            <th class="text-center py-2.5 px-2">{{ t('industry.bpcKitTab.me') }}</th>
            <th class="text-center py-2.5 px-2">{{ t('industry.bpcKitTab.te') }}</th>
            <th class="text-center py-2.5 px-2">{{ t('industry.bpcKitTab.runsBpc') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.probability') }} <span v-if="props.selectedInventorId == null" class="normal-case tracking-normal text-slate-500">{{ t('industry.margins.probabilityWithoutSkills') }}</span></th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.attemptsCol') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.manufacturingJobsCol') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.decryptorCostCol') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.costPerUnitCol') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.deltaPerUnitCol') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.inventionCostCol') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.totalProdCost') }}</th>
            <th class="text-right py-2.5 px-3">{{ t('industry.margins.bestMarginCol') }}</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-800">
          <tr
            v-for="(option, index) in props.options"
            :key="option.decryptorTypeId ?? 'none'"
            :class="[
              'relative group cursor-pointer transition-colors',
              isInventionBest(index) ? 'bg-emerald-500/5 hover:bg-emerald-500/10 border-l-2 border-l-emerald-500' : '',
              !isInventionBest(index) && isInventionSelected(option) ? 'bg-cyan-500/10 hover:bg-cyan-500/15' : '',
              !isInventionBest(index) && !isInventionSelected(option) ? 'hover:bg-slate-800/50' : '',
            ]"
            @click="emit('select-decryptor', option)"
          >
            <!-- Radio -->
            <td class="relative py-2.5 px-2 text-center">
              <input
                type="radio"
                :name="decryptorGroupName"
                :checked="isInventionSelected(option)"
                :aria-label="decryptorLabelOf(option)"
                class="peer sr-only"
                @click.stop
                @change="emit('select-decryptor', option)"
              >
              <div
                v-if="isInventionSelected(option)"
                aria-hidden="true"
                class="w-3.5 h-3.5 rounded-full border-2 border-cyan-500 mx-auto flex items-center justify-center peer-focus-visible:ring-2 peer-focus-visible:ring-cyan-300"
                style="box-shadow: 0 0 0 2px rgba(6, 182, 212, 0.3)"
              >
                <div class="w-1.5 h-1.5 rounded-full bg-cyan-400"></div>
              </div>
              <div
                v-else
                aria-hidden="true"
                class="w-3.5 h-3.5 rounded-full border border-slate-600 mx-auto peer-focus-visible:ring-2 peer-focus-visible:ring-cyan-300"
              ></div>
            </td>

            <!-- Decryptor name -->
            <td class="py-2.5 px-3">
              <div v-if="option.decryptorTypeId == null" class="text-slate-400 italic">
                {{ t('industry.bpcKitTab.none') }}
              </div>
              <div v-else class="flex items-center gap-2">
                <span :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-200'">
                  {{ option.decryptorName }}
                </span>
                <span
                  v-if="isInventionBest(index)"
                  class="text-xs uppercase tracking-wider px-1.5 py-0.5 bg-emerald-500/20 text-emerald-400 rounded-sm font-semibold"
                >{{ t('industry.margins.best') }}</span>
              </div>
            </td>

            <!-- ME -->
            <td class="py-2.5 px-2 text-center font-mono" :class="[meTeColor(-option.me), isInventionBest(index) ? 'font-semibold' : '']">
              {{ formatMeTe(-option.me) }}
            </td>

            <!-- TE -->
            <td class="py-2.5 px-2 text-center font-mono" :class="[meTeColor(-option.te), isInventionBest(index) ? 'font-semibold' : '']">
              {{ formatMeTe(-option.te) }}
            </td>

            <!-- Runs/BPC -->
            <td class="py-2.5 px-2 text-center font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ option.runs }}
            </td>

            <!-- Probability -->
            <td class="py-2.5 px-3 text-right font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ formatProbability(option.probability) }}
            </td>

            <td class="py-2.5 px-3 text-right font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ formatAttempts(option.expectedAttempts) }}
            </td>

            <td class="py-2.5 px-3 text-right font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ option.manufacturingJobs }}
            </td>

            <td class="py-2.5 px-3 text-right font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ formatCost(option.decryptorCost) }}
            </td>

            <td class="py-2.5 px-3 text-right font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ formatCost(option.costPerUnit) }}
            </td>

            <td class="py-2.5 px-3 text-right font-mono" :class="deltaColor(option.costPerUnitDelta)">
              {{ formatCostDelta(option.costPerUnitDelta) }}
            </td>

            <!-- Invention Cost -->
            <td class="py-2.5 px-3 text-right font-mono" :class="isInventionBest(index) ? 'text-slate-100 font-semibold' : 'text-slate-300'">
              {{ formatCost(option.inventionCost) }}
            </td>

            <!-- Total Production Cost -->
            <td class="py-2.5 px-3 text-right font-mono" :class="[
              isInventionBest(index) ? 'text-cyan-400 font-bold' : '',
              isInventionSelected(option) && !isInventionBest(index) ? 'text-cyan-400 font-semibold' : '',
              !isInventionSelected(option) && !isInventionBest(index) ? 'text-slate-300' : '',
            ]">
              {{ formatCost(option.totalProductionCost) }}
            </td>

            <!-- Best Margin -->
            <td class="py-2.5 px-3 text-right font-mono" :class="[
              marginColor(option.bestMargin),
              isInventionBest(index) ? 'font-bold' : '',
            ]">
              {{ formatMargin(option.bestMargin) }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Footer -->
    <div class="px-4 py-3 border-t border-slate-800">
      <div class="text-xs text-slate-500">
        {{ t('industry.margins.inventionFooterNote') }}
      </div>
    </div>

    <!-- Selected decryptor summary (below table) -->
    <div class="px-4 py-3 border-t border-slate-700 bg-slate-800/40">
      <div class="flex items-center justify-between flex-wrap gap-3">
        <div class="flex items-center gap-3">
          <svg class="w-4 h-4 text-cyan-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <div>
            <span class="text-xs text-slate-500 uppercase tracking-wider">{{ t('industry.margins.selectedDecryptor') }}</span>
            <p class="text-sm text-slate-200 font-medium">
              {{ selectedDecryptorName() }}
            </p>
          </div>
        </div>
        <div class="flex items-center gap-6">
          <div class="text-right">
            <span class="text-xs text-slate-500 uppercase tracking-wider block">{{ t('industry.margins.inventionCostCol') }}</span>
            <span class="font-mono text-slate-200 font-semibold">{{ formatCost(props.effectiveInventionCost) }}</span>
          </div>
          <div class="text-right">
            <span class="text-xs text-slate-500 uppercase tracking-wider block">{{ t('industry.margins.totalProdCost') }}</span>
            <span class="font-mono text-cyan-400 font-bold">{{ formatCost(props.effectiveTotalCost) }}</span>
          </div>
          <div class="text-right">
            <span class="text-xs text-slate-500 uppercase tracking-wider block">{{ t('industry.margins.bestMarginCol') }}</span>
            <span
              class="font-mono font-bold"
              :class="marginColor(props.bestMargin)"
            >{{ formatMargin(props.bestMargin) }}</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
