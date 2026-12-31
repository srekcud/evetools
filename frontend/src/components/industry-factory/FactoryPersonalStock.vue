<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFactoryStore } from '@/stores/industry/factory'
import type { PersonalStockContainer, PersonalStockStationChoice } from '@/stores/industry/types'

const { t, te } = useI18n()
const store = useFactoryStore()
const typedItemId = ref('')

const containers = computed(() => store.personalContainers ?? [])
const itemId = computed(() => (/^\d+$/.test(typedItemId.value.trim()) ? Number(typedItemId.value.trim()) : null))

function reasonOf(container: PersonalStockContainer): string {
  const key = `industryFactory.personalStock.unknownReason.${container.unknownReason}`
  return container.unknownReason !== null && te(key) ? t(key) : t('industryFactory.personalStock.unknownReason.other')
}

function placeOf(container: PersonalStockContainer): string {
  return [container.divisionName, container.stationName].filter((part): part is string => part !== null).join(' · ')
}

async function declare(): Promise<void> {
  if (itemId.value === null) return
  if (await store.declareContainer(itemId.value)) typedItemId.value = ''
}

const savedStationIds = computed(() => store.personalStockStations?.locationIds ?? [])
const stationChoices = computed(() => store.personalStockStations?.choices ?? [])
const namedStations = computed(() => stationChoices.value.filter(choice => choice.locationName !== null))
const unnamedStations = computed(() => stationChoices.value.filter(choice => choice.locationName === null))

function isCounted(choice: PersonalStockStationChoice): boolean {
  return savedStationIds.value.includes(choice.locationId)
}

async function toggleStation(choice: PersonalStockStationChoice, event: Event): Promise<void> {
  const checkbox = event.target as HTMLInputElement
  const counted = checkbox.checked
  const next = counted
    ? [...savedStationIds.value, choice.locationId]
    : savedStationIds.value.filter(locationId => locationId !== choice.locationId)
  if (!(await store.updatePersonalStockStations(next))) checkbox.checked = !counted
}

onMounted(() => {
  store.fetchPersonalContainers()
  store.fetchPersonalStockStations()
})
</script>

<template>
  <section data-testid="factory-personal-stock" class="mb-8">
    <div class="flex items-baseline gap-3 mb-3">
      <h2 class="text-lg font-semibold text-slate-100">{{ t('industryFactory.personalStock.title') }}</h2>
      <span class="text-sm text-slate-400">{{ t('industryFactory.personalStock.subtitle') }}</span>
    </div>

    <p v-if="store.personalContainers === null && store.error" class="text-sm text-red-400">{{ store.error }}</p>
    <p v-else-if="store.personalContainers === null" class="text-sm text-slate-400">{{ t('common.actions.loading') }}</p>
    <p v-else-if="containers.length === 0" data-testid="factory-container-empty" class="mb-3 text-sm text-slate-400">{{ t('industryFactory.personalStock.empty') }}</p>

    <div v-if="containers.length > 0" class="overflow-x-auto bg-slate-900 rounded-xl border border-slate-800 mb-3">
      <table class="w-full text-sm">
        <thead>
          <tr class="text-left text-xs uppercase tracking-wider text-slate-500">
            <th class="px-3 py-2">{{ t('industryFactory.personalStock.columns.container') }}</th>
            <th class="px-3 py-2">{{ t('industryFactory.personalStock.columns.place') }}</th>
            <th class="px-3 py-2">{{ t('industryFactory.personalStock.columns.reading') }}</th>
            <th class="px-3 py-2"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="container in containers" :key="container.id" data-testid="factory-container-row" :data-status="container.status" class="border-t border-slate-800">
            <td class="px-3 py-2 text-slate-200">{{ container.name }}</td>
            <td class="px-3 py-2 text-slate-400">{{ placeOf(container) }}</td>
            <td class="px-3 py-2">
              <span v-if="container.status === 'known' && container.itemCount !== null" data-testid="factory-container-items" class="text-slate-200">{{ t('industryFactory.personalStock.items', container.itemCount) }}</span>
              <span v-else class="text-amber-400" data-unknown="true">{{ reasonOf(container) }}</span>
            </td>
            <td class="px-3 py-2 text-right">
              <button
                type="button"
                data-testid="factory-container-remove"
                class="px-3 py-1 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-xs transition-colors"
                @click="store.removeContainer(container.id)"
              >{{ t('industryFactory.personalStock.remove') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <form class="flex flex-wrap items-center gap-3" @submit.prevent="declare">
      <label class="text-sm text-slate-400" for="factory-container-item-id">{{ t('industryFactory.personalStock.itemIdLabel') }}</label>
      <input
        id="factory-container-item-id"
        v-model="typedItemId"
        aria-describedby="factory-container-item-id-help"
        data-testid="factory-container-declare-input"
        type="text"
        inputmode="numeric"
        class="px-3 py-1.5 bg-slate-800 border border-slate-700 rounded-lg text-sm text-slate-200 focus:outline-hidden focus:border-cyan-500"
      />
      <button
        type="button"
        data-testid="factory-container-declare"
        class="px-3 py-1.5 btn-primary disabled:opacity-50 text-sm transition-colors"
        :disabled="itemId === null"
        @click="declare"
      >{{ t('industryFactory.personalStock.declare') }}</button>
    </form>
    <p id="factory-container-item-id-help" class="mt-2 text-xs text-slate-400">{{ t('industryFactory.personalStock.itemIdHelp') }}</p>
    <p v-if="store.declareError" data-testid="factory-container-error" role="alert" class="mt-2 text-sm text-red-400">{{ store.declareError }}</p>

    <div v-if="store.personalStockStations !== null" data-testid="factory-stations" class="mt-6">
      <h3 class="text-sm font-semibold text-slate-200">{{ t('industryFactory.personalStock.stations.title') }}</h3>
      <p class="mb-2 text-xs text-slate-400">{{ t('industryFactory.personalStock.stations.help') }}</p>
      <ul class="grid gap-1 sm:grid-cols-2">
        <li v-for="choice in namedStations" :key="choice.locationId" data-testid="factory-station-option">
          <label class="flex items-center gap-2 text-sm text-slate-200">
            <input type="checkbox" :checked="isCounted(choice)" @change="toggleStation(choice, $event)" />
            <span>{{ choice.locationName }}</span>
            <span v-if="choice.systemName !== null" class="text-xs text-slate-400">{{ choice.systemName }}</span>
          </label>
        </li>
        <li v-for="choice in unnamedStations" :key="choice.locationId" data-testid="factory-station-unknown">
          <label class="flex items-center gap-2 text-sm text-amber-400">
            <input type="checkbox" :checked="isCounted(choice)" @change="toggleStation(choice, $event)" />
            <span>{{ t('industryFactory.personalStock.stations.unknown', { id: choice.locationId }) }}</span>
          </label>
        </li>
      </ul>
      <p v-if="store.stationsError" role="alert" class="mt-2 text-sm text-red-400">{{ store.stationsError }}</p>
    </div>
  </section>
</template>
