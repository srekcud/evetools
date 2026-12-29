<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ProjectDedicatedCharacters from '@/components/group-industry/ProjectDedicatedCharacters.vue'
import { useEveImages } from '@/composables/useEveImages'
import { useToast } from '@/composables/useToast'
import type { GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'
import { GROUP_PROJECT_STATUS_STYLES } from '@/utils/groupProjectStatusStyle'
import { groupJoinUrl } from '@/views/GroupIndustry/groupJoinUrl'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'

const HEADER_VISIBLE_PRODUCTS = 8

const props = defineProps<{
  project: GroupProject
  displayName: string
  activeTab: ProjectDetailTab | null
  isOwnerOrAdmin: boolean
  isAcceptedMember: boolean
  isCompleted: boolean
  isWorkedOnAlone: boolean
  nextStatuses: GroupProjectStatus[]
  isAdvancingStatus: boolean
  statusError: string | null
}>()

const emit = defineEmits<{
  'request-status': [target: GroupProjectStatus]
  'open-companion': []
  'save-template': []
  edit: []
  delete: []
}>()

const { t } = useI18n()
const { showToast } = useToast()
const { getTypeIconUrl, onImageError } = useEveImages()

const statusConfig = GROUP_PROJECT_STATUS_STYLES

function statusLabel(status: GroupProjectStatus): string {
  return t(`groupIndustry.status.${status}`)
}

function nextStatusLabel(target: GroupProjectStatus): string {
  return t(`groupIndustry.detail.statusActions.${target}`)
}

const headerProducts = computed(() => props.project.items.slice(0, HEADER_VISIBLE_PRODUCTS))
const hiddenHeaderProducts = computed(() => props.project.items.slice(HEADER_VISIBLE_PRODUCTS))
const hiddenHeaderProductNames = computed(() => hiddenHeaderProducts.value.map(item => item.typeName).join(', '))

const totalRuns = computed(() =>
  props.project.items.reduce((sum, i) => sum + i.runs, 0)
)

const shareLinkLabel = computed(() => t(props.isWorkedOnAlone ? 'groupIndustry.detail.invite' : 'groupIndustry.detail.shareLink'))
const shareLinkBlockedReason = computed<'private' | 'draft' | null>(() => {
  if (props.project.private) return 'private'
  return props.project.status === 'draft' ? 'draft' : null
})

async function copyShareLink(): Promise<void> {
  const link = groupJoinUrl(window.location.origin, props.project.shortLinkCode)
  try {
    await navigator.clipboard.writeText(link)
    showToast(t('groupIndustry.detail.linkCopied'), 'success')
  } catch {
    showToast(t('groupIndustry.detail.linkCopyFailed'), 'error')
  }
}

function applyShareLinkShortcut(): void {
  if (shareLinkBlockedReason.value === 'private') {
    emit('edit')
    return
  }
  emit('request-status', 'published')
}
</script>

<template>
  <!-- Project Header (compact) -->
  <div class="bg-slate-900/80 rounded-xl border border-slate-800 p-5 mb-6">
    <div data-testid="project-header" class="flex flex-wrap items-center gap-x-5 gap-y-3">
      <!-- Item icons row -->
      <div data-testid="project-header-products" class="flex flex-row flex-wrap items-center gap-1 flex-shrink-0 max-w-full">
        <div
          v-for="item in headerProducts"
          :key="item.typeId"
          data-testid="project-header-product"
          class="w-8 h-8 rounded bg-slate-800 border border-slate-700 overflow-hidden"
        >
          <img
            loading="lazy"
            decoding="async"
            :src="getTypeIconUrl(item.typeId, 32)"
            :alt="item.typeName"
            :title="item.typeName"
            class="w-full h-full object-cover"
            @error="onImageError"
          />
        </div>
        <span
          v-if="hiddenHeaderProducts.length > 0"
          data-testid="project-header-products-more"
          class="h-8 px-2 rounded bg-slate-800 border border-slate-700 text-xs font-medium text-slate-300 inline-flex items-center"
          :title="hiddenHeaderProductNames"
        >+{{ hiddenHeaderProducts.length }}</span>
      </div>

      <!-- Project info -->
      <div class="flex-1 min-w-[16rem]">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mb-1">
          <h2 data-testid="project-header-title" class="text-xl font-bold text-slate-100 break-words min-w-0">{{ displayName }}</h2>
          <span
            class="text-xs px-2.5 py-1 rounded-lg font-medium border"
            :class="[statusConfig[project.status].bg, statusConfig[project.status].text, statusConfig[project.status].border]"
          >
            {{ statusLabel(project.status) }}
          </span>
          <span
            v-if="project.private"
            class="text-xs px-2.5 py-1 rounded-lg font-medium border bg-amber-500/15 text-amber-400 border-amber-500/20"
          >{{ t('groupIndustry.private') }}</span>
          <span
            v-for="containerName in project.containerNames"
            :key="containerName"
            class="text-xs px-2 py-0.5 rounded-lg bg-violet-500/12 text-violet-400 border border-violet-500/25 font-medium inline-flex items-center gap-1.5"
          >
            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
            {{ containerName }}
          </span>
        </div>
        <p class="text-sm text-slate-500">
          {{ t('groupIndustry.detail.itemsCount', project.items.length) }}
          &middot; {{ t('groupIndustry.detail.runsCount', totalRuns) }}
          &middot; {{ t('groupIndustry.detail.manager', { name: project.ownerCharacterName }) }}
          &middot; {{ t('groupIndustry.detail.contributorsCount', project.membersCount) }}
        </p>
      </div>

      <!-- Actions -->
      <div class="flex flex-wrap gap-2 max-w-full">
        <button
          v-if="activeTab !== 'members'"
          data-testid="share-link"
          @click="copyShareLink"
          class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm flex items-center gap-2 transition-all hover:-translate-y-px disabled:opacity-50 disabled:hover:translate-y-0 disabled:hover:bg-slate-700 disabled:cursor-not-allowed"
          :disabled="shareLinkBlockedReason !== null"
          :title="shareLinkBlockedReason === null ? shareLinkLabel : t(`groupIndustry.detail.shareLinkReason.${shareLinkBlockedReason}`)"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg>
          {{ shareLinkLabel }}
        </button>
        <button
          v-if="isAcceptedMember && !isCompleted"
          type="button"
          data-testid="open-companion"
          class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm transition-all hover:-translate-y-px"
          :title="t('groupIndustry.companion.openTitle')"
          @click="emit('open-companion')"
        >
          {{ t('groupIndustry.companion.open') }}
        </button>
        <button
          v-if="isAcceptedMember"
          data-testid="save-as-template"
          class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm transition-all hover:-translate-y-px"
          @click="emit('save-template')"
        >
          {{ t('groupIndustry.detail.saveAsTemplate') }}
        </button>
        <template v-if="isOwnerOrAdmin">
          <button
            v-for="target in nextStatuses"
            :key="target"
            class="px-3 py-2 btn-primary text-sm hover:-translate-y-px disabled:opacity-50"
            :disabled="isAdvancingStatus"
            @click="emit('request-status', target)"
          >
            {{ nextStatusLabel(target) }}
          </button>
        </template>
        <button
          v-if="isOwnerOrAdmin"
          class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm transition-all hover:-translate-y-px"
          :title="t('groupIndustry.detail.edit')"
          @click="emit('edit')"
          :aria-label="t('groupIndustry.detail.edit')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
        </button>
        <button
          v-if="isOwnerOrAdmin"
          class="px-3 py-2 bg-slate-700 hover:bg-red-600/80 rounded-lg text-slate-400 hover:text-white text-sm transition-all hover:-translate-y-px"
          :title="t('groupIndustry.detail.delete')"
          @click="emit('delete')"
          :aria-label="t('groupIndustry.detail.delete')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
        </button>
      </div>
    </div>
    <div v-if="shareLinkBlockedReason !== null" class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-400">
      <p data-testid="share-link-reason">{{ t(`groupIndustry.detail.shareLinkReason.${shareLinkBlockedReason}`) }}</p>
      <button
        v-if="isOwnerOrAdmin"
        type="button"
        data-testid="share-link-shortcut"
        class="px-2.5 py-1 bg-slate-700 hover:bg-slate-600 rounded-lg text-cyan-300 text-xs font-medium transition-all"
        :disabled="isAdvancingStatus"
        @click="applyShareLinkShortcut"
      >
        {{ t(shareLinkBlockedReason === 'private' ? 'groupIndustry.detail.shareLinkShortcut.makePublic' : 'groupIndustry.detail.shareLinkShortcut.publish') }}
      </button>
    </div>
    <p
      v-if="isOwnerOrAdmin && nextStatuses.includes('published')"
      data-testid="publish-help"
      class="mt-3 text-xs text-slate-500"
    >{{ t('groupIndustry.detail.publishHelp') }}</p>
    <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
    <ProjectDedicatedCharacters v-if="isAcceptedMember" :project="project" class="mt-4 pt-4 border-t border-slate-800" />
  </div>
</template>
