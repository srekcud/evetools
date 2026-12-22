<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { usePiCompanionChecksStore } from '@/stores/planetaryCompanionChecks'
import type { TransferAssignment } from '@/utils/planetaryCompanion'
import type { SupplyHolderCharacter } from '@/utils/planetarySupply'

const ICON_SIZE = 32
const WHOLE_NUMBER = 0

defineProps<{
  assignment: TransferAssignment
  homeUnset: boolean
  staleHolders: readonly SupplyHolderCharacter[]
}>()

const emit = defineEmits<{ 'open-stock': [] }>()
const { t } = useI18n()
const { formatNumber, formatDateTime } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const checks = usePiCompanionChecksStore()

function typeLabel(typeId: number, typeName: string | null): string {
  return typeName ?? `#${typeId}`
}

function quantityText(quantity: number | null): string {
  return quantity === null ? t('pi.supply.unknown') : formatNumber(quantity, WHOLE_NUMBER)
}

function volumeText(volumeM3: number | null): string {
  return volumeM3 === null ? t('pi.supply.unknown') : `${formatNumber(volumeM3, WHOLE_NUMBER)} m³`
}

function shortfallText(shortfall: TransferAssignment['shortfalls'][number]): string {
  const label = t('pi.supply.pickup.shortfall')
  if (shortfall.quantity === null) return `${label} ${t('pi.supply.unknown')}`
  return `${label} ${quantityText(shortfall.quantity)} · ${volumeText(shortfall.volumeM3)}`
}

function unknownReasonText(reason: string | null): string {
  return reason === null ? t('pi.supply.unknown') : t(`pi.supply.transfer.reasons.${reason}`)
}

function lineCount(donor: TransferAssignment['donors'][number]): number {
  return donor.recipients.reduce((sum, recipient) => sum + recipient.lines.length, 0)
}

function isDonorDone(donor: TransferAssignment['donors'][number]): boolean {
  return donor.recipients.every(recipient => recipient.lines.every(line => checks.isChecked(line.checkKey)))
}
</script>

