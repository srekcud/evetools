<script setup lang="ts">
import { ref, onMounted, reactive, watch, useId, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useStructuresStore } from '@/stores/industry/structures'
import { apiRequest } from '@/services/api'
import { useCombobox } from '@/composables/useCombobox'

const { t } = useI18n()
const uid = useId()

const store = useStructuresStore()

interface SolarSystemResult {
  solarSystemId: number
  solarSystemName: string
  security: number
  regionName: string
}

const mfgQuery = ref('')
const mfgResults = ref<SolarSystemResult[]>([])
const mfgDropdown = ref(false)
let mfgTimeout: ReturnType<typeof setTimeout> | null = null

const rxnQuery = ref('')
const rxnResults = ref<SolarSystemResult[]>([])
const rxnDropdown = ref(false)
let rxnTimeout: ReturnType<typeof setTimeout> | null = null

const hubQuery = ref('')
const hubResults = ref<SolarSystemResult[]>([])
const hubDropdown = ref(false)
let hubTimeout: ReturnType<typeof setTimeout> | null = null

onMounted(() => {
  store.fetchUserSettings()
})

function securityColor(sec: number): string {
  if (sec >= 0.5) return 'text-emerald-400'
  if (sec > 0.0) return 'text-amber-400'
  return 'text-red-400'
}

async function searchSystems(query: string, target: 'mfg' | 'rxn' | 'hub') {
  if (query.length < 2) {
    if (target === 'mfg') mfgResults.value = []
    else if (target === 'rxn') rxnResults.value = []
    else hubResults.value = []
    return
  }
  try {
    const data = await apiRequest<SolarSystemResult[]>(
      `/sde/solar-systems?q=${encodeURIComponent(query)}`,
    )
    if (target === 'mfg') {
      mfgResults.value = data
      mfgDropdown.value = true
    } else if (target === 'rxn') {
      rxnResults.value = data
      rxnDropdown.value = true
    } else {
      hubResults.value = data
      hubDropdown.value = true
    }
  } catch {
    // silent
  }
}

watch(mfgQuery, (q) => {
  if (mfgTimeout) clearTimeout(mfgTimeout)
  if (q.length < 2) { mfgResults.value = []; return }
  mfgTimeout = setTimeout(() => searchSystems(q, 'mfg'), 300)
})

watch(rxnQuery, (q) => {
  if (rxnTimeout) clearTimeout(rxnTimeout)
  if (q.length < 2) { rxnResults.value = []; return }
  rxnTimeout = setTimeout(() => searchSystems(q, 'rxn'), 300)
})

watch(hubQuery, (q) => {
  if (hubTimeout) clearTimeout(hubTimeout)
  if (q.length < 2) { hubResults.value = []; return }
  hubTimeout = setTimeout(() => searchSystems(q, 'hub'), 300)
})

async function selectMfgSystem(system: SolarSystemResult) {
  mfgQuery.value = ''
  mfgResults.value = []
  mfgDropdown.value = false
  await store.updateUserSettings({
    favoriteManufacturingSystemId: system.solarSystemId,
  })
}

async function selectRxnSystem(system: SolarSystemResult) {
  rxnQuery.value = ''
  rxnResults.value = []
  rxnDropdown.value = false
  await store.updateUserSettings({
    favoriteReactionSystemId: system.solarSystemId,
  })
}

async function selectHubSystem(system: SolarSystemResult) {
  hubQuery.value = ''
  hubResults.value = []
  hubDropdown.value = false
  await store.updateUserSettings({
    courierHubSolarSystemId: system.solarSystemId,
  })
}

async function clearMfgSystem() {
  await store.updateUserSettings({
    favoriteManufacturingSystemId: 0,
  })
}

async function clearRxnSystem() {
  await store.updateUserSettings({
    favoriteReactionSystemId: 0,
  })
}

function systemCombobox(
  items: Ref<SolarSystemResult[]>,
  isOpen: Ref<boolean>,
  onSelect: (system: SolarSystemResult) => void,
) {
  return reactive(useCombobox({
    items,
    isOpen,
    label: () => t('industry.favoriteSystems.searchSystem'),
    onSelect,
  }))
}

