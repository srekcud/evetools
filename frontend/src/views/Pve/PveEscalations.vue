<script setup lang="ts">
import MainLayout from '@/layouts/MainLayout.vue'
import EscalationsTab from '@/components/ledger/EscalationsTab.vue'
import PveModuleTabs from '@/components/pve-module/PveModuleTabs.vue'
</script>

<template>
  <MainLayout>
    <div>
      <PveModuleTabs active="escalations" />

      <EscalationsTab />
    </div>
  </MainLayout>
</template>