<template>
  <div class="space-y-2" data-testid="pi-companion-transfers">
    <p
      v-if="homeUnset"
      class="flex flex-wrap items-center gap-2 border-l-2 border-amber-500 bg-amber-500/10 px-2 py-1.5 text-xs text-amber-300"
      data-testid="pi-companion-home-unset"
    >
      <span>{{ t('pi.supply.transfer.homeUnset') }}</span>
      <button
        type="button"
        class="text-cyan-300 hover:text-cyan-200 hover:underline"
        data-testid="pi-companion-open-stock"
        @click="emit('open-stock')"
      >{{ t('pi.supply.pickup.openStock') }}</button>
    </p>

    <p
      v-for="holder in assignment.unknownHolders"
      :key="`unknown-holder-${holder.characterId}`"
      class="border-l-2 border-slate-600 bg-white/[0.03] px-2 py-1.5 text-xs italic text-slate-400"
      data-testid="pi-companion-assets-unknown"
    >{{ t('pi.supply.transfer.assetsUnknown', { name: holder.characterName, reason: unknownReasonText(holder.reason) }) }}</p>

    <p
      v-for="holder in staleHolders"
      :key="`stale-holder-${holder.characterId}`"
      class="border-l-2 border-orange-500 bg-orange-500/10 px-2 py-1.5 text-xs text-orange-300"
      data-testid="pi-companion-assets-stale"
    >{{ t('pi.supply.transfer.assetsStale', { name: holder.characterName, date: holder.assetsReadAt === null ? t('pi.supply.unknown') : formatDateTime(holder.assetsReadAt) }) }}</p>

    <p
      v-for="recipient in assignment.unknownRecipients"
      :key="`unknown-recipient-${recipient.characterId}`"
      class="border-l-2 border-slate-600 bg-white/[0.03] px-2 py-1.5 text-xs italic text-slate-400"
      data-testid="pi-companion-recipient-unknown"
    >{{ t('piCompanion.transfers.recipientUnknown', { name: recipient.characterName }) }}</p>

    <p
      v-if="assignment.donors.length === 0 && assignment.shortfalls.length === 0 && assignment.unknownRecipients.length === 0 && !homeUnset"
      class="py-6 text-center text-sm text-slate-500"
      data-testid="pi-companion-transfers-empty"
    >{{ t('piCompanion.transfers.empty') }}</p>

    <details
      v-for="donor in assignment.donors"
      :key="donor.characterId"
      open
      class="group"
      data-testid="pi-companion-donor"
    >
      <summary class="flex cursor-pointer list-none items-center gap-1.5 text-[10.5px] font-bold uppercase tracking-[0.14em] text-cyan-400">
        <span class="text-[9px] text-slate-500 group-open:rotate-90">▸</span>
        <span class="min-w-0 truncate" :title="donor.characterName">{{ t('piCompanion.transfers.donor', { name: donor.characterName }) }}</span>
        <span class="font-mono font-normal normal-case tracking-normal text-slate-400">{{ lineCount(donor) }}</span>
        <span v-if="isDonorDone(donor)" class="font-semibold normal-case tracking-normal text-emerald-400">{{ t('piCompanion.transfers.given') }}</span>
        <span class="h-px flex-1 bg-gradient-to-r from-cyan-400/50 to-transparent" />
      </summary>

      <div v-for="recipient in donor.recipients" :key="recipient.characterId">
        <p class="mb-1 mt-2 flex items-baseline gap-1.5 text-xs font-semibold text-slate-200">
          <span class="text-cyan-400">→</span>
          <span class="min-w-0 truncate" :title="recipient.characterName">{{ recipient.characterName }}</span>
          <span class="ml-auto whitespace-nowrap font-mono text-[11.5px] font-normal text-slate-300">
            <em class="mr-1 text-[10px] uppercase not-italic tracking-wider text-slate-500">{{ t('pi.supply.total') }}</em>{{ volumeText(recipient.totalM3) }}
          </span>
        </p>

        <div
          v-for="line in recipient.lines"
          :key="line.checkKey"
          class="mb-1 grid grid-cols-[34px_1fr_auto] items-center gap-2 border-l-2 border-cyan-400 bg-gradient-to-r from-cyan-400/10 to-white/[0.02] py-1 pr-1.5 transition-opacity"
          :class="{ 'opacity-40': checks.isChecked(line.checkKey) }"
          data-testid="pi-companion-transfer"
        >
          <img
            :src="getTypeIconUrl(line.typeId, ICON_SIZE)"
            alt=""
            class="ml-1 h-[30px] w-[30px] bg-black"
            @error="onImageError"
          >
          <div class="min-w-0">
            <p class="truncate text-[13.5px] font-semibold leading-tight text-slate-100" :title="typeLabel(line.typeId, line.typeName)">{{ typeLabel(line.typeId, line.typeName) }}</p>
            <p class="truncate font-mono text-[11.5px] text-slate-400">×{{ formatNumber(line.quantity, WHOLE_NUMBER) }} · {{ volumeText(line.volumeM3) }}</p>
          </div>
          <label class="flex cursor-pointer items-center gap-1 whitespace-nowrap text-[10.5px] uppercase tracking-wider" :class="checks.isChecked(line.checkKey) ? 'text-emerald-400' : 'text-slate-400'">
            <input
              type="checkbox"
              class="h-3.5 w-3.5 cursor-pointer accent-emerald-400"
              :checked="checks.isChecked(line.checkKey)"
              data-testid="pi-companion-transfer-check"
              @click="checks.toggle(line.checkKey)"
            >
            {{ t('piCompanion.transfers.given') }}
          </label>
        </div>
      </div>
    </details>

    <section v-if="assignment.shortfalls.length > 0" class="pt-1">
      <p class="mb-1 text-[10.5px] font-bold uppercase tracking-[0.14em] text-amber-400">{{ t('pi.supply.pickup.shortfall') }}</p>
      <div
        v-for="shortfall in assignment.shortfalls"
        :key="`${shortfall.recipientId}-${shortfall.typeId}`"
        class="mb-1 grid grid-cols-[34px_1fr] items-center gap-2 border-l-2 border-amber-500 bg-gradient-to-r from-amber-500/10 to-white/[0.02] py-1 pr-1.5"
        data-testid="pi-companion-shortfall"
      >
        <img
          :src="getTypeIconUrl(shortfall.typeId, ICON_SIZE)"
          alt=""
          class="ml-1 h-[30px] w-[30px] bg-black"
          @error="onImageError"
        >
        <div class="min-w-0">
          <p class="truncate text-[13.5px] font-semibold leading-tight text-slate-100" :title="typeLabel(shortfall.typeId, shortfall.typeName)">{{ typeLabel(shortfall.typeId, shortfall.typeName) }}</p>
          <p class="truncate text-[11.5px] text-slate-400" :title="t('piCompanion.transfers.shortfallFor', { name: shortfall.recipientName })">{{ t('piCompanion.transfers.shortfallFor', { name: shortfall.recipientName }) }}</p>
          <p class="font-mono text-[11.5px] font-semibold text-amber-400">{{ shortfallText(shortfall) }}</p>
        </div>
      </div>
    </section>
  </div>
</template>
