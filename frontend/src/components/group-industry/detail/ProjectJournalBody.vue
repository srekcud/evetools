<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import ProjectJournal from '@/components/group-industry/ProjectJournal.vue'
import { useGroupActivityStore } from '@/stores/group-industry/activity'
import { useSyncStore } from '@/stores/sync'

const { t } = useI18n()
const activityStore = useGroupActivityStore()
const syncStore = useSyncStore()
</script>

<template>
  <div class="relative rounded-xl">
    <div
      v-if="activityStore.error !== null"
      data-testid="project-journal-error"
      role="alert"
      class="mb-4 p-3 rounded border border-red-500/30 bg-red-500/10 text-sm text-red-300"
    >
      <p class="font-semibold">{{ t('groupIndustry.journal.loadError') }}</p>
      <p class="mt-1 break-words">{{ activityStore.error }}</p>
    </div>
    <ProjectJournal
      :events="activityStore.events"
      :running-jobs="activityStore.runningJobs"
      :live="syncStore.isConnected"
    />
  </div>
</template>
