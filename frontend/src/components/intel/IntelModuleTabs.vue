<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ModuleTabBar, { type ModuleTab } from '@/components/layout/ModuleTabBar.vue'

export type IntelModulePage = 'map' | 'pilots' | 'bridges' | 'sources'

defineProps<{
  active: IntelModulePage
}>()

const { t } = useI18n()

const tabs = computed<ModuleTab[]>(() => [
  { id: 'map', label: t('intel.tabs.map'), to: { name: 'intel-map' } },
  { id: 'pilots', label: t('intel.tabs.pilots'), to: { name: 'intel-pilots' } },
  { id: 'bridges', label: t('intel.tabs.bridges'), to: { name: 'intel-bridges' } },
  { id: 'sources', label: t('intel.tabs.sources'), to: { name: 'intel-sources' } },
])
</script>

<template>
  <ModuleTabBar :tabs="tabs" :active-id="active" :aria-label="t('nav.intel')" class="mb-5" />
</template>
