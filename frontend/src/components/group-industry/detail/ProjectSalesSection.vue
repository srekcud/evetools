<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ContractSaleSuggestions from '@/components/group-industry/ContractSaleSuggestions.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import ProjectSellOrdersSection from '@/components/group-industry/ProjectSellOrdersSection.vue'
import SaleSuggestionsPanel from '@/components/group-industry/SaleSuggestionsPanel.vue'
import SalesTable from '@/components/group-industry/SalesTable.vue'
import { useGroupContractSalesStore } from '@/stores/group-industry/contractSales'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'

type SalesTabSection = 'sellOrders' | 'sales' | 'transactionsToLink' | 'contractsToLink'

defineProps<{
  projectId: string
  open: boolean
  updated: boolean
  isOwnerOrAdmin: boolean
  canRecordSales: boolean
  isCompleted: boolean
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const distributionStore = useGroupDistributionStore()
const contractSalesStore = useGroupContractSalesStore()

const salesTabSections = computed<SalesTabSection[]>(() => {
  const waitingToBeLinked: SalesTabSection[] = []
  if (distributionStore.saleSuggestions.length > 0) waitingToBeLinked.push('transactionsToLink')
  if (contractSalesStore.suggestions !== null && contractSalesStore.suggestions.candidates.length > 0) waitingToBeLinked.push('contractsToLink')
  const inDefaultOrder: SalesTabSection[] = ['sellOrders', 'sales', 'transactionsToLink', 'contractsToLink']
  return [
    ...waitingToBeLinked,
    ...inDefaultOrder.filter(section => !waitingToBeLinked.includes(section)),
  ]
})
</script>

<template>
  <ProjectSection
    section-key="sales"
    :open="open"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.sales') }}</template>
    <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
      <template v-for="section in salesTabSections" :key="section">
        <ProjectSellOrdersSection v-if="section === 'sellOrders'" :project-id="projectId" />
        <SalesTable v-else-if="section === 'sales'" :project-id="projectId" :is-admin="isOwnerOrAdmin" :can-record="canRecordSales" :is-completed="isCompleted" />
        <SaleSuggestionsPanel v-else-if="section === 'transactionsToLink' && canRecordSales && !isCompleted" :project-id="projectId" />
        <ContractSaleSuggestions v-else-if="section === 'contractsToLink' && canRecordSales && !isCompleted" :project-id="projectId" />
      </template>
    </div>
  </ProjectSection>
</template>
