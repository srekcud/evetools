<script setup lang="ts">
import { computed, watch } from 'vue'
import { RouterView, useRoute } from 'vue-router'
import { dateFormat } from '@/composables/useFormatters'
import { useAuthStore } from '@/stores/auth'
import { useStartupRefreshStore } from '@/stores/startupRefresh'
import TopProgressBar from '@/components/layout/TopProgressBar.vue'
import ToastContainer from '@/components/common/ToastContainer.vue'
import LiveAnnouncer from '@/components/common/LiveAnnouncer.vue'
import StartupRefreshScreen from '@/components/startup/StartupRefreshScreen.vue'
import MiningCompanionHost from '@/components/mining-site/MiningCompanionHost.vue'
import GroupCompanionHost from '@/components/group-industry/GroupCompanionHost.vue'
import PiCompanionHost from '@/components/planetary/PiCompanionHost.vue'
import ConsentBanner from '@/components/analytics/ConsentBanner.vue'
import IntelCompanionHost from '@/components/intel/IntelCompanionHost.vue'

const SIGN_IN_ROUTE_NAMES: readonly unknown[] = ['login', 'eve-callback']

const route = useRoute()
const authStore = useAuthStore()
const startupRefreshStore = useStartupRefreshStore()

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
  <MiningCompanionHost />
  <GroupCompanionHost />
  <PiCompanionHost />
  <IntelCompanionHost />
</template>