const mfgCombobox = systemCombobox(mfgResults, mfgDropdown, selectMfgSystem)
const rxnCombobox = systemCombobox(rxnResults, rxnDropdown, selectRxnSystem)
const hubCombobox = systemCombobox(hubResults, hubDropdown, selectHubSystem)
</script>

<template>
  <div class="mb-6 p-4 bg-slate-800/50 rounded-lg border border-slate-700">
    <h4 class="text-sm font-medium text-slate-300 mb-3">{{ t('industry.favoriteSystems.title') }}</h4>
    <p class="text-xs text-slate-500 mb-4">
      {{ t('industry.favoriteSystems.description') }}
    </p>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <!-- Manufacturing favorite -->
      <div>
        <label :for="`${uid}-mfg`" class="block text-xs text-slate-400 mb-1">{{ t('industry.favoriteSystems.manufacturing') }}</label>
        <div class="relative">
          <div v-if="store.userSettings?.favoriteManufacturingSystemId" class="flex items-center gap-2 bg-slate-700 rounded-lg px-3 py-2">
            <span class="text-sm text-slate-200 flex-1">
              {{ store.userSettings.favoriteManufacturingSystemName || `#${store.userSettings.favoriteManufacturingSystemId}` }}
            </span>
            <button @click="clearMfgSystem" class="text-slate-400 hover:text-red-400" :aria-label="t('common.actions.clear')">
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
          <div v-else>
            <input
              v-model="mfgQuery"
              v-bind="mfgCombobox.inputAttributes"
              :id="`${uid}-mfg`"
              type="text"
              :placeholder="t('industry.favoriteSystems.searchSystem')"
              class="w-full bg-slate-700 border border-slate-600 rounded-lg px-3 py-2 text-sm focus:outline-hidden focus:border-cyan-500 placeholder-slate-500"
              @blur="mfgCombobox.onBlur"
              @keydown="mfgCombobox.onKeydown"
            />
            <p role="status" class="sr-only">{{ mfgCombobox.statusMessage }}</p>
            <div v-if="mfgDropdown && mfgResults.length > 0" v-bind="mfgCombobox.listboxAttributes" class="absolute z-20 mt-1 w-full bg-slate-800 border border-slate-700 rounded-lg shadow-xl max-h-48 overflow-y-auto" @mousedown.prevent>
              <div
                v-for="(sys, index) in mfgResults"
                :key="sys.solarSystemId"
                v-bind="mfgCombobox.optionAttributes(index)"
                role="option"
                tabindex="-1"
                :aria-selected="mfgCombobox.isActive(index)"
                @keydown.enter.self.stop.prevent="selectMfgSystem(sys)"
                :class="['w-full px-3 py-2 text-left hover:bg-slate-700 text-sm flex items-center justify-between cursor-pointer', { 'bg-slate-700': mfgCombobox.isActive(index) }]"
                @click="selectMfgSystem(sys)"
              >
                <span class="text-slate-200">{{ sys.solarSystemName }}</span>
                <span class="text-xs flex items-center gap-2">
                  <span :class="securityColor(sys.security)">{{ sys.security.toFixed(1) }}</span>
                  <span class="text-slate-500">{{ sys.regionName }}</span>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Reaction favorite -->
      <div>
        <label :for="`${uid}-rxn`" class="block text-xs text-slate-400 mb-1">{{ t('industry.favoriteSystems.reactions') }}</label>
        <div class="relative">
          <div v-if="store.userSettings?.favoriteReactionSystemId" class="flex items-center gap-2 bg-slate-700 rounded-lg px-3 py-2">
            <span class="text-sm text-slate-200 flex-1">
              {{ store.userSettings.favoriteReactionSystemName || `#${store.userSettings.favoriteReactionSystemId}` }}
            </span>
            <button @click="clearRxnSystem" class="text-slate-400 hover:text-red-400" :aria-label="t('common.actions.clear')">
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
          <div v-else>
            <input
              v-model="rxnQuery"
              v-bind="rxnCombobox.inputAttributes"
              :id="`${uid}-rxn`"
              type="text"
              :placeholder="t('industry.favoriteSystems.searchSystem')"
              class="w-full bg-slate-700 border border-slate-600 rounded-lg px-3 py-2 text-sm focus:outline-hidden focus:border-cyan-500 placeholder-slate-500"
              @blur="rxnCombobox.onBlur"
              @keydown="rxnCombobox.onKeydown"
            />
            <p role="status" class="sr-only">{{ rxnCombobox.statusMessage }}</p>
            <div v-if="rxnDropdown && rxnResults.length > 0" v-bind="rxnCombobox.listboxAttributes" class="absolute z-20 mt-1 w-full bg-slate-800 border border-slate-700 rounded-lg shadow-xl max-h-48 overflow-y-auto" @mousedown.prevent>
              <div
                v-for="(sys, index) in rxnResults"
                :key="sys.solarSystemId"
                v-bind="rxnCombobox.optionAttributes(index)"
                role="option"
                tabindex="-1"
                :aria-selected="rxnCombobox.isActive(index)"
                @keydown.enter.self.stop.prevent="selectRxnSystem(sys)"
                :class="['w-full px-3 py-2 text-left hover:bg-slate-700 text-sm flex items-center justify-between cursor-pointer', { 'bg-slate-700': rxnCombobox.isActive(index) }]"
                @click="selectRxnSystem(sys)"
              >
                <span class="text-slate-200">{{ sys.solarSystemName }}</span>
                <span class="text-xs flex items-center gap-2">
                  <span :class="securityColor(sys.security)">{{ sys.security.toFixed(1) }}</span>
                  <span class="text-slate-500">{{ sys.regionName }}</span>
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Courier hub -->
      <div>
        <label :for="`${uid}-hub`" class="block text-xs text-slate-400 mb-1">{{ t('industry.favoriteSystems.courierHub') }}</label>
        <div class="relative">
          <div data-testid="courier-hub-current" class="flex items-center gap-2 bg-slate-700 rounded-lg px-3 py-2">
            <span class="text-sm text-slate-200 flex-1">
              {{ store.userSettings?.courierHubSolarSystemName || (store.userSettings ? `#${store.userSettings.courierHubSolarSystemId}` : '') }}
            </span>
          </div>
          <input
            v-model="hubQuery"
            v-bind="hubCombobox.inputAttributes"
            :id="`${uid}-hub`"
            data-testid="courier-hub-search"
            type="text"
            :placeholder="t('industry.favoriteSystems.searchSystem')"
            class="mt-2 w-full bg-slate-700 border border-slate-600 rounded-lg px-3 py-2 text-sm focus:outline-hidden focus:border-cyan-500 placeholder-slate-500"
            @blur="hubCombobox.onBlur"
            @keydown="hubCombobox.onKeydown"
          />
          <p role="status" class="sr-only">{{ hubCombobox.statusMessage }}</p>
          <div v-if="hubDropdown && hubResults.length > 0" v-bind="hubCombobox.listboxAttributes" class="absolute z-20 mt-1 w-full bg-slate-800 border border-slate-700 rounded-lg shadow-xl max-h-48 overflow-y-auto" @mousedown.prevent>
            <div
              v-for="(sys, index) in hubResults"
              :key="sys.solarSystemId"
              v-bind="hubCombobox.optionAttributes(index)"
              role="option"
              tabindex="-1"
              :aria-selected="hubCombobox.isActive(index)"
              @keydown.enter.self.stop.prevent="selectHubSystem(sys)"
              :data-testid="`courier-hub-result-${sys.solarSystemId}`"
              :class="['w-full px-3 py-2 text-left hover:bg-slate-700 text-sm flex items-center justify-between cursor-pointer', { 'bg-slate-700': hubCombobox.isActive(index) }]"
              @click="selectHubSystem(sys)"
            >
              <span class="text-slate-200">{{ sys.solarSystemName }}</span>
              <span class="text-xs flex items-center gap-2">
                <span :class="securityColor(sys.security)">{{ sys.security.toFixed(1) }}</span>
                <span class="text-slate-500">{{ sys.regionName }}</span>
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
