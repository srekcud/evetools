<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelMapSvg from '@/components/intel/IntelMapSvg.vue'
import IntelMapToolbar from '@/components/intel/IntelMapToolbar.vue'
import IntelModuleTabs from '@/components/intel/IntelModuleTabs.vue'
import IntelOriginStats from '@/components/intel/IntelOriginStats.vue'
import IntelOwnCharacters from '@/components/intel/IntelOwnCharacters.vue'
import IntelReaderNotice from '@/components/intel/IntelReaderNotice.vue'
import IntelReportFeed from '@/components/intel/IntelReportFeed.vue'
import IntelRoutePlanner from '@/components/intel/IntelRoutePlanner.vue'
import IntelShipTracker from '@/components/intel/IntelShipTracker.vue'
import IntelSystemDetail from '@/components/intel/IntelSystemDetail.vue'
import IntelThreatBanner from '@/components/intel/IntelThreatBanner.vue'
import { useCompanionDetachShortcut } from '@/composables/useCompanionDetachShortcut'
import { useIntelMapView } from '@/composables/useIntelMapView'
import { useIntelReader } from '@/composables/useIntelReader'
import MainLayout from '@/layouts/MainLayout.vue'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useIntelMapStore } from '@/stores/intelMap'
import type { SolarSystemChoice } from '@/types/intel'

const { t } = useI18n()
const intelStore = useIntelMapStore()
const { ownCharacters, selectedCharacterId, originSystem, range, avoidedSolarSystemIds, loading, errors } = storeToRefs(intelStore)
const companion = useIntelCompanionStore()
const view = useIntelMapView()
const { ensureStarted } = useIntelReader()

onMounted(() => void ensureStarted())

useCompanionDetachShortcut(companion.open)

function chooseSystem(system: SolarSystemChoice): void {
  intelStore.chooseOrigin({ id: system.solarSystemId, name: system.solarSystemName })
}
</script>

<template>
  <MainLayout>
    <div>
      <IntelModuleTabs active="map" />
      <IntelReaderNotice />
      <IntelMapToolbar
        v-model:range="range"
        v-model:show-bridges="view.showBridges.value"
        v-model:show-own-characters="view.showOwnCharacters.value"
        v-model:show-kills="view.showKills.value"
        v-model:show-jumps="view.showJumps.value"
        :characters="ownCharacters"
        :selected-character-id="selectedCharacterId"
        :origin-name="originSystem === null ? null : originSystem.name"
        @select-character="intelStore.selectCharacter"
        @choose-system="chooseSystem"
        @detach="companion.open"
      />
      <IntelThreatBanner :threat="view.threat.value" :now-ms="view.now.value" @avoid="view.avoidThreat" />
      <p v-if="errors.characters !== null" role="alert" class="mb-3 text-sm text-red-400">{{ t('intel.map.charactersFailed', { cause: errors.characters }) }}</p>
      <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_360px]">
        <div class="min-w-0 space-y-4">
          <p v-if="originSystem === null && loading.characters" class="rounded-lg border border-slate-800 bg-slate-900/80 px-4 py-10 text-center text-sm text-slate-400">{{ t('intel.map.loading') }}</p>
          <p v-else-if="originSystem === null" class="rounded-lg border border-slate-800 bg-slate-900/80 px-4 py-10 text-center text-sm text-slate-300">{{ t('intel.map.positionUnknown') }}</p>
          <p v-else-if="errors.map !== null" role="alert" class="rounded-lg border border-red-500/30 bg-red-500/10 px-4 py-6 text-sm text-red-300">{{ t('intel.map.failed', { cause: errors.map }) }}</p>
          <p v-else-if="view.systems.value.length === 0" class="rounded-lg border border-slate-800 bg-slate-900/80 px-4 py-10 text-center text-sm text-slate-400">{{ t('intel.map.loading') }}</p>
          <template v-else>
            <IntelMapSvg
              :systems="view.systems.value"
              :links="view.links.value"
              :latest-report-by-system="view.latestBySystem.value"
              :stats-by-system="view.statsBySystem.value"
              :own-character-names-by-system="view.ownCharacterNamesBySystem.value"
              :now-ms="view.now.value"
              :origin-id="originSystem === null ? null : originSystem.id"
              :selected-id="view.selectedSystemId.value"
              :avoided-ids="avoidedSolarSystemIds"
              :show-bridges="view.showBridges.value"
              :show-own-characters="view.showOwnCharacters.value"
              :show-kills="view.showKills.value"
              :show-jumps="view.showJumps.value"
              :fleet-by-system="view.fleetBySystem.value"
              :trail="view.trail.value"
              @select="view.selectSystem"
            />
            <IntelOriginStats v-if="originSystem !== null" :system-name="originSystem.name" :stat="view.originStat.value" :error="errors.stats" />
          </template>
          <IntelOwnCharacters :characters="ownCharacters" :threat-jumps-by-character="view.threatJumpsByCharacter.value" />
        </div>
        <div class="flex min-w-0 flex-col gap-4">
          <IntelSystemDetail
            v-if="view.selectedSystem.value !== null"
            :system="view.selectedSystem.value"
            :reports="view.selectedReports.value"
            :now-ms="view.now.value"
            :avoided="avoidedSolarSystemIds.includes(view.selectedSystem.value.solarSystemId)"
            :fleet="view.selectedFleet.value"
            @close="view.selectedSystemId.value = null"
            @toggle-avoid="intelStore.toggleAvoided"
          />
          <IntelShipTracker :tracked="view.trackedShips.value" :selected-ship="view.selectedShipKey.value" :now-ms="view.now.value" @select="view.selectShip" />
          <IntelReportFeed v-model:range-only="view.rangeOnly.value" :reports="view.reports.value" :jumps-by-solar-system-id="view.jumpsBySolarSystemId.value" :now-ms="view.now.value" />
          <IntelRoutePlanner :origin="originSystem" :reports="view.reports.value" :now-ms="view.now.value" />
        </div>
      </div>
    </div>
  </MainLayout>
</template>
