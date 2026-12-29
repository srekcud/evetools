<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import MainLayout from '@/layouts/MainLayout.vue'
import SkeletonBlock from '@/components/common/SkeletonBlock.vue'
import { provideSkeletonReveal } from '@/composables/useSkeletonReveal'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import { groupProjectLabel } from '@/utils/groupProjectLabel'
import type { GroupProject } from '@/stores/group-industry/types'
import { joinOutcome } from '@/views/GroupIndustry/joinOutcome'
import { isAlreadyMember, joinRefusalMessageKey } from '@/views/GroupIndustry/joinRefusal'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useGroupProjectStore()
provideSkeletonReveal()

type JoinState = 'loading' | 'pending' | 'error'

const state = ref<JoinState>('loading')
const errorMessage = ref('')
const requestedProject = ref<GroupProject | null>(null)

onMounted(async () => {
  const code = route.params.code as string
  if (!code) {
    state.value = 'error'
    errorMessage.value = t('groupIndustry.join.invalidLink')
    return
  }

  try {
    const project = await store.joinProject(code)

    // Pending members also have a role: only an accepted membership can open the detail page
    if (project && joinOutcome(project) === 'redirect') {
      router.replace({ name: 'industry-project', params: { id: project.id } })
      return
    }

    // Request is pending approval
    requestedProject.value = project
    state.value = 'pending'
  } catch (e) {
    const msg = e instanceof Error ? e.message : t('groupIndustry.join.joinFailed')

    // If already a member, try to find the project and redirect
    if (isAlreadyMember(e)) {
      await store.fetchMyProjects()
      const memberProject = store.myProjects.find(candidate => candidate.shortLinkCode === code)
      router.replace(memberProject === undefined
        ? { name: 'industry-projects' }
        : { name: 'industry-project', params: { id: memberProject.id } })
      return
    }

    state.value = 'error'
    const refusalKey = joinRefusalMessageKey(e)
    errorMessage.value = refusalKey === null ? msg : t(refusalKey)
  }
})
</script>

<template>
  <MainLayout>
    <IndustryModuleTabs v-if="state !== 'loading'" active="projects" />
    <div class="max-w-lg mx-auto px-6 py-16">
      <p class="mb-3 text-center text-xs font-semibold uppercase tracking-widest text-cyan-400">{{ t('groupIndustry.join.moduleLabel') }}</p>
      <!-- Loading -->
      <div v-if="state === 'loading'" class="text-center">
        <div role="status" class="bg-slate-900/80 rounded-2xl border border-slate-800 p-12">
          <div class="mx-auto mb-4 w-10" aria-hidden="true">
            <SkeletonBlock width="40px" :height="40" round fixed />
          </div>
          <h2 class="text-lg font-semibold text-slate-100 mb-2">{{ t('groupIndustry.join.joining') }}</h2>
          <p class="text-sm text-slate-500">{{ t('groupIndustry.join.joiningWait') }}</p>
        </div>
      </div>

      <!-- Pending approval -->
      <div v-else-if="state === 'pending'" class="text-center">
        <div class="bg-slate-900/80 rounded-2xl border border-amber-500/20 p-12">
          <div class="w-16 h-16 rounded-full bg-amber-500/10 border border-amber-500/20 flex items-center justify-center mx-auto mb-5">
            <svg class="w-8 h-8 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
          </div>
          <h2 class="text-xl font-bold text-slate-100 mb-2">{{ t('groupIndustry.join.requestSent') }}</h2>
          <p class="text-sm text-slate-400 mb-6">
            {{ t('groupIndustry.join.requestSentDescription') }}
          </p>
          <dl v-if="requestedProject" data-testid="join-project-summary" class="mb-6 rounded-lg border border-slate-800 bg-slate-950/60 p-4 text-left text-sm">
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.join.projectLabel') }}</dt>
            <dd class="mb-2 font-medium text-slate-100">{{ groupProjectLabel(requestedProject) }}</dd>
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.join.ownerLabel') }}</dt>
            <dd class="mb-2 text-slate-300">{{ requestedProject.ownerCharacterName }}</dd>
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.join.productsLabel') }}</dt>
            <dd class="text-slate-300">{{ requestedProject.items.map(item => item.typeName).join(', ') }}</dd>
          </dl>
          <router-link
            :to="{ name: 'industry-projects' }"
            class="inline-flex items-center gap-2 px-5 py-2.5 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm font-medium transition-colors"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            {{ t('groupIndustry.join.backToGroupIndustry') }}
          </router-link>
        </div>
      </div>

      <!-- Error -->
      <div v-else-if="state === 'error'" class="text-center">
        <div class="bg-slate-900/80 rounded-2xl border border-red-500/20 p-12">
          <div class="w-16 h-16 rounded-full bg-red-500/10 border border-red-500/20 flex items-center justify-center mx-auto mb-5">
            <svg class="w-8 h-8 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4c-.77-.833-1.964-.833-2.732 0L4.082 16.5c-.77.833.192 2.5 1.732 2.5z" />
            </svg>
          </div>
          <h2 class="text-xl font-bold text-slate-100 mb-2">{{ t('groupIndustry.join.unableToJoin') }}</h2>
          <p class="text-sm text-slate-400 mb-6">{{ errorMessage }}</p>
          <router-link
            :to="{ name: 'industry-projects' }"
            class="inline-flex items-center gap-2 px-5 py-2.5 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm font-medium transition-colors"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
            </svg>
            {{ t('groupIndustry.join.backToGroupIndustry') }}
          </router-link>
        </div>
      </div>
    </div>
  </MainLayout>
</template>
