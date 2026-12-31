<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { jobStationsOf, lackingStationsOf } from './sourcingToAct'
import type { ContainerStockStation, ContainerVerification, StationQuantity, TypeStationQuantities } from '@/stores/group-industry/types'

const props = defineProps<{
  verification: ContainerVerification
  quantities: TypeStationQuantities | null
}>()

const { t } = useI18n()
const { formatNumber } = useFormatters()

const holdings = computed<ContainerStockStation[]>(() => props.verification.stockStations ?? [])

const jobStations = computed<StationQuantity[]>(() => jobStationsOf(props.quantities))

function stationLabel(stationName: string | null): string {
  return stationName ?? t('groupIndustry.container.unknownStation')
}

const lackingStations = computed(() => lackingStationsOf(holdings.value, props.quantities))

const showStock = computed(() => {
  if (holdings.value.length === 0) return false
  const [only] = holdings.value
  const allAtJobStation = holdings.value.length === 1
    && only.locationId !== null
    && jobStations.value.length > 0
    && jobStations.value.every(station => station.locationId === only.locationId)
  return !allAtJobStation
})

const stockText = computed(() => t('groupIndustry.container.stockByStation', {
  stations: holdings.value.map(holding => `${stationLabel(holding.stationName)} ${formatNumber(holding.quantity, 0)}`).join(' · '),
}))

const lackingText = computed(() => t('groupIndustry.container.notAtJobStation', {
  stations: lackingStations.value
    .map(({ station, missing }) => t('groupIndustry.container.stationStillNeeds', { station: stationLabel(station.stationName), quantity: formatNumber(missing, 0) }))
    .join(' · '),
}))
</script>

<template>
  <div v-if="showStock || lackingStations.length > 0">
    <p v-if="showStock" data-testid="container-line-stations" class="mt-0.5 text-xs text-slate-400">{{ stockText }}</p>
    <p v-if="lackingStations.length > 0" data-testid="container-line-stations-warning" class="mt-0.5 text-xs text-amber-300">{{ lackingText }}</p>
  </div>
</template>
