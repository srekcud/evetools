<script setup lang="ts">
import MainLayout from '@/layouts/MainLayout.vue'
import MiningModuleTabs from '@/components/mining-module/MiningModuleTabs.vue'
import MiningSiteHistory from '@/components/mining-site/MiningSiteHistory.vue'
</script>

<template>
  <MainLayout>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
      <MiningModuleTabs active="sites" />

      <MiningSiteHistory />
    </div>
  </MainLayout>
</template>
