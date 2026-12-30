<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import ContributionTable from '@/components/group-industry/ContributionTable.vue'

defineProps<{
  projectId: string
  updated: boolean
  isOwnerOrAdmin: boolean
  isCompleted: boolean
}>()

const emit = defineEmits<{
  contribute: []
}>()

const { t } = useI18n()
</script>

<template>
  <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
    <ContributionTable :project-id="projectId" :is-admin="isOwnerOrAdmin">
      <template #actions>
        <button
          v-if="!isCompleted"
          @click="emit('contribute')"
          class="px-4 py-2.5 btn-primary text-sm flex items-center gap-2 hover:-translate-y-px"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          {{ t('groupIndustry.detail.addContribution') }}
        </button>
      </template>
    </ContributionTable>
  </div>
</template>
