<script setup lang="ts">
import { computed, defineAsyncComponent, watch } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { dateFormat } from '@/composables/useFormatters'
import { useAuthStore } from '@/stores/auth'
import { useStartupRefreshStore } from '@/stores/startupRefresh'
import { useStayOnceWanted } from '@/composables/useStayOnceWanted'
import { useGroupCompanionStore } from '@/stores/group-industry/companion'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useMiningCompanionStore } from '@/stores/miningCompanion'
import { usePiCompanionStore } from '@/stores/piCompanion'
import TopProgressBar from '@/components/layout/TopProgressBar.vue'
import ToastContainer from '@/components/common/ToastContainer.vue'
import LiveAnnouncer from '@/components/common/LiveAnnouncer.vue'
import StartupRefreshScreen from '@/components/startup/StartupRefreshScreen.vue'
import ConsentBanner from '@/components/analytics/ConsentBanner.vue'

const MiningCompanionHost = defineAsyncComponent(() => import('@/components/mining-site/MiningCompanionHost.vue'))
const GroupCompanionHost = defineAsyncComponent(() => import('@/components/group-industry/GroupCompanionHost.vue'))
const PiCompanionHost = defineAsyncComponent(() => import('@/components/planetary/PiCompanionHost.vue'))
const IntelCompanionHost = defineAsyncComponent(() => import('@/components/intel/IntelCompanionHost.vue'))

const SIGN_IN_ROUTE_NAMES: readonly unknown[] = ['login', 'eve-callback']

const route = useRoute()
const authStore = useAuthStore()
const startupRefreshStore = useStartupRefreshStore()
const miningCompanion = useMiningCompanionStore()
const groupCompanion = useGroupCompanionStore()
const piCompanion = usePiCompanionStore()
const intelCompanion = useIntelCompanionStore()

const miningCompanionWanted = useStayOnceWanted(() => miningCompanion.target !== null || miningCompanion.companionWindow !== null || miningCompanion.notice !== null)
const groupCompanionWanted = useStayOnceWanted(() => groupCompanion.projectId !== null)
const piCompanionWanted = useStayOnceWanted(() => piCompanion.isOpen)
const intelCompanionWanted = useStayOnceWanted(() => intelCompanion.isOpen)

const canRefreshAtStartup = computed(() => authStore.isAuthenticated && route.matched.length > 0 && !SIGN_IN_ROUTE_NAMES.includes(route.name))

watch(canRefreshAtStartup, (canRefresh) => {
  if (canRefresh) void startupRefreshStore.start()
}, { immediate: true })
</script>

<template>
  <TopProgressBar />
  <RouterView :key="dateFormat" />
  <StartupRefreshScreen />
  <ToastContainer />
  <ConsentBanner />
  <LiveAnnouncer />
  <MiningCompanionHost v-if="miningCompanionWanted" />
  <GroupCompanionHost v-if="groupCompanionWanted" />
  <PiCompanionHost v-if="piCompanionWanted" />
  <IntelCompanionHost v-if="intelCompanionWanted" />
</template>
