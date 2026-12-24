<script setup lang="ts">
import { onMounted } from 'vue'
import IntelAlertsCard from '@/components/intel/IntelAlertsCard.vue'
import IntelFolderCard from '@/components/intel/IntelFolderCard.vue'
import IntelModuleTabs from '@/components/intel/IntelModuleTabs.vue'
import IntelRelayCard from '@/components/intel/IntelRelayCard.vue'
import { useIntelReader } from '@/composables/useIntelReader'
import MainLayout from '@/layouts/MainLayout.vue'

const { ensureStarted } = useIntelReader()

onMounted(() => void ensureStarted())
</script>

<template>
  <MainLayout>
    <div>
      <IntelModuleTabs active="sources" />
      <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-2">
        <IntelFolderCard />
        <div class="flex flex-col gap-4">
          <IntelRelayCard />
          <IntelAlertsCard />
        </div>
      </div>
    </div>
  </MainLayout>
</template>
